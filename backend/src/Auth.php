<?php

declare(strict_types=1);

namespace App;

use PDO;

final class Auth
{
    public function __construct(
        private readonly JwtService $jwt = new JwtService(),
    ) {
    }

    public function requireUser(Request $request): array
    {
        $user = $this->authenticateJwt($request);
        $request->user = $user;
        $request->authType = 'jwt';

        return $user;
    }

    public function requireAdmin(Request $request): array
    {
        $user = $this->requireUser($request);
        if ($user['role'] !== 'admin') {
            Response::error('Only administrators can perform this action.', 403);
        }

        return $user;
    }

    public function requireModule(Request $request, string $module): array
    {
        $user = $this->requireUser($request);
        if (!$this->userHasModule($user, $module)) {
            Response::error('You do not have access to the ' . $module . ' module.', 403);
        }

        return $user;
    }

    public function requireAdminModule(Request $request, string $module): array
    {
        $user = $this->requireModule($request, $module);
        if ($user['role'] !== 'admin') {
            Response::error('Only administrators can edit or delete records.', 403);
        }

        return $user;
    }

    public function requireRestModule(Request $request, string $module): array
    {
        if (!Settings::bool('rest_api_enabled', true)) {
            Response::error('The REST API service is disabled.', 403);
        }

        if (!in_array($module, Modules::REST, true) || !Settings::bool('rest_api_' . $module . '_enabled', true)) {
            Response::error('The ' . $module . ' REST API module is disabled.', 403);
        }

        $apiKey = $request->apiKey();
        if ($apiKey) {
            $token = $this->authenticateApiKey($apiKey);
            $modules = Modules::normalize($token['modules']);
            if (!in_array($module, $modules, true)) {
                Response::error('This API token does not include the ' . $module . ' module.', 403);
            }

            $user = [
                'id' => (int) $token['created_by'],
                'name' => $token['name'],
                'email' => null,
                'role' => ((int) $token['can_write'] === 1) ? 'admin' : 'user',
                'status' => 'active',
                'avatar' => null,
                'modules' => $modules,
                'token_id' => (int) $token['id'],
                'can_write' => (int) $token['can_write'] === 1,
            ];
            $request->user = $user;
            $request->authType = 'api_key';
            $request->apiToken = $token;

            return $user;
        }

        $user = $this->authenticateJwt($request);
        if (!$this->userHasModule($user, $module) && $user['role'] !== 'admin') {
            Response::error('You do not have access to the ' . $module . ' module.', 403);
        }
        if ($user['role'] !== 'admin' && !$this->userHasModule($user, 'api')) {
            Response::error('REST API access is limited to administrators or users with API module access.', 403);
        }

        $request->user = $user;
        $request->authType = 'jwt';

        return $user;
    }

    public function requireRestCreate(Request $request, string $module): array
    {
        $user = $this->requireRestModule($request, $module);

        if ($request->authType === 'api_key' && empty($user['can_write'])) {
            Response::error('This API token is read-only.', 403);
        }

        return $user;
    }

    public function requireRestWrite(Request $request, string $module): array
    {
        $user = $this->requireRestModule($request, $module);

        if ($request->authType === 'api_key') {
            if (empty($user['can_write'])) {
                Response::error('This API token is read-only.', 403);
            }
            return $user;
        }

        if ($user['role'] !== 'admin') {
            Response::error('Only administrators can edit or delete records through the REST API.', 403);
        }

        return $user;
    }

    public function userHasModule(array $user, string $module): bool
    {
        if (($user['role'] ?? '') === 'admin') {
            return true;
        }

        $modules = $user['modules'] ?? $this->modulesForUser((int) $user['id']);
        return in_array($module, $modules, true);
    }

