<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(
        'CREATE TABLE IF NOT EXISTS stock_transfer_items (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          transfer_id BIGINT UNSIGNED NOT NULL,
          variant_id BIGINT UNSIGNED NOT NULL,
          quantity DECIMAL(18,4) NOT NULL,
          PRIMARY KEY (id),
          KEY idx_stock_transfer_item_transfer (transfer_id),
          CONSTRAINT fk_stock_transfer_item_transfer FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id) ON DELETE CASCADE,
          CONSTRAINT fk_stock_transfer_item_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $db->exec(
        'CREATE TABLE IF NOT EXISTS stock_receiving_items (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          stock_receiving_id BIGINT UNSIGNED NOT NULL,
          purchase_item_id BIGINT UNSIGNED NOT NULL,
          variant_id BIGINT UNSIGNED NOT NULL,
          quantity DECIMAL(18,4) NOT NULL,
          PRIMARY KEY (id),
          KEY idx_stock_receiving_item_receipt (stock_receiving_id),
          CONSTRAINT fk_stock_receiving_item_receipt FOREIGN KEY (stock_receiving_id) REFERENCES stock_receivings(id) ON DELETE CASCADE,
          CONSTRAINT fk_stock_receiving_item_purchase FOREIGN KEY (purchase_item_id) REFERENCES purchase_items(id),
          CONSTRAINT fk_stock_receiving_item_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    $db->exec(
        'CREATE TABLE IF NOT EXISTS exchange_items (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          exchange_id BIGINT UNSIGNED NOT NULL,
          direction ENUM("returned","replacement") NOT NULL,
          order_item_id BIGINT UNSIGNED NULL,
          variant_id BIGINT UNSIGNED NOT NULL,
          quantity DECIMAL(18,4) NOT NULL,
          unit_price DECIMAL(18,4) NOT NULL,
          line_total DECIMAL(18,4) NOT NULL,
          inspection_status ENUM("pending","sellable","damaged") NOT NULL DEFAULT "pending",
          PRIMARY KEY (id),
          KEY idx_exchange_item_exchange (exchange_id),
          CONSTRAINT fk_exchange_item_exchange FOREIGN KEY (exchange_id) REFERENCES exchanges(id) ON DELETE CASCADE,
          CONSTRAINT fk_exchange_item_order_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE SET NULL,
          CONSTRAINT fk_exchange_item_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $permissions = [
        'returns.manage' => 'Manage returns and exchanges',
        'suppliers.manage' => 'Manage suppliers',
        'purchases.manage' => 'Manage purchases',
    ];
    $insertPermission = $db->prepare(
        'INSERT INTO permissions (name,slug) VALUES (:name,:slug)
         ON DUPLICATE KEY UPDATE name=VALUES(name)'
    );
    foreach ($permissions as $slug => $name) {
        $insertPermission->execute(['name' => $name, 'slug' => $slug]);
    }

    $roles = $db->query('SELECT id FROM roles WHERE slug IN ("owner","admin")')->fetchAll(PDO::FETCH_COLUMN);
    $permissionIds = $db->query(
        'SELECT id FROM permissions
         WHERE slug IN ("inventory.view","inventory.adjust","returns.manage","suppliers.manage","purchases.manage")'
    )->fetchAll(PDO::FETCH_COLUMN);
    $grant = $db->prepare('INSERT IGNORE INTO role_permissions (role_id,permission_id) VALUES (:role_id,:permission_id)');
    foreach ($roles as $roleId) {
        foreach ($permissionIds as $permissionId) {
            $grant->execute(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }
};
