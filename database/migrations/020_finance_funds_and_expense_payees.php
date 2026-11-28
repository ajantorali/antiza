<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $column = $db->prepare(
        'SELECT 1 FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME="expenses" AND COLUMN_NAME="payee"'
    );
    $column->execute();
    if (!$column->fetchColumn()) {
        $db->exec('ALTER TABLE expenses ADD COLUMN payee VARCHAR(150) NULL AFTER category');
        $db->exec('ALTER TABLE expenses ADD KEY idx_expense_business_payee_date (business_id,payee,expense_date)');
    }

    $db->exec('CREATE TABLE IF NOT EXISTS account_transactions (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        account_id BIGINT UNSIGNED NOT NULL,
        transaction_type ENUM("deposit") NOT NULL DEFAULT "deposit",
        amount DECIMAL(18,4) NOT NULL,
        transaction_date DATE NOT NULL,
        reference VARCHAR(150) NULL,
        notes TEXT NULL,
        created_by BIGINT UNSIGNED NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_account_tx_business_account_date (business_id,account_id,transaction_date),
        CONSTRAINT fk_account_tx_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_account_tx_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE,
        CONSTRAINT fk_account_tx_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
};
