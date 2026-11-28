<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec('ALTER TABLE business_users
        MODIFY status ENUM("active","inactive","invited","removed") NOT NULL DEFAULT "active",
        ADD COLUMN staff_code VARCHAR(30) NULL AFTER user_id,
        ADD COLUMN removed_at DATETIME NULL AFTER joined_at,
        ADD COLUMN removed_by BIGINT UNSIGNED NULL AFTER removed_at,
        ADD UNIQUE KEY uq_business_staff_code (business_id,staff_code),
        ADD KEY idx_business_member_status (business_id,status,created_at),
        ADD CONSTRAINT fk_business_user_removed_by FOREIGN KEY (removed_by) REFERENCES users(id) ON DELETE SET NULL');
    $db->exec('UPDATE business_users SET staff_code=CONCAT("ST-",LPAD(id,6,"0")) WHERE staff_code IS NULL');
    $db->exec('ALTER TABLE business_users MODIFY staff_code VARCHAR(30) NOT NULL');
    $db->exec('CREATE TABLE business_activity_logs (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        business_id BIGINT UNSIGNED NOT NULL,
        actor_user_id BIGINT UNSIGNED NULL,
        actor_membership_id BIGINT UNSIGNED NULL,
        event_key VARCHAR(100) NOT NULL,
        subject_type VARCHAR(80) NULL,
        subject_id VARCHAR(100) NULL,
        summary VARCHAR(255) NOT NULL,
        metadata_json JSON NULL,
        request_id CHAR(36) NULL,
        ip_address VARCHAR(45) NULL,
        user_agent VARCHAR(255) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_activity_business_time (business_id,created_at,id),
        KEY idx_activity_actor_time (business_id,actor_membership_id,created_at),
        KEY idx_activity_subject_time (business_id,subject_type,subject_id,created_at),
        KEY idx_activity_event_time (business_id,event_key,created_at),
        CONSTRAINT fk_activity_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
        CONSTRAINT fk_activity_user FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
        CONSTRAINT fk_activity_membership FOREIGN KEY (actor_membership_id) REFERENCES business_users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
};
