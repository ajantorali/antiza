<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;

final class TenantContext
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function activeBusinessForUser(int $userId): ?array
    {
        $selectedId = filter_var($_SESSION['active_business_id'] ?? null, FILTER_VALIDATE_INT);
        $sql = 'SELECT b.id, b.name, b.slug, b.currency, b.timezone, b.logo_path, bu.role_id
                FROM business_users bu
                INNER JOIN businesses b ON b.id = bu.business_id
                WHERE bu.user_id = :user_id AND bu.status = "active"
                  AND b.status = "active" AND b.deleted_at IS NULL';
        if ($selectedId !== false && $selectedId !== null) {
            $sql .= ' AND b.id = :business_id';
        }
        $sql .= ' ORDER BY bu.id LIMIT 1';

        $statement = $this->db->prepare($sql);
        $params = ['user_id' => $userId];
        if ($selectedId !== false && $selectedId !== null) {
            $params['business_id'] = $selectedId;
        }
        $statement->execute($params);
        $business = $statement->fetch();

        if (!$business && $selectedId !== false && $selectedId !== null) {
            unset($_SESSION['active_business_id'], $_SESSION['active_business_slug']);
            return $this->activeBusinessForUser($userId);
        }
        if ($business) {
            $_SESSION['active_business_id'] = (int) $business['id'];
            $_SESSION['active_business_slug'] = (string) $business['slug'];
        }
        return $business ?: null;
    }

    public function requireBusiness(int $userId): array
    {
        return $this->activeBusinessForUser($userId)
            ?? throw new RuntimeException('This account has no active business workspace.');
    }
}
