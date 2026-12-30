<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Database;
use App\Request;
use App\Response;
use App\Validator;

final class SettingController
{
    public function __construct(private readonly Auth $auth = new Auth())
    {
    }

    public function index(Request $request): never
    {
        $this->auth->requireModule($request, 'settings');
        $group = trim((string) $request->input('group', ''));
        $sql = 'SELECT s.*, u.name AS updated_by_name
                FROM settings s
                LEFT JOIN users u ON u.id = s.updated_by';
        $params = [];

        if ($group !== '') {
            $sql .= ' WHERE s.setting_group = :group';
            $params['group'] = $group;
        }

        $sql .= ' ORDER BY s.setting_group ASC, s.setting_key ASC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
        }

        Response::success($rows);
    }

    public function show(Request $request): never
    {
        $this->auth->requireModule($request, 'settings');
        Response::success($this->find((int) $request->params['id']));
    }

    public function store(Request $request): never
    {
        $user = $this->auth->requireModule($request, 'settings');
        $payload = $this->validated($request);

        try {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO settings (setting_key, setting_value, setting_group, description, updated_by)
                 VALUES (:setting_key, :setting_value, :setting_group, :description, :updated_by)'
            );
            $stmt->execute([
                'setting_key' => $payload['setting_key'],
                'setting_value' => $payload['setting_value'],
                'setting_group' => $payload['setting_group'],
                'description' => $payload['description'],
                'updated_by' => $user['id'],
            ]);
        } catch (\PDOException $e) {
            Response::error('That setting key already exists.', 422, ['setting_key' => 'Key already exists.']);
        }

        Response::success($this->find((int) Database::pdo()->lastInsertId()), 'Setting created.', 201);
    }

    public function update(Request $request): never
    {
        $user = $this->auth->requireAdminModule($request, 'settings');
        $setting = $this->find((int) $request->params['id']);
        $payload = $this->validated($request, $setting);

        try {
            $stmt = Database::pdo()->prepare(
                'UPDATE settings
                 SET setting_key = :setting_key, setting_value = :setting_value, setting_group = :setting_group,
                     description = :description, updated_by = :updated_by
                 WHERE id = :id'
            );
            $stmt->execute([
                'setting_key' => $payload['setting_key'],
                'setting_value' => $payload['setting_value'],
                'setting_group' => $payload['setting_group'],
                'description' => $payload['description'],
                'updated_by' => $user['id'],
                'id' => $setting['id'],
            ]);
        } catch (\PDOException $e) {
            Response::error('That setting key already exists.', 422, ['setting_key' => 'Key already exists.']);
        }

        Response::success($this->find((int) $setting['id']), 'Setting updated.');
    }

    public function destroy(Request $request): never
    {
        $this->auth->requireAdminModule($request, 'settings');
        $setting = $this->find((int) $request->params['id']);
        Database::pdo()->prepare('DELETE FROM settings WHERE id = :id')->execute(['id' => $setting['id']]);

        Response::success(null, 'Setting deleted.');
    }

    private function validated(Request $request, ?array $existing = null): array
    {
        $key = strtolower(trim((string) $request->input('setting_key', $existing['setting_key'] ?? '')));
        $value = (string) $request->input('setting_value', $existing['setting_value'] ?? '');
        $group = strtolower(trim((string) $request->input('setting_group', $existing['setting_group'] ?? 'general')));
        $description = trim((string) $request->input('description', $existing['description'] ?? ''));

        $validator = new Validator();
        $validator->required('setting_key', $key, 'Key');
        $validator->maxLength('setting_key', $key, 120, 'Key');
        $validator->regex('setting_key', $key, '/^[a-z0-9_.-]+$/', 'Use a lowercase key with letters, numbers, dots, dashes, or underscores.');
        $validator->required('setting_value', $value, 'Value');
        $validator->maxLength('setting_value', $value, 2000, 'Value');
        $validator->required('setting_group', $group, 'Group');
        $validator->maxLength('setting_group', $group, 80, 'Group');
        $validator->regex('setting_group', $group, '/^[a-z0-9_-]+$/', 'Group may contain lowercase letters, numbers, dashes, or underscores.');
        $validator->maxLength('description', $description, 255, 'Description');
        $validator->throwIfFailed();

        return [
            'setting_key' => $key,
            'setting_value' => $value,
            'setting_group' => $group,
            'description' => $description !== '' ? $description : null,
        ];
    }

    private function find(int $id): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT s.*, u.name AS updated_by_name
             FROM settings s
             LEFT JOIN users u ON u.id = s.updated_by
             WHERE s.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            Response::error('Setting not found.', 404);
        }

        $row['id'] = (int) $row['id'];
        return $row;
    }
}
