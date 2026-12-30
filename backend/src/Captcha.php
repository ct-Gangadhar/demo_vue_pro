<?php

declare(strict_types=1);

namespace App;

final class Captcha
{
    private const SESSION_KEY = 'login_captcha';
    private const TTL = 300;
    private const LENGTH = 5;
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function issue(): array
    {
        self::ensureSession();

        $code = self::randomCode();
        $id = bin2hex(random_bytes(16));

        $_SESSION[self::SESSION_KEY] = [
            'id' => $id,
            'hash' => password_hash(strtolower($code), PASSWORD_DEFAULT),
            'expires_at' => time() + self::TTL,
        ];

        return [
            'captcha_id' => $id,
            'image' => 'data:image/svg+xml;base64,' . base64_encode(self::renderSvg($code)),
            'expires_in' => self::TTL,
        ];
    }

    public static function verify(?string $id, ?string $code): bool
    {
        self::ensureSession();

        $stored = $_SESSION[self::SESSION_KEY] ?? null;
        unset($_SESSION[self::SESSION_KEY]);

        if (!is_array($stored) || !$id || !$code) {
            return false;
        }

        if (!hash_equals((string) $stored['id'], $id)) {
            return false;
        }

        if ((int) ($stored['expires_at'] ?? 0) < time()) {
            return false;
        }

        return password_verify(strtolower(trim($code)), (string) $stored['hash']);
    }

    private static function ensureSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_start([
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_path' => '/',
            'use_strict_mode' => true,
        ]);
    }

    private static function randomCode(): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, $max)];
        }

        return $code;
    }

    private static function renderSvg(string $code): string
    {
        $width = 180;
        $height = 56;
        $chars = '';
        $noise = '';

        for ($i = 0; $i < 6; $i++) {
            $x1 = random_int(0, $width);
            $y1 = random_int(0, $height);
            $x2 = random_int(0, $width);
            $y2 = random_int(0, $height);
            $noise .= sprintf(
                '<line x1="%d" y1="%d" x2="%d" y2="%d" stroke="#94a3b8" stroke-width="1" />',
                $x1,
                $y1,
                $x2,
                $y2
            );
        }

        $length = strlen($code);
        for ($i = 0; $i < $length; $i++) {
            $x = 18 + ($i * 32);
            $y = random_int(34, 42);
            $rotate = random_int(-18, 18);
            $char = htmlspecialchars($code[$i], ENT_QUOTES | ENT_XML1, 'UTF-8');
            $chars .= sprintf(
                '<text x="%d" y="%d" fill="#0f172a" font-size="28" font-family="Georgia, serif" font-weight="700" transform="rotate(%d %d %d)">%s</text>',
                $x,
                $y,
                $rotate,
                $x,
                $y,
                $char
            );
        }

        return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$width}" height="{$height}" viewBox="0 0 {$width} {$height}" role="img" aria-label="Captcha">
  <rect width="100%" height="100%" rx="8" fill="#f1f5f9"/>
  {$noise}
  {$chars}
</svg>
SVG;
    }
}
