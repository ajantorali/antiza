<?php

declare(strict_types=1);

namespace App\Core;

final class WorkspaceTheme
{
    /** @return array<string, array{name:string,description:string,brand:string,soft:string,page:string}> */
    public static function all(): array
    {
        return [
            'ocean' => ['name' => 'Ocean blue', 'description' => 'Clear and familiar', 'brand' => '#3659d9', 'soft' => '#eef2ff', 'page' => '#f4f7fc'],
            'forest' => ['name' => 'Forest green', 'description' => 'Calm and grounded', 'brand' => '#16805f', 'soft' => '#e8f6f0', 'page' => '#f3f8f5'],
            'violet' => ['name' => 'Royal violet', 'description' => 'Distinct and confident', 'brand' => '#7048c8', 'soft' => '#f1edfb', 'page' => '#f7f5fb'],
            'sunset' => ['name' => 'Warm sunset', 'description' => 'Bright and energetic', 'brand' => '#cf5938', 'soft' => '#fff0e9', 'page' => '#fbf6f3'],
            'graphite' => ['name' => 'Graphite teal', 'description' => 'Focused and modern', 'brand' => '#256b78', 'soft' => '#e8f3f4', 'page' => '#f3f7f8'],
        ];
    }

    public static function normalize(mixed $theme): string
    {
        $value = is_string($theme) ? $theme : '';
        return array_key_exists($value, self::all()) ? $value : 'ocean';
    }
}
