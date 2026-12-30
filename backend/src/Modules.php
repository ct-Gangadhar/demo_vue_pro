<?php

declare(strict_types=1);

namespace App;

final class Modules
{
    public const ALL = ['dashboard', 'gallery', 'posts', 'users', 'settings', 'api'];
    public const DEFAULT_USER = ['dashboard', 'gallery', 'posts'];
    public const REST = ['gallery', 'posts'];

    public static function labels(): array
    {
        return [
            'dashboard' => 'Dashboard',
            'gallery' => 'Image Gallery',
            'posts' => 'Posts',
            'users' => 'Users',
            'settings' => 'Settings',
            'api' => 'REST API',
        ];
    }

    public static function normalize(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : preg_split('/\s*,\s*/', $value);
        }

        if (!is_array($value)) {
            return [];
        }

        $modules = [];
        foreach ($value as $module) {
            $key = strtolower(trim((string) $module));
            if (in_array($key, self::ALL, true) && !in_array($key, $modules, true)) {
                $modules[] = $key;
            }
        }

        return $modules;
    }
}
