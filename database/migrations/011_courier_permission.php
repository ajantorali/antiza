<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('INSERT INTO permissions (name,slug) VALUES ("Manage couriers","couriers.manage") ON DUPLICATE KEY UPDATE name=VALUES(name)');
    $db->exec('INSERT IGNORE INTO role_permissions (role_id,permission_id)
        SELECT r.id,p.id FROM roles r CROSS JOIN permissions p
        WHERE r.slug IN ("owner","admin") AND p.slug="couriers.manage"');
};
