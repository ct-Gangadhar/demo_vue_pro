<?php

declare(strict_types=1);

namespace App;

final class Settings
{
    public static function get(string $key, ?string $default = null): ?string
    {
        $stmt = Database::pdo()->prepare('SELECT setting_value FROM settings WHERE setting_key = :key LIMIT 1');
        $stmt->execute(['key' => $key]);
        $value = $stmt->fetchColumn();

        return $value === false ? $default : (string) $value;
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $value = strtolower((string) self::get($key, $default ? '1' : '0'));
        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }

    public static function set(string $key, string $value, int $userId): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE settings SET setting_value = :value, updated_by = :updated_by WHERE setting_key = :key'
        );
        $stmt->execute([
            'value' => $value,
            'updated_by' => $userId,
            'key' => $key,
        ]);
    }
}
