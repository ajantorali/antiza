<?php

declare(strict_types=1);

return static function (PDO $db): void {
    $channelLimits = [
        'basic' => 1,
        'starter' => 3,
        'standard' => 8,
        'premium' => 20,
        'gold' => null,
        'enterprise' => null,
    ];

    $read = $db->prepare('SELECT limits_json FROM subscription_plans WHERE slug=:slug LIMIT 1');
    $write = $db->prepare('UPDATE subscription_plans SET limits_json=:limits WHERE slug=:slug');
    foreach ($channelLimits as $slug => $limit) {
        $read->execute(['slug' => $slug]);
        $rawLimits = $read->fetchColumn();
        if ($rawLimits === false) {
            continue;
        }

        $limits = json_decode((string) $rawLimits, true);
        $limits = is_array($limits) ? $limits : [];
        $limits['sales_channels'] = $limit;
        $write->execute([
            'slug' => $slug,
            'limits' => json_encode($limits, JSON_THROW_ON_ERROR),
        ]);
    }
};
