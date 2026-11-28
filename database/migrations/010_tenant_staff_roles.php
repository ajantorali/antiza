<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('CREATE TABLE IF NOT EXISTS business_roles (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        name VARCHAR(80) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_business_role_name (business_id,name),
        CONSTRAINT fk_business_role_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('CREATE TABLE IF NOT EXISTS business_role_permissions (
        business_role_id BIGINT UNSIGNED NOT NULL,
        permission_id BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (business_role_id,permission_id),
        CONSTRAINT fk_business_role_permission_role FOREIGN KEY (business_role_id) REFERENCES business_roles(id) ON DELETE CASCADE,
        CONSTRAINT fk_business_role_permission_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('ALTER TABLE users ADD COLUMN username VARCHAR(80) NULL AFTER name, ADD UNIQUE KEY uq_users_username (username)');
    $db->exec('ALTER TABLE business_users ADD COLUMN business_role_id BIGINT UNSIGNED NULL AFTER role_id, ADD KEY idx_business_user_custom_role (business_role_id), ADD CONSTRAINT fk_business_user_custom_role FOREIGN KEY (business_role_id) REFERENCES business_roles(id) ON DELETE SET NULL');
    $db->exec('INSERT INTO permissions (name,slug) VALUES ("Manage couriers","couriers.manage") ON DUPLICATE KEY UPDATE name=VALUES(name)');
    $grant = $db->prepare('INSERT IGNORE INTO role_permissions (role_id,permission_id) SELECT r.id,p.id FROM roles r CROSS JOIN permissions p WHERE r.slug IN ("owner","admin") AND p.slug IN ("staff.manage","couriers.manage")');
    $grant->execute();
};
