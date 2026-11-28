<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $db->exec(
        'INSERT INTO courier_providers (name,code,is_live_supported)
         VALUES ("Pathao","pathao",1)
         ON DUPLICATE KEY UPDATE name=VALUES(name),is_live_supported=1'
    );
};
