<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Database;
use App\Modules;
use App\Request;
use App\Response;
use App\Settings;
use App\Validator;

final class RestApiController
{
    public function __construct(private readonly Auth $auth = new Auth())
    {
    }

    public function info(Request $request): never
    {
        $galleryEnabled = Settings::bool('rest_api_enabled', true) && Settings::bool('rest_api_gallery_enabled', true);
        $postsEnabled = Settings::bool('rest_api_enabled', true) && Settings::bool('rest_api_posts_enabled', true);

        Response::success([
            'name' => 'Demo Blogs REST API',
            'version' => 'v1',
            'enabled' => Settings::bool('rest_api_enabled', true),
            'modules' => [
                'gallery' => $galleryEnabled,
                'posts' => $postsEnabled,
            ],
            'auth' => [
                'api_key_header' => 'X-Api-Key',
                'bearer' => 'Authorization: Bearer <api-token-or-jwt>',
            ],
            'endpoints' => [
                'GET /api/v1',
                'GET /api/v1/gallery/categories',
                'GET /api/v1/gallery',
                'GET /api/v1/gallery/{id}',
                'POST /api/v1/gallery',
                'PUT /api/v1/gallery/{id}',
                'DELETE /api/v1/gallery/{id}',
                'GET /api/v1/posts',
                'GET /api/v1/posts/{id}',
                'POST /api/v1/posts',
                'PUT /api/v1/posts/{id}',
                'DELETE /api/v1/posts/{id}',
            ],
        ]);
    }

    public function adminSettings(Request $request): never
    {
        $this->auth->requireAdminModule($request, 'api');
        Response::success($this->settingsPayload());
    }

    public function updateSettings(Request $request): never
    {
        $admin = $this->auth->requireAdminModule($request, 'api');
        $enabled = $this->flag($request->input('rest_api_enabled', Settings::get('rest_api_enabled', '1')));
        $gallery = $this->flag($request->input('rest_api_gallery_enabled', Settings::get('rest_api_gallery_enabled', '1')));
        $posts = $this->flag($request->input('rest_api_posts_enabled', Settings::get('rest_api_posts_enabled', '1')));

        Settings::set('rest_api_enabled', $enabled, (int) $admin['id']);
        Settings::set('rest_api_gallery_enabled', $gallery, (int) $admin['id']);
        Settings::set('rest_api_posts_enabled', $posts, (int) $admin['id']);

        Response::success($this->settingsPayload(), 'REST API settings updated.');
    }

    public function tokens(Request $request): never
    {
        $this->auth->requireAdminModule($request, 'api');
        $rows = Database::pdo()->query(
            'SELECT t.id, t.name, t.token_prefix, t.modules, t.can_write, t.status, t.last_used_at, t.expires_at,
                    t.created_at, u.name AS created_by_name
             FROM api_tokens t
             INNER JOIN users u ON u.id = t.created_by
             ORDER BY t.created_at DESC'
        )->fetchAll();

        foreach ($rows as &$row) {
            $row = $this->presentToken($row);
        }

        Response::success($rows);
    }

    public function createToken(Request $request): never
    {
        $admin = $this->auth->requireAdminModule($request, 'api');
        $name = trim((string) $request->input('name', ''));
        $modules = Modules::normalize($request->input('modules', []));
        $modules = array_values(array_intersect($modules, Modules::REST));
        $canWrite = $this->flag($request->input('can_write', '0')) === '1';
        $expiresAt = trim((string) $request->input('expires_at', ''));

        $validator = new Validator();
        $validator->required('name', $name, 'Name');
        $validator->minLength('name', $name, 3, 'Name');
        $validator->maxLength('name', $name, 120, 'Name');
        if ($modules === []) {
            $validator->add('modules', 'Select at least one REST API module.');
        }
        if ($expiresAt !== '') {
            $date = \DateTime::createFromFormat('Y-m-d', $expiresAt);
            if (!$date || $date->format('Y-m-d') !== $expiresAt) {
                $validator->add('expires_at', 'Expiry date must be a valid date in YYYY-MM-DD format.');
            }
        }
        $validator->throwIfFailed();

        $plain = 'dbk_' . bin2hex(random_bytes(24));
        $stmt = Database::pdo()->prepare(
            'INSERT INTO api_tokens (name, token_prefix, token_hash, modules, can_write, created_by, expires_at)
             VALUES (:name, :token_prefix, :token_hash, :modules, :can_write, :created_by, :expires_at)'
        );
        $stmt->execute([
            'name' => $name,
            'token_prefix' => substr($plain, 0, 12),
            'token_hash' => hash('sha256', $plain),
            'modules' => implode(',', $modules),
            'can_write' => $canWrite ? 1 : 0,
            'created_by' => $admin['id'],
            'expires_at' => $expiresAt !== '' ? $expiresAt . ' 23:59:59' : null,
        ]);

        $token = $this->findToken((int) Database::pdo()->lastInsertId());
        $token['token'] = $plain;

        Response::success($token, 'API token created. Copy it now; it will not be shown again.', 201);
    }

    public function revokeToken(Request $request): never
    {
        $this->auth->requireAdminModule($request, 'api');
        $token = $this->findToken((int) $request->params['id']);
        Database::pdo()->prepare("UPDATE api_tokens SET status = 'revoked' WHERE id = :id")
            ->execute(['id' => $token['id']]);

        Response::success($this->findToken((int) $token['id']), 'API token revoked.');
    }

    private function settingsPayload(): array
    {
        return [
            'rest_api_enabled' => Settings::bool('rest_api_enabled', true),
            'rest_api_gallery_enabled' => Settings::bool('rest_api_gallery_enabled', true),
            'rest_api_posts_enabled' => Settings::bool('rest_api_posts_enabled', true),
            'modules' => Modules::REST,
        ];
    }

    private function flag(mixed $value): string
    {
        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'on'], true) ? '1' : '0';
    }

    private function findToken(int $id): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT t.id, t.name, t.token_prefix, t.modules, t.can_write, t.status, t.last_used_at, t.expires_at,
                    t.created_at, u.name AS created_by_name
             FROM api_tokens t
             INNER JOIN users u ON u.id = t.created_by
             WHERE t.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            Response::error('API token not found.', 404);
        }

        return $this->presentToken($row);
    }

    private function presentToken(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['can_write'] = (int) $row['can_write'] === 1;
        $row['modules'] = Modules::normalize($row['modules']);
        return $row;
    }
}
