<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\TenantContext;
use App\Core\WorkspaceTheme;
use App\Helpers\Response;
use App\Helpers\Url;
use App\Services\SubscriptionService;
use PDO;

abstract class Controller
{
    protected PDO $db;
    protected TenantContext $tenant;

    public function __construct(protected readonly string $basePath)
    {
        $this->db = Database::connection();
        $this->tenant = new TenantContext($this->db);
    }

    protected function userId(): ?int
    {
        $id = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
        return $id === false ? null : $id;
    }

    protected function requireUser(): int
    {
        $userId = $this->userId();
        if ($userId === null) {
            Response::redirect(Url::to('/login'));
        }
        if ($this->tenant->activeBusinessForUser($userId) === null) {
            $pending = $this->db->prepare('SELECT b.id FROM business_users bu INNER JOIN businesses b ON b.id=bu.business_id WHERE bu.user_id=:user_id AND bu.status="active" AND b.status="pending" AND b.deleted_at IS NULL ORDER BY b.id DESC LIMIT 1');
            $pending->execute(['user_id' => $userId]);
            if ($pending->fetchColumn()) {
                Response::redirect(Url::to('/approval-pending'));
            }
            $suspended = $this->db->prepare('SELECT b.id FROM business_users bu INNER JOIN businesses b ON b.id=bu.business_id WHERE bu.user_id=:user_id AND bu.status="active" AND b.status="suspended" AND b.deleted_at IS NULL ORDER BY bu.id DESC LIMIT 1');
            $suspended->execute(['user_id' => $userId]);
            if ($suspended->fetchColumn()) {
                Response::redirect(Url::to('/account-suspended'));
            }
        }
        return $userId;
    }

    protected function render(string $view, array $data = []): void
    {
        $planDeniedPermissions = [];
        if (isset($data['business']['id'])) {
            $data['workspaceTheme'] = $this->workspaceTheme((int) $data['business']['id']);
            $data['hasWorkspaceSettingsAccess'] = SubscriptionService::workspaceSettingsAllowed($this->db, (int) $data['business']['id']);
            $allPermissions = $this->db->query('SELECT slug FROM permissions')->fetchAll(PDO::FETCH_COLUMN);
            foreach ($allPermissions as $permissionSlug) {
                if (!SubscriptionService::permissionFeatureAllowed($this->db, (int)$data['business']['id'], (string)$permissionSlug)) {
                    $planDeniedPermissions[] = (string)$permissionSlug;
                }
            }
        }
        if (isset($data['business']['id']) && !isset($data['userPermissions'])) {
            $userId = $this->userId();
            if ($userId !== null) {
                $ownerQuery = $this->db->prepare(
                    'SELECT 1 FROM business_users bu INNER JOIN roles r ON r.id=bu.role_id
                     WHERE bu.business_id=:business_id AND bu.user_id=:user_id AND bu.status="active" AND r.slug="owner" LIMIT 1'
                );
                $ownerQuery->execute(['business_id'=>(int)$data['business']['id'],'user_id'=>$userId]);
                $data['isWorkspaceOwner'] = (bool) $ownerQuery->fetchColumn();
                $permissions = $this->db->prepare(
                    'SELECT DISTINCT p.slug
                     FROM business_users bu
                     CROSS JOIN permissions p
                     LEFT JOIN role_permissions rp ON rp.permission_id=p.id AND rp.role_id=bu.role_id
                     LEFT JOIN business_role_permissions brp ON brp.permission_id=p.id AND brp.business_role_id=bu.business_role_id
                     WHERE bu.business_id=:business_id AND bu.user_id=:user_id AND bu.status="active"
                       AND ((bu.business_role_id IS NULL AND rp.permission_id IS NOT NULL)
                         OR (bu.business_role_id IS NOT NULL AND brp.permission_id IS NOT NULL))'
                );
                $permissions->execute(['business_id'=>(int)$data['business']['id'],'user_id'=>$userId]);
                $permissionSet=array_fill_keys($permissions->fetchAll(PDO::FETCH_COLUMN),true);
                $explicitDenied=$planDeniedPermissions;
                $overrides=$this->db->prepare('SELECT p.slug,o.effect FROM business_user_permission_overrides o JOIN permissions p ON p.id=o.permission_id JOIN business_users bu ON bu.id=o.membership_id AND bu.business_id=o.business_id WHERE o.business_id=:business_id AND bu.user_id=:user_id AND bu.status="active"');
                $overrides->execute(['business_id'=>(int)$data['business']['id'],'user_id'=>$userId]);
                foreach($overrides->fetchAll() as $override){if($override['effect']==='allow'&&!in_array($override['slug'],$planDeniedPermissions,true))$permissionSet[$override['slug']]=true;else{unset($permissionSet[$override['slug']]);$explicitDenied[]=$override['slug'];}}
                $data['userPermissions'] = array_keys($permissionSet);
                $data['explicitDeniedPermissions']=array_values(array_unique($explicitDenied));
            }
        }
        if ($planDeniedPermissions !== []) {
            $data['explicitDeniedPermissions'] = array_values(array_unique(array_merge((array)($data['explicitDeniedPermissions'] ?? []), $planDeniedPermissions)));
        }
        extract($data, EXTR_SKIP);
        require $this->basePath . '/app/Views/' . $view . '.php';
    }

