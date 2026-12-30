<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Database;
use App\Request;
use App\Response;
use App\Uploader;
use App\Validator;

final class UserController
{
    public function __construct(private readonly Auth $auth = new Auth())
    {
    }

    public function index(Request $request): never
    {
        $this->auth->requireModule($request, 'users');
        $search = trim((string) $request->input('q', ''));
        $sql = 'SELECT id, name, email, role, status, avatar, last_login_at, created_at, updated_at FROM users';
        $params = [];

        if ($search !== '') {
            $sql .= ' WHERE name LIKE :q OR email LIKE :q';
            $params['q'] = '%' . $search . '%';
        }

        $sql .= ' ORDER BY created_at DESC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row = $this->auth->publicUser($row);
        }

        Response::success($rows);
    }

    public function show(Request $request): never
    {
        $this->auth->requireModule($request, 'users');
        Response::success($this->auth->publicUser($this->find((int) $request->params['id'])));
    }

    public function store(Request $request): never
    {
        $actor = $this->auth->requireModule($request, 'users');
        $payload = $this->validated($request, true, null, $actor);

        if ($payload['role'] === 'admin' && $actor['role'] !== 'admin') {
            Response::error('Only administrators can create admin accounts.', 403);
        }

        $avatar = null;
        if (!empty($request->files['avatar']) && ($request->files['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $avatar = Uploader::store($request->files['avatar'], 'avatars')['path'];
            } catch (\RuntimeException $e) {
                Response::error($e->getMessage(), 422, ['avatar' => $e->getMessage()]);
            }
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO users (name, email, password, role, status, avatar)
             VALUES (:name, :email, :password, :role, :status, :avatar)'
        );

        try {
            $stmt->execute([
                'name' => $payload['name'],
                'email' => $payload['email'],
                'password' => password_hash($payload['password'], PASSWORD_DEFAULT),
                'role' => $payload['role'],
                'status' => $payload['status'],
                'avatar' => $avatar,
            ]);
        } catch (\PDOException $e) {
            Response::error('That email address is already in use.', 422, ['email' => 'Email already exists.']);
        }

        $userId = (int) Database::pdo()->lastInsertId();
        $this->auth->syncUserModules($userId, $payload['role'], $payload['modules']);

        Response::success($this->auth->publicUser($this->find($userId)), 'User created.', 201);
    }

    public function update(Request $request): never
    {
        $actor = $this->auth->requireAdminModule($request, 'users');
        $user = $this->find((int) $request->params['id']);
        $payload = $this->validated($request, false, $user, $actor);

        if ($user['role'] === 'admin' && $payload['role'] !== 'admin' && $this->adminCount() <= 1) {
            Response::error('The last administrator cannot be demoted.', 422);
        }

        $avatar = $user['avatar'];
        if (!empty($request->files['avatar']) && ($request->files['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $upload = Uploader::store($request->files['avatar'], 'avatars');
            } catch (\RuntimeException $e) {
                Response::error($e->getMessage(), 422, ['avatar' => $e->getMessage()]);
            }
            Uploader::delete($user['avatar']);
            $avatar = $upload['path'];
        }

        $sql = 'UPDATE users SET name = :name, email = :email, role = :role, status = :status, avatar = :avatar';
        $params = [
            'name' => $payload['name'],
            'email' => $payload['email'],
            'role' => $payload['role'],
            'status' => $payload['status'],
            'avatar' => $avatar,
            'id' => $user['id'],
        ];

        if ($payload['password'] !== '') {
            $sql .= ', password = :password';
            $params['password'] = password_hash($payload['password'], PASSWORD_DEFAULT);
        }

        $sql .= ' WHERE id = :id';

        try {
            Database::pdo()->prepare($sql)->execute($params);
        } catch (\PDOException $e) {
            Response::error('That email address is already in use.', 422, ['email' => 'Email already exists.']);
        }

        $this->auth->syncUserModules((int) $user['id'], $payload['role'], $payload['modules']);

        if ($payload['status'] !== 'active') {
            $this->auth->revokeAllForUser((int) $user['id']);
        }

        Response::success($this->auth->publicUser($this->find((int) $user['id'])), 'User updated.');
    }

    public function destroy(Request $request): never
    {
        $actor = $this->auth->requireAdminModule($request, 'users');
        $user = $this->find((int) $request->params['id']);

        if ((int) $user['id'] === (int) $actor['id']) {
            Response::error('You cannot delete your own account.', 422);
        }

        if ($user['role'] === 'admin' && $this->adminCount() <= 1) {
            Response::error('The last administrator cannot be deleted.', 422);
        }

        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM posts WHERE author_id = :id');
        $stmt->execute(['id' => $user['id']]);
        if ((int) $stmt->fetchColumn() > 0) {
            Response::error('This user still owns posts. Reassign or delete those posts first.', 422);
        }

        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM gallery_images WHERE uploaded_by = :id');
        $stmt->execute(['id' => $user['id']]);
        if ((int) $stmt->fetchColumn() > 0) {
            Response::error('This user still owns gallery images. Reassign or delete those images first.', 422);
        }

        Database::pdo()->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $user['id']]);
        Uploader::delete($user['avatar']);

        Response::success(null, 'User deleted.');
    }

    private function validated(Request $request, bool $creating, ?array $existing = null, ?array $actor = null): array
    {
        $name = trim((string) $request->input('name', $existing['name'] ?? ''));
        $email = strtolower(trim((string) $request->input('email', $existing['email'] ?? '')));
        $password = (string) $request->input('password', '');
        $passwordConfirmation = (string) $request->input('password_confirmation', $password);
        $role = (string) $request->input('role', $existing['role'] ?? 'user');
        $status = (string) $request->input('status', $existing['status'] ?? 'active');
        $modules = \App\Modules::normalize($request->input('modules', $existing['modules'] ?? \App\Modules::DEFAULT_USER));
        if (($actor['role'] ?? '') !== 'admin') {
            $role = $existing['role'] ?? 'user';
            $modules = \App\Modules::DEFAULT_USER;
        }

        $validator = new Validator();
        $validator->required('name', $name, 'Name');
        $validator->minLength('name', $name, 2, 'Name');
        $validator->maxLength('name', $name, 120, 'Name');
        $validator->regex('name', $name, '/^[\p{L}\p{M} .\'-]+$/u', 'Name may contain letters, spaces, apostrophes, dots, and hyphens only.');
        $validator->email('email', $email);
        $validator->password('password', $password, $creating);
        $validator->confirmed('password', $password, $passwordConfirmation, $creating || $password !== '');
        $validator->in('role', $role, ['admin', 'user'], 'Role');
        $validator->in('status', $status, ['active', 'inactive'], 'Status');
        $validator->image('avatar', $request->files['avatar'] ?? null, false);
        $validator->throwIfFailed();

        return compact('name', 'email', 'password', 'role', 'status', 'modules');
    }

    private function find(int $id): array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            Response::error('User not found.', 404);
        }

        $row['id'] = (int) $row['id'];
        $row['modules'] = $this->auth->modulesForUser($row['id'], $row['role']);
        return $row;
    }

    private function adminCount(): int
    {
        return (int) Database::pdo()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
    }
}
