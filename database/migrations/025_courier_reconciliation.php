<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $shipmentColumn = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="shipments" AND COLUMN_NAME=:column');
    $shipmentColumn->execute(['column' => 'delivery_zone']);
    if (!$shipmentColumn->fetchColumn()) $db->exec('ALTER TABLE shipments ADD COLUMN delivery_zone ENUM("inside_dhaka","outside_dhaka","remote") NOT NULL DEFAULT "outside_dhaka" AFTER delivery_charge');
    $shipmentColumn->execute(['column' => 'parcel_weight_kg']);
    if (!$shipmentColumn->fetchColumn()) $db->exec('ALTER TABLE shipments ADD COLUMN parcel_weight_kg DECIMAL(8,3) NULL AFTER delivery_zone');
    $db->exec('CREATE TABLE IF NOT EXISTS courier_statement_imports (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        courier_account_id BIGINT UNSIGNED NOT NULL,
        file_name VARCHAR(255) NOT NULL,
        row_count INT UNSIGNED NOT NULL DEFAULT 0,
        matched_count INT UNSIGNED NOT NULL DEFAULT 0,
        imported_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_courier_import_business_date (business_id,created_at),
        CONSTRAINT fk_courier_import_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_courier_import_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE,
        CONSTRAINT fk_courier_import_user FOREIGN KEY (imported_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('CREATE TABLE IF NOT EXISTS courier_statement_rows (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        import_id BIGINT UNSIGNED NOT NULL,
        courier_account_id BIGINT UNSIGNED NOT NULL,
        shipment_id BIGINT UNSIGNED NULL,
        tracking_id VARCHAR(150) NOT NULL,
        statement_cod DECIMAL(18,4) NOT NULL DEFAULT 0,
        delivery_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
        return_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
        settlement_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
        payment_reference VARCHAR(150) NULL,
        result ENUM("matched","short_payment","cod_mismatch","fee_mismatch","unmatched","duplicate") NOT NULL DEFAULT "unmatched",
        raw_json JSON NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_courier_statement_business_tracking (business_id,tracking_id),
        KEY idx_courier_statement_import (import_id),
        CONSTRAINT fk_courier_statement_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_courier_statement_import FOREIGN KEY (import_id) REFERENCES courier_statement_imports(id) ON DELETE CASCADE,
        CONSTRAINT fk_courier_statement_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE,
        CONSTRAINT fk_courier_statement_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('CREATE TABLE IF NOT EXISTS courier_financial_transactions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        courier_account_id BIGINT UNSIGNED NOT NULL,
        account_id BIGINT UNSIGNED NULL,
        transaction_type ENUM("cod_collected","courier_settlement","bank_received") NOT NULL,
        amount DECIMAL(18,4) NOT NULL,
        transaction_date DATE NOT NULL,
        reference VARCHAR(150) NULL,
        notes VARCHAR(500) NULL,
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_courier_finance_business_date (business_id,transaction_date),
        KEY idx_courier_finance_account_type (courier_account_id,transaction_type),
        CONSTRAINT fk_courier_finance_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_courier_finance_courier FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE,
        CONSTRAINT fk_courier_finance_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE SET NULL,
        CONSTRAINT fk_courier_finance_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('CREATE TABLE IF NOT EXISTS courier_disputes (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        courier_account_id BIGINT UNSIGNED NOT NULL,
        shipment_id BIGINT UNSIGNED NULL,
        tracking_id VARCHAR(150) NULL,
        issue_type ENUM("missing_payment","short_payment","duplicate_payment","cod_mismatch","delivery_fee","return_fee","lost_parcel","other") NOT NULL,
        expected_amount DECIMAL(18,4) NULL,
        claimed_amount DECIMAL(18,4) NULL,
        description TEXT NOT NULL,
        status ENUM("open","submitted","waiting_courier","resolved","rejected") NOT NULL DEFAULT "open",
        resolution TEXT NULL,
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id), KEY idx_courier_dispute_business_status (business_id,status),
        CONSTRAINT fk_courier_dispute_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_courier_dispute_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE,
        CONSTRAINT fk_courier_dispute_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE SET NULL,
        CONSTRAINT fk_courier_dispute_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('CREATE TABLE IF NOT EXISTS courier_cost_profiles (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        courier_account_id BIGINT UNSIGNED NOT NULL,
        inside_dhaka_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
        outside_dhaka_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
        cod_percent DECIMAL(8,4) NOT NULL DEFAULT 0,
        return_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
        exchange_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
        packaging_cost DECIMAL(18,4) NOT NULL DEFAULT 0,
        included_weight_kg DECIMAL(8,3) NOT NULL DEFAULT 0.5,
        extra_weight_fee_per_kg DECIMAL(18,4) NOT NULL DEFAULT 0,
        remote_area_surcharge DECIMAL(18,4) NOT NULL DEFAULT 0,
        marketing_cost DECIMAL(18,4) NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (id), UNIQUE KEY uq_courier_cost_profile (business_id,courier_account_id),
        CONSTRAINT fk_courier_cost_profile_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_courier_cost_profile_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
};