    public function modulesForUser(int $userId, ?string $role = null): array
    {
        if ($role === 'admin') {
            return Modules::ALL;
        }

        if ($role === null) {
            $stmt = Database::pdo()->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $userId]);
            $role = (string) $stmt->fetchColumn();
            if ($role === 'admin') {
                return Modules::ALL;
            }
        }

        $stmt = Database::pdo()->prepare('SELECT module_key FROM user_modules WHERE user_id = :id ORDER BY module_key');
        $stmt->execute(['id' => $userId]);
        $modules = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];

        return Modules::normalize($modules);
    }

    public function syncUserModules(int $userId, string $role, array $modules): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('DELETE FROM user_modules WHERE user_id = :id')->execute(['id' => $userId]);

        $assigned = $role === 'admin' ? Modules::ALL : Modules::normalize($modules);
        if ($role !== 'admin' && $assigned === []) {
            $assigned = Modules::DEFAULT_USER;
        }
        if ($role !== 'admin' && !in_array('dashboard', $assigned, true)) {
            array_unshift($assigned, 'dashboard');
        }

        $stmt = $pdo->prepare('INSERT INTO user_modules (user_id, module_key) VALUES (:user_id, :module_key)');
        foreach ($assigned as $module) {
            $stmt->execute([
                'user_id' => $userId,
                'module_key' => $module,
            ]);
        }
    }

    public function publicUser(array $user): array
    {
        $id = (int) $user['id'];
        $role = (string) $user['role'];

        return [
            'id' => $id,
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $role,
            'status' => $user['status'],
            'avatar' => $user['avatar'],
            'modules' => $user['modules'] ?? $this->modulesForUser($id, $role),
            'last_login_at' => $user['last_login_at'] ?? null,
            'created_at' => $user['created_at'] ?? null,
            'updated_at' => $user['updated_at'] ?? null,
        ];
    }

    public function persistRefreshToken(int $userId, string $refreshToken, Request $request): void
    {
        $ttl = Env::int('JWT_REFRESH_TTL', 604800);
        $stmt = Database::pdo()->prepare(
            'INSERT INTO refresh_tokens (user_id, token_hash, expires_at, user_agent, ip_address)
             VALUES (:user_id, :token_hash, :expires_at, :user_agent, :ip_address)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'token_hash' => $this->jwt->hashToken($refreshToken),
            'expires_at' => date('Y-m-d H:i:s', time() + $ttl),
            'user_agent' => $request->userAgent(),
            'ip_address' => $request->ip(),
        ]);
    }

    public function findValidRefreshToken(string $refreshToken): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT rt.*, u.id AS uid, u.name, u.email, u.role, u.status, u.avatar, u.last_login_at, u.created_at, u.updated_at
             FROM refresh_tokens rt
             INNER JOIN users u ON u.id = rt.user_id
             WHERE rt.token_hash = :hash
               AND rt.revoked_at IS NULL
               AND rt.expires_at > NOW()
             LIMIT 1'
        );
        $stmt->execute(['hash' => $this->jwt->hashToken($refreshToken)]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    public function revokeRefreshToken(string $refreshToken): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE refresh_tokens SET revoked_at = NOW() WHERE token_hash = :hash AND revoked_at IS NULL'
        );
        $stmt->execute(['hash' => $this->jwt->hashToken($refreshToken)]);
    }

    public function revokeAllForUser(int $userId): void
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE refresh_tokens SET revoked_at = NOW() WHERE user_id = :user_id AND revoked_at IS NULL'
        );
        $stmt->execute(['user_id' => $userId]);
    }

    public function setRefreshCookie(string $token): void
    {
        $ttl = Env::int('JWT_REFRESH_TTL', 604800);
        setcookie('refresh_token', $token, [
            'expires' => time() + $ttl,
            'path' => '/',
            'secure' => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public function clearRefreshCookie(): void
    {
        setcookie('refresh_token', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => false,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public function findUserByEmail(string $email): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        return $user ?: null;
    }

    public function touchLogin(int $userId): void
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $userId]);
    }

    private function authenticateJwt(Request $request): array
    {
        $token = $request->bearerToken();
        if (!$token) {
            Response::error('Authentication required.', 401);
        }

        if (str_starts_with($token, 'dbk_')) {
            Response::error('API tokens can only be used with the REST API service.', 401);
        }

        try {
            $claims = $this->jwt->decodeAccessToken($token);
        } catch (\RuntimeException $e) {
            Response::error($e->getMessage(), 401);
        }

        $stmt = Database::pdo()->prepare(
            'SELECT id, name, email, role, status, avatar, last_login_at, created_at, updated_at
             FROM users WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => (int) $claims['sub']]);
        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'active') {
            Response::error('Account is inactive or no longer exists.', 401);
        }

        $user['id'] = (int) $user['id'];
        $user['modules'] = $this->modulesForUser($user['id'], $user['role']);

        return $user;
    }

    private function authenticateApiKey(string $apiKey): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM api_tokens WHERE token_hash = :hash LIMIT 1'
        );
        $stmt->execute(['hash' => hash('sha256', $apiKey)]);
        $token = $stmt->fetch();

        if (!$token || $token['status'] !== 'active') {
            Response::error('API token is invalid or revoked.', 401);
        }

        if (!empty($token['expires_at']) && strtotime((string) $token['expires_at']) < time()) {
            Response::error('API token has expired.', 401);
        }

        Database::pdo()->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = :id')
            ->execute(['id' => $token['id']]);

        return $token;
    }
}
