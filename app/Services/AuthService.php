<?php

declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

final class AuthService
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function authenticate(string $identity, string $password): ?array
    {
        $identityHash = hash('sha256', strtolower(trim($identity)));
        $rate = $this->db->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE identity_hash = :identity_hash AND attempted_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE'
        );
        $rate->execute(['identity_hash' => $identityHash]);
        if ((int) $rate->fetchColumn() >= 5) {
            return null;
        }
        $ipAddress = filter_var($_SERVER['REMOTE_ADDR'] ?? null, FILTER_VALIDATE_IP) ?: null;
        if ($ipAddress !== null) {
            $ipRate = $this->db->prepare(
                'SELECT COUNT(*) FROM login_attempts
                 WHERE ip_address = :ip_address AND attempted_at >= UTC_TIMESTAMP() - INTERVAL 15 MINUTE'
            );
            $ipRate->execute(['ip_address' => $ipAddress]);
            if ((int) $ipRate->fetchColumn() >= 30) {
                return null;
            }
        }

        $statement = $this->db->prepare(
            'SELECT id, name, email, phone, password_hash
             FROM users
             WHERE (email = :email OR phone = :phone OR username = :username) AND status = "active" AND deleted_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['email' => $identity, 'phone' => $identity, 'username' => $identity]);
        $user = $statement->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $cleanup = $this->db->prepare('DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 1 DAY');
            $cleanup->execute();
            $attempt = $this->db->prepare(
                'INSERT INTO login_attempts (identity_hash, ip_address) VALUES (:identity_hash, :ip_address)'
            );
            $attempt->execute([
                'identity_hash' => $identityHash,
                'ip_address' => $ipAddress,
            ]);
            return null;
        }

        $clearAttempts = $this->db->prepare('DELETE FROM login_attempts WHERE identity_hash = :identity_hash');
        $clearAttempts->execute(['identity_hash' => $identityHash]);
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $update = $this->db->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $update->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $user['id']]);
        }
        unset($user['password_hash']);
        return $user;
    }

    public function register(array $input): int
    {
        $this->db->beginTransaction();
        try {
            $userStatement = $this->db->prepare(
                'INSERT INTO users (name, email, phone, password_hash) VALUES (:name, :email, :phone, :password_hash)'
            );
            $userStatement->execute([
                'name' => $input['name'],
                'email' => $input['email'],
                'phone' => $input['phone'],
                'password_hash' => password_hash($input['password'], PASSWORD_DEFAULT),
            ]);
            $userId = (int) $this->db->lastInsertId();

            $businessStatement = $this->db->prepare(
                'INSERT INTO businesses (name, slug, business_type, country, currency, timezone, phone, email, status)
                 VALUES (:name, :slug, :business_type, :country, :currency, :timezone, :phone, :email, "pending")'
            );
            $businessStatement->execute([
                'name' => $input['business_name'],
                'slug' => $this->uniqueSlug($input['business_name']),
                'business_type' => $input['business_type'],
                'country' => $input['country'],
                'currency' => $input['currency'],
                'timezone' => 'Asia/Dhaka',
                'phone' => $input['phone'],
                'email' => $input['email'],
            ]);
            $businessId = (int) $this->db->lastInsertId();

            $selectedPlan = $this->db->prepare('SELECT id FROM subscription_plans WHERE slug=:slug AND status="active" LIMIT 1');
            $selectedPlan->execute(['slug' => (string)($input['plan_slug'] ?? 'basic')]);
            $selectedPlanId = $selectedPlan->fetchColumn();
            if (!$selectedPlanId) throw new \RuntimeException('The selected subscription plan is no longer available.');
            $this->db->prepare('INSERT INTO subscriptions (business_id,plan_id,status,starts_at) VALUES (:business_id,:plan_id,"active",UTC_TIMESTAMP())')
                ->execute(['business_id'=>$businessId,'plan_id'=>$selectedPlanId]);

            $roleStatement = $this->db->prepare('SELECT id FROM roles WHERE slug = "owner" LIMIT 1');
            $roleStatement->execute();
            $roleId = $roleStatement->fetchColumn();
            if (!$roleId) {
                throw new \RuntimeException('Owner role has not been seeded.');
            }

            $membership = $this->db->prepare(
                'INSERT INTO business_users (business_id, user_id, staff_code, role_id, status, joined_at)
                 VALUES (:business_id, :user_id, :staff_code, :role_id, "active", UTC_TIMESTAMP())'
            );
            $membership->execute([
                'business_id' => $businessId,
                'user_id' => $userId,
                'staff_code' => 'ST-PENDING-' . strtoupper(bin2hex(random_bytes(6))),
                'role_id' => $roleId,
            ]);
            $membershipId = (int) $this->db->lastInsertId();
            $staffCode = 'ST-' . str_pad((string) $membershipId, 6, '0', STR_PAD_LEFT);
            $this->db->prepare('UPDATE business_users SET staff_code=:staff_code WHERE id=:id AND business_id=:business_id')
                ->execute(['staff_code' => $staffCode, 'id' => $membershipId, 'business_id' => $businessId]);

            $setting = $this->db->prepare(
                'INSERT INTO business_settings (business_id, setting_key, setting_value)
                 VALUES (:business_id, "allow_negative_stock", "0")'
            );
            $setting->execute(['business_id' => $businessId]);

            $warehouse = $this->db->prepare(
                'INSERT INTO warehouses (business_id, name, code) VALUES (:business_id, "Main Warehouse", "MAIN")'
            );
            $warehouse->execute(['business_id' => $businessId]);

            $this->db->commit();
            $_SESSION['active_business_id'] = $businessId;
            return $userId;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = strtolower(trim((string) preg_replace('/[^A-Za-z0-9]+/', '-', $name), '-'));
        $base = trim(substr($base !== '' ? $base : 'business', 0, 90), '-');
        if (strlen($base) < 2) $base = 'business-' . $base;
        $reserved = ['login','register','approval-pending','account-suspended','logout','super-admin','webhooks','assets','uploads','settings','api','welcome','dashboard','products','product-gallery','base-units','product-attributes','product-variants','orders','fulfillment','invoices','customers','inventory','suppliers','purchases','finance','reports','couriers','shipments','staff','channels','subscription','support','returns','analytics','courier-accounts','courier-tracking','courier-reconciliation','document-settings','analytics-customers','analytics-articles','analytics-sizes','analytics-areas'];
        $candidate = $base;
        $suffix = 2;
        while (in_array($candidate, $reserved, true)) {
            $candidate = $base . '-' . $suffix++;
        }
        $check = $this->db->prepare('SELECT 1 FROM businesses WHERE slug=:slug LIMIT 1');
        while (true) {
            $check->execute(['slug'=>$candidate]);
            if (!$check->fetchColumn()) return $candidate;
            $candidate = substr($base, 0, 86) . '-' . $suffix++;
        }
    }
}
