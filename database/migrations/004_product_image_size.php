<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $sizeName = $db->query("SHOW COLUMNS FROM product_images LIKE 'size_name'")->fetch(PDO::FETCH_ASSOC);
    if (!$sizeName) {
        $db->exec('ALTER TABLE product_images ADD size_name VARCHAR(100) NULL AFTER color_name');
    }
};
