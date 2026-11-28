<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Helpers\Csrf;
use App\Helpers\Response;
use App\Helpers\Url;
use App\Services\AuthService;
use App\Services\ActivityLogger;
use PDO;
use PDOException;

final class AuthController extends Controller
{
    public function loginForm(): void
    {
        if ($this->userId() !== null) {
            $this->redirect('/welcome');
        }
        $this->render('auth/login', ['error' => null]);
    }

    public function login(): void
    {
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $this->render('auth/login', ['error' => 'Your session expired. Please try again.']);
            return;
        }
        $identity = trim((string) ($_POST['identity'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if ($identity === '' || $password === '') {
            $this->render('auth/login', ['error' => 'Enter your email or phone and password.']);
            return;
        }

        $user = (new AuthService($this->db))->authenticate($identity, $password);
        if (!$user) {
            usleep(250000);
            $this->render('auth/login', ['error' => 'The sign-in details were not recognized.']);
            return;
        }

        session_regenerate_id(true);
        unset($_SESSION['active_business_id'], $_SESSION['active_business_slug']);
        $_SESSION['user_id'] = (int) $user['id'];
        unset($_SESSION['_csrf_token']);
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        $business = $this->tenant->activeBusinessForUser((int) $user['id']);
        if ($business === null) {
            $pending = $this->db->prepare('SELECT b.id FROM business_users bu INNER JOIN businesses b ON b.id=bu.business_id WHERE bu.user_id=:user_id AND bu.status="active" AND b.status="pending" AND b.deleted_at IS NULL ORDER BY b.id DESC LIMIT 1');
            $pending->execute(['user_id' => (int) $user['id']]);
            if ($pending->fetchColumn()) {
                $this->redirect('/approval-pending');
            }
            $suspended = $this->db->prepare('SELECT b.name,b.suspension_reason FROM business_users bu INNER JOIN businesses b ON b.id=bu.business_id WHERE bu.user_id=:user_id AND bu.status="active" AND b.status="suspended" AND b.deleted_at IS NULL ORDER BY bu.id LIMIT 1');
            $suspended->execute(['user_id'=>(int)$user['id']]);
            $suspendedBusiness=$suspended->fetch();
            unset($_SESSION['user_id'], $_SESSION['active_business_id'], $_SESSION['active_business_slug']);
            $message = $suspendedBusiness
                ? 'The workspace "' . $suspendedBusiness['name'] . '" is suspended. Reason: ' . ($suspendedBusiness['suspension_reason'] ?: 'Please contact platform support for details.')
                : 'This login has no active workspace. Ask a workspace owner to restore your access.';
            $this->render('auth/login', ['error' => $message]);
            return;
        }
        $this->db->beginTransaction();
        try {
            ActivityLogger::record($this->db,(int)$business['id'],(int)$user['id'],'auth.login','Signed in to the workspace');
            $this->db->commit();
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        }
        $this->redirect('/welcome');
    }

    public function approvalPending(): void
    {
        $userId = $this->userId();
        if ($userId === null) $this->redirect('/login');
        $query = $this->db->prepare('SELECT b.name,b.status,b.created_at,b.suspension_reason,u.name AS owner_name,u.email,u.username,p.name AS plan_name,p.price_monthly FROM business_users bu INNER JOIN businesses b ON b.id=bu.business_id INNER JOIN users u ON u.id=bu.user_id LEFT JOIN subscriptions s ON s.business_id=b.id LEFT JOIN subscription_plans p ON p.id=s.plan_id WHERE bu.user_id=:user_id AND bu.status="active" AND b.deleted_at IS NULL ORDER BY b.id DESC LIMIT 1');
        $query->execute(['user_id' => $userId]);
        $business = $query->fetch(PDO::FETCH_ASSOC);
        if (!$business) $this->redirect('/login');
        if ($business['status'] === 'active') $this->redirect('/welcome');
        $this->render('auth/approval-pending', ['business' => $business]);
    }

    public function accountSuspended(): void
    {
        $userId = $this->userId();
        if ($userId === null) $this->redirect('/login');
        $query = $this->db->prepare('SELECT b.name,b.suspension_reason,b.updated_at,u.name AS owner_name,u.email FROM business_users bu INNER JOIN businesses b ON b.id=bu.business_id INNER JOIN users u ON u.id=bu.user_id WHERE bu.user_id=:user_id AND bu.status="active" AND b.status="suspended" AND b.deleted_at IS NULL ORDER BY bu.id DESC LIMIT 1');
        $query->execute(['user_id' => $userId]);
        $business = $query->fetch(PDO::FETCH_ASSOC);
        if (!$business) $this->redirect('/login');
        $this->render('auth/account-suspended', ['business' => $business]);
    }

    public function registerForm(): void
    {
        $plan = $this->registrationPlan((string)($_GET['plan'] ?? 'basic'));
        $this->render('auth/register', ['error' => null, 'old' => ['plan_slug' => $plan['slug']], 'plan' => $plan]);
    }

    public function register(): void
    {
        $input = [
            'name' => trim((string) ($_POST['name'] ?? '')),
            'email' => strtolower(trim((string) ($_POST['email'] ?? ''))),
            'phone' => trim((string) ($_POST['phone'] ?? '')),
            'password' => (string) ($_POST['password'] ?? ''),
            'password_confirmation' => (string) ($_POST['password_confirmation'] ?? ''),
            'business_name' => trim((string) ($_POST['business_name'] ?? '')),
            'business_type' => trim((string) ($_POST['business_type'] ?? '')),
            'country' => strtoupper(trim((string) ($_POST['country'] ?? 'BD'))),
            'currency' => strtoupper(trim((string) ($_POST['currency'] ?? 'BDT'))),
            'plan_slug' => strtolower(trim((string) ($_POST['plan_slug'] ?? 'basic'))),
        ];
        $plan = $this->registrationPlan($input['plan_slug']);
        $input['plan_slug'] = $plan['slug'];
        $old = $input;
        unset($old['password'], $old['password_confirmation']);

        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            $this->render('auth/register', ['error' => 'Your session expired. Please try again.', 'old' => $old, 'plan' => $plan]);
            return;
        }
        $validPhone = preg_match('/^\+?[0-9][0-9 ()-]{6,30}$/', $input['phone']) === 1;
        $businessTypes = ['Retail shop', 'Clothing', 'Footwear', 'Cosmetics', 'Electronics', 'Online shop', 'Wholesale', 'Other'];
        if (
            $input['name'] === '' || strlen($input['name']) > 150
            || !filter_var($input['email'], FILTER_VALIDATE_EMAIL)
            || strlen($input['email']) > 190
            || !$validPhone
            || strlen($input['password']) < 10
            || !hash_equals($input['password'], $input['password_confirmation'])
            || $input['business_name'] === '' || strlen($input['business_name']) > 180
            || !in_array($input['business_type'], $businessTypes, true)
            || !in_array($input['country'], ['BD', 'US', 'GB', 'IN'], true)
            || !in_array($input['currency'], ['BDT', 'USD'], true)
        ) {
            $this->render('auth/register', [
                'error' => 'Check the form values. Passwords must be at least 10 characters.',
                'old' => $old,
                'plan' => $plan,
            ]);
            return;
        }

        try {
            $userId = (new AuthService($this->db))->register($input);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                $this->render('auth/register', ['error' => 'That email or phone is already registered.', 'old' => $old, 'plan' => $plan]);
                return;
            }
            throw $error;
        }

        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        unset($_SESSION['_csrf_token']);
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        $this->redirect('/approval-pending');
    }

    public function logout(): void
    {
        if (!Csrf::valid($_POST['_csrf_token'] ?? null)) {
            http_response_code(400);
            Response::html('Invalid request token.', 400);
            return;
        }
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        Response::redirect(Url::to('/login'));
    }

    private function registrationPlan(string $slug): array
    {
        if (preg_match('/^[a-z0-9][a-z0-9_-]{0,79}$/', $slug) !== 1) $slug = 'basic';
        $query = $this->db->prepare('SELECT id,name,slug,price_monthly,limits_json FROM subscription_plans WHERE slug=:slug AND status="active" LIMIT 1');
        $query->execute(['slug' => $slug]);
        $plan = $query->fetch(PDO::FETCH_ASSOC);
        if (!$plan && $slug !== 'basic') {
            $query->execute(['slug' => 'basic']);
            $plan = $query->fetch(PDO::FETCH_ASSOC);
        }
        if (!$plan) throw new \RuntimeException('No active subscription plan is available.');
        $plan['limits'] = json_decode((string)($plan['limits_json'] ?? '{}'), true) ?: [];
        return $plan;
    }
}
