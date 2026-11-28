<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('CREATE TABLE sales_channels (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        name VARCHAR(120) NOT NULL,
        status ENUM("active","inactive") NOT NULL DEFAULT "active",
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_sales_channel_business_name (business_id,name),
        UNIQUE KEY uq_sales_channel_business_id (business_id,id),
        CONSTRAINT fk_sales_channel_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_sales_channel_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('CREATE TABLE sales_channel_sources (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        channel_id BIGINT UNSIGNED NOT NULL,
        name VARCHAR(120) NOT NULL,
        status ENUM("active","inactive") NOT NULL DEFAULT "active",
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_sales_source_channel_name (business_id,channel_id,name),
        UNIQUE KEY uq_sales_source_business_id (business_id,id),
        CONSTRAINT fk_sales_source_channel FOREIGN KEY (business_id,channel_id) REFERENCES sales_channels(business_id,id) ON DELETE CASCADE,
        CONSTRAINT fk_sales_source_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('ALTER TABLE business_users ADD UNIQUE KEY uq_business_user_business_id (business_id,id)');
    $db->exec('ALTER TABLE orders
        ADD COLUMN channel_id BIGINT UNSIGNED NULL AFTER source,
        ADD COLUMN source_id BIGINT UNSIGNED NULL AFTER channel_id,
        ADD COLUMN taken_by_membership_id BIGINT UNSIGNED NULL AFTER created_by,
        ADD KEY idx_order_business_channel_date (business_id,channel_id,created_at),
        ADD KEY idx_order_business_taken_date (business_id,taken_by_membership_id,created_at),
        ADD CONSTRAINT fk_order_sales_channel FOREIGN KEY (business_id,channel_id) REFERENCES sales_channels(business_id,id) ON DELETE RESTRICT,
        ADD CONSTRAINT fk_order_sales_source FOREIGN KEY (business_id,source_id) REFERENCES sales_channel_sources(business_id,id) ON DELETE RESTRICT,
        ADD CONSTRAINT fk_order_taken_membership FOREIGN KEY (business_id,taken_by_membership_id) REFERENCES business_users(business_id,id) ON DELETE RESTRICT');
    $db->exec('INSERT INTO permissions (name,slug) VALUES ("Manage sales channels","channels.manage") ON DUPLICATE KEY UPDATE name=VALUES(name)');
    $db->exec('INSERT IGNORE INTO role_permissions (role_id,permission_id) SELECT r.id,p.id FROM roles r CROSS JOIN permissions p WHERE r.slug IN ("owner","admin") AND p.slug="channels.manage"');
};
