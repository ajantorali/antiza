<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $query = $db->prepare('SELECT limits_json FROM subscription_plans WHERE slug="basic" LIMIT 1');
    $query->execute();
    $raw = $query->fetchColumn();
    if ($raw === false) return;
    $limits = json_decode((string)$raw, true);
    $limits = is_array($limits) ? $limits : [];
    $limits['supplier_limit'] = 1;
    $save = $db->prepare('UPDATE subscription_plans SET limits_json=:limits WHERE slug="basic"');
    $save->execute(['limits'=>json_encode($limits, JSON_THROW_ON_ERROR)]);
};