    protected function workspaceTheme(int $businessId): string
    {
        $query = $this->db->prepare('SELECT setting_value FROM business_settings WHERE business_id=:business_id AND setting_key="workspace_theme" LIMIT 1');
        $query->execute(['business_id' => $businessId]);
        return WorkspaceTheme::normalize($query->fetchColumn());
    }

    protected function redirect(string $path): never
    {
        Response::redirect(Url::to($path));
    }

    protected function requirePermission(array $business, string $permission): void
    {
        if (!$this->hasPermission($business, $permission)) {
            http_response_code(403);
            Response::html('You do not have permission to perform this action.', 403);
            exit;
        }
    }

    protected function requireWorkspaceSettingsPlan(array $business): void
    {
        if (!SubscriptionService::workspaceSettingsAllowed($this->db, (int) $business['id'])) {
            http_response_code(403);
            Response::html('Workspace settings are not included in this business subscription.', 403);
            exit;
        }
    }

    protected function hasPermission(array $business, string $permission): bool
    {
        if (!SubscriptionService::permissionFeatureAllowed($this->db, (int)$business['id'], $permission)) return false;
        $override=$this->db->prepare('SELECT o.effect FROM business_user_permission_overrides o JOIN permissions p ON p.id=o.permission_id JOIN business_users bu ON bu.id=o.membership_id AND bu.business_id=o.business_id WHERE o.business_id=:business_id AND bu.user_id=:user_id AND bu.status="active" AND p.slug=:permission LIMIT 1');
        $override->execute(['business_id'=>$business['id'],'user_id'=>$this->userId(),'permission'=>$permission]);
        $effect=$override->fetchColumn();if($effect!==false)return $effect==='allow';
        $statement = $this->db->prepare(
            'SELECT 1 FROM business_users bu
             INNER JOIN permissions p ON p.slug = :permission
             WHERE bu.user_id = :user_id AND bu.business_id = :business_id
               AND bu.status = "active"
               AND ((bu.business_role_id IS NOT NULL AND EXISTS (
                      SELECT 1 FROM business_role_permissions brp
                      INNER JOIN business_roles br ON br.id=brp.business_role_id AND br.business_id=bu.business_id
                      WHERE brp.business_role_id=bu.business_role_id AND brp.permission_id=p.id
                    )) OR (bu.business_role_id IS NULL AND EXISTS (
                      SELECT 1 FROM role_permissions rp WHERE rp.role_id=bu.role_id AND rp.permission_id=p.id
                    )))
             LIMIT 1'
        );
        $statement->execute([
            'user_id' => $this->userId(),
            'business_id' => $business['id'],
            'permission' => $permission,
        ]);
        return (bool) $statement->fetchColumn();
    }

    protected function pagination(int $totalRows): array
    {
        $rawPerPage = (string) ($_GET['per_page'] ?? '50');
        $perPage = preg_match('/^[0-9]{1,4}$/', $rawPerPage) ? (int) $rawPerPage : 50;
        $perPage = max(1, min(1000, $perPage));
        $totalPages = max(1, (int) ceil($totalRows / $perPage));
        $rawPage = (string) ($_GET['page'] ?? '1');
        $page = preg_match('/^[0-9]{1,9}$/', $rawPage) ? max(1, (int) $rawPage) : 1;
        $page = min($page, $totalPages);
        return [
            'page' => $page,
            'perPage' => $perPage,
            'totalRows' => $totalRows,
            'totalPages' => $totalPages,
            'offset' => ($page - 1) * $perPage,
        ];
    }
}
