<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('CREATE TABLE IF NOT EXISTS supplier_ledgers (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        supplier_id BIGINT UNSIGNED NOT NULL,
        name VARCHAR(150) NOT NULL,
        opening_balance DECIMAL(18,4) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_supplier_ledger_owner (business_id,supplier_id),
        CONSTRAINT fk_supplier_ledger_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_supplier_ledger_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('CREATE TABLE IF NOT EXISTS supplier_ledger_entries (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        supplier_id BIGINT UNSIGNED NOT NULL,
        ledger_id BIGINT UNSIGNED NULL,
        entry_date DATE NOT NULL,
        entry_type ENUM("purchase","payment","adjustment") NOT NULL,
        product_name VARCHAR(255) NULL,
        unit_type ENUM("dozen","pair","product") NULL,
        quantity DECIMAL(18,4) NULL,
        rate DECIMAL(18,4) NULL,
        amount DECIMAL(18,4) NOT NULL,
        calculation_mode ENUM("auto","manual") NOT NULL DEFAULT "auto",
        notes TEXT NULL,
        receipt_path VARCHAR(255) NULL,
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_supplier_entry_owner_date (business_id,supplier_id,entry_date,id),
        CONSTRAINT fk_supplier_entry_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_supplier_entry_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
        CONSTRAINT fk_supplier_entry_ledger FOREIGN KEY (ledger_id) REFERENCES supplier_ledgers(id) ON DELETE SET NULL,
        CONSTRAINT fk_supplier_entry_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
};
