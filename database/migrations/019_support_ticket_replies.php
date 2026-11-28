<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $exists = $db->prepare(
        'SELECT 1 FROM information_schema.TABLES
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = "support_ticket_replies"'
    );
    $exists->execute();
    if ($exists->fetchColumn()) {
        return;
    }

    $db->exec('CREATE TABLE support_ticket_replies (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        ticket_id BIGINT UNSIGNED NOT NULL,
        sender_type ENUM("business","platform") NOT NULL,
        user_id BIGINT UNSIGNED NULL,
        message TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY idx_support_ticket_replies_ticket (ticket_id, created_at),
        CONSTRAINT fk_support_ticket_replies_ticket FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE,
        CONSTRAINT fk_support_ticket_replies_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
};
