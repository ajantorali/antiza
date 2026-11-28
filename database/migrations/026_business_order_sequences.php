<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('CREATE TABLE IF NOT EXISTS business_order_sequences (
        business_id BIGINT UNSIGNED NOT NULL,
        next_order_number BIGINT UNSIGNED NOT NULL DEFAULT 1,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (business_id),
        CONSTRAINT fk_order_sequence_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $db->exec("INSERT INTO business_order_sequences (business_id,next_order_number)
        SELECT b.id,GREATEST(COALESCE(MAX(CASE WHEN o.order_number REGEXP '^[0-9]+$' THEN CAST(o.order_number AS UNSIGNED) END),0),COUNT(o.id))+1
        FROM businesses b LEFT JOIN orders o ON o.business_id=b.id
        GROUP BY b.id ON DUPLICATE KEY UPDATE next_order_number=GREATEST(next_order_number,VALUES(next_order_number))");
};
