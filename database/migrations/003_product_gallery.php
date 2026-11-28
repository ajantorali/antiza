<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $websiteUrl = $db->query("SHOW COLUMNS FROM products LIKE 'website_url'")->fetch(PDO::FETCH_ASSOC);
    if (!$websiteUrl) {
        $db->exec('ALTER TABLE products ADD website_url VARCHAR(2048) NULL AFTER code');
    }

    $db->exec(
        'CREATE TABLE IF NOT EXISTS product_images (
          id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          business_id BIGINT UNSIGNED NOT NULL,
          product_id BIGINT UNSIGNED NOT NULL,
          color_name VARCHAR(100) NULL,
          size_name VARCHAR(100) NULL,
          file_path VARCHAR(255) NOT NULL,
          sort_order INT NOT NULL DEFAULT 0,
          created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          KEY idx_product_images_product (business_id, product_id, sort_order),
          CONSTRAINT fk_product_image_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
          CONSTRAINT fk_product_image_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
};
