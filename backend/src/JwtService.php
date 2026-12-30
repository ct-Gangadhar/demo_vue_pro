<?php

declare(strict_types=1);

namespace App;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use UnexpectedValueException;

final class JwtService
{
    public function issueAccessToken(array $user): string
    {
        $now = time();
        $payload = [
            'iss' => Env::get('APP_URL', 'demo-blogs'),
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + Env::int('JWT_ACCESS_TTL', 900),
            'sub' => (string) $user['id'],
            'email' => $user['email'],
            'role' => $user['role'],
            'name' => $user['name'],
            'type' => 'access',
        ];

        return JWT::encode($payload, $this->secret(), 'HS256');
    }

    public function decodeAccessToken(string $token): array
    {
        try {
            $decoded = JWT::decode($token, new Key($this->secret(), 'HS256'));
        } catch (UnexpectedValueException $e) {
            throw new \RuntimeException('Invalid or expired access token.', 401, $e);
        } catch (\Throwable $e) {
            throw new \RuntimeException('Invalid or expired access token.', 401, $e);
        }

        $claims = (array) $decoded;
        if (($claims['type'] ?? '') !== 'access') {
            throw new \RuntimeException('Invalid token type.', 401);
        }

        return $claims;
    }

    public function createRefreshToken(): string
    {
        return bin2hex(random_bytes(48));
    }

    public function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    private function secret(): string
    {
        $secret = Env::get('JWT_SECRET');
        if ($secret === null || strlen($secret) < 32) {
            throw new \RuntimeException('JWT_SECRET must be at least 32 characters.');
        }

        return $secret;
    }
}
