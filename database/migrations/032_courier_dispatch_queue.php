<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS courier_dispatch_batches (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  delivery_zone ENUM('inside_dhaka','outside_dhaka','remote') NOT NULL DEFAULT 'outside_dhaka',
  parcel_weight_kg DECIMAL(8,2) NOT NULL DEFAULT 0.50,
  status ENUM('queued','processing','completed','completed_with_errors') NOT NULL DEFAULT 'queued',
  total_count INT UNSIGNED NOT NULL DEFAULT 0,
  sent_count INT UNSIGNED NOT NULL DEFAULT 0,
  failed_count INT UNSIGNED NOT NULL DEFAULT 0,
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dispatch_batch_business (business_id, created_at),
  KEY idx_dispatch_batch_courier (courier_account_id),
  CONSTRAINT fk_dispatch_batch_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_dispatch_batch_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id),
  CONSTRAINT fk_dispatch_batch_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);

    $db->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS courier_dispatch_jobs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  delivery_zone ENUM('inside_dhaka','outside_dhaka','remote') NOT NULL DEFAULT 'outside_dhaka',
  parcel_weight_kg DECIMAL(8,2) NOT NULL DEFAULT 0.50,
  status ENUM('queued','processing','sent','failed','uncertain') NOT NULL DEFAULT 'queued',
  attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  shipment_id BIGINT UNSIGNED NULL,
  last_error TEXT NULL,
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dispatch_job_queue (status, id),
  KEY idx_dispatch_job_business_order (business_id, order_id, status),
  KEY idx_dispatch_job_batch (batch_id, status),
  CONSTRAINT fk_dispatch_job_batch FOREIGN KEY (batch_id) REFERENCES courier_dispatch_batches(id) ON DELETE CASCADE,
  CONSTRAINT fk_dispatch_job_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_dispatch_job_order FOREIGN KEY (order_id) REFERENCES orders(id),
  CONSTRAINT fk_dispatch_job_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id),
  CONSTRAINT fk_dispatch_job_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL);
};
