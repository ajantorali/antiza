<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('CREATE TABLE platform_settings (
        setting_key VARCHAR(80) NOT NULL,
        setting_value VARCHAR(255) NOT NULL,
        updated_by_admin BIGINT UNSIGNED NULL,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (setting_key),
        CONSTRAINT fk_platform_settings_admin FOREIGN KEY (updated_by_admin) REFERENCES platform_super_admins(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $db->exec('INSERT INTO platform_settings (setting_key,setting_value) VALUES ("company_name","Business Flow ERP")');

    $db->exec('CREATE TABLE platform_subscription_invoices (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        invoice_number VARCHAR(40) NULL,
        business_id BIGINT UNSIGNED NOT NULL,
        plan_id BIGINT UNSIGNED NOT NULL,
        business_name VARCHAR(190) NOT NULL,
        recipient_name VARCHAR(190) NULL,
        recipient_email VARCHAR(190) NULL,
        issuer_name VARCHAR(190) NOT NULL,
        plan_name VARCHAR(100) NOT NULL,
        plan_slug VARCHAR(80) NOT NULL,
        currency CHAR(3) NOT NULL DEFAULT "BDT",
        period_start DATETIME NOT NULL,
        period_end DATETIME NULL,
        amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        paid_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
        status ENUM("pending","partial","paid","void") NOT NULL DEFAULT "pending",
        note VARCHAR(500) NULL,
        issued_by_admin BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_platform_subscription_invoice_number (invoice_number),
        KEY idx_platform_invoice_business (business_id,created_at),
        KEY idx_platform_invoice_status_date (status,created_at),
        CONSTRAINT fk_platform_invoice_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE RESTRICT,
        CONSTRAINT fk_platform_invoice_plan FOREIGN KEY (plan_id) REFERENCES subscription_plans(id) ON DELETE RESTRICT,
        CONSTRAINT fk_platform_invoice_admin FOREIGN KEY (issued_by_admin) REFERENCES platform_super_admins(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $db->exec('CREATE TABLE platform_subscription_payments (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        invoice_id BIGINT UNSIGNED NOT NULL,
        amount DECIMAL(18,2) NOT NULL,
        payment_method VARCHAR(40) NOT NULL,
        reference VARCHAR(150) NULL,
        note VARCHAR(500) NULL,
        paid_at DATETIME NOT NULL,
        received_by_admin BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_platform_payment_invoice (invoice_id,paid_at),
        KEY idx_platform_payment_date (paid_at),
        CONSTRAINT fk_platform_payment_invoice FOREIGN KEY (invoice_id) REFERENCES platform_subscription_invoices(id) ON DELETE RESTRICT,
        CONSTRAINT fk_platform_payment_admin FOREIGN KEY (received_by_admin) REFERENCES platform_super_admins(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
};
