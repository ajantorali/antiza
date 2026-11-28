<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('INSERT INTO permissions (name,slug) VALUES ("View dashboard","dashboard.view") ON DUPLICATE KEY UPDATE name=VALUES(name)');
    $db->exec('INSERT IGNORE INTO role_permissions (role_id,permission_id)
        SELECT r.id,p.id FROM roles r CROSS JOIN permissions p WHERE p.slug="dashboard.view"');
    $db->exec('INSERT IGNORE INTO business_role_permissions (business_role_id,permission_id)
        SELECT br.id,p.id FROM business_roles br CROSS JOIN permissions p WHERE p.slug="dashboard.view"');
};
