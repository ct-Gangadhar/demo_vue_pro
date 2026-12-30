<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Database;
use App\Request;
use App\Response;
use App\Validator;

final class GalleryCategoryController
{
    public function __construct(private readonly Auth $auth = new Auth())
    {
    }

    public function index(Request $request): never
    {
        $this->authorize($request);
        $status = trim((string) $request->input('status', ''));
        $sql = 'SELECT c.*, COUNT(g.id) AS image_count
                FROM gallery_categories c
                LEFT JOIN gallery_images g ON g.category_id = c.id
                WHERE 1=1';
        $params = [];

        if (in_array($status, ['active', 'inactive'], true)) {
            $sql .= ' AND c.status = :status';
            $params['status'] = $status;
        } elseif (!$this->isAdminActor($request)) {
            $sql .= " AND c.status = 'active'";
        }

        $sql .= ' GROUP BY c.id ORDER BY c.name ASC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['image_count'] = (int) $row['image_count'];
        }

        Response::success($rows);
    }

    public function show(Request $request): never
    {
        $this->authorize($request);
        Response::success($this->find((int) $request->params['id']));
    }

    public function store(Request $request): never
    {
        $this->authorizeWrite($request);
        $payload = $this->validated($request);

        try {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO gallery_categories (name, slug, description, status)
                 VALUES (:name, :slug, :description, :status)'
            );
            $stmt->execute($payload);
        } catch (\PDOException $e) {
            Response::error('That category slug already exists.', 422, ['slug' => 'Slug already exists.']);
        }

        Response::success($this->find((int) Database::pdo()->lastInsertId()), 'Category created.', 201);
    }

    public function update(Request $request): never
    {
        $this->authorizeWrite($request);
        $category = $this->find((int) $request->params['id']);
        $payload = $this->validated($request, $category);

        try {
            $stmt = Database::pdo()->prepare(
                'UPDATE gallery_categories
                 SET name = :name, slug = :slug, description = :description, status = :status
                 WHERE id = :id'
            );
            $stmt->execute($payload + ['id' => $category['id']]);
        } catch (\PDOException $e) {
            Response::error('That category slug already exists.', 422, ['slug' => 'Slug already exists.']);
        }

        Response::success($this->find((int) $category['id']), 'Category updated.');
    }

    public function destroy(Request $request): never
    {
        $this->authorizeWrite($request);
        $category = $this->find((int) $request->params['id']);

        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM gallery_images WHERE category_id = :id');
        $stmt->execute(['id' => $category['id']]);
        if ((int) $stmt->fetchColumn() > 0) {
            Response::error('Move or delete images in this category before deleting it.', 422);
        }

        Database::pdo()->prepare('DELETE FROM gallery_categories WHERE id = :id')->execute(['id' => $category['id']]);
        Response::success(null, 'Category deleted.');
    }

    private function authorize(Request $request): array
    {
        if (str_starts_with($request->path, '/api/v1/')) {
            return $this->auth->requireRestModule($request, 'gallery');
        }

        return $this->auth->requireModule($request, 'gallery');
    }

    private function authorizeWrite(Request $request): array
    {
        if (str_starts_with($request->path, '/api/v1/')) {
            return $this->auth->requireRestWrite($request, 'gallery');
        }

        return $this->auth->requireAdminModule($request, 'gallery');
    }

    private function isAdminActor(Request $request): bool
    {
        return ($request->user['role'] ?? '') === 'admin';
    }

    private function validated(Request $request, ?array $existing = null): array
    {
        $name = trim((string) $request->input('name', $existing['name'] ?? ''));
        $slug = strtolower(trim((string) $request->input('slug', $existing['slug'] ?? '')));
        $description = trim((string) $request->input('description', (string) ($existing['description'] ?? '')));
        $status = (string) $request->input('status', $existing['status'] ?? 'active');

        if ($slug === '' && $name !== '') {
            $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name) ?? '', '-'));
        }

        $validator = new Validator();
        $validator->required('name', $name, 'Name');
        $validator->minLength('name', $name, 2, 'Name');
        $validator->maxLength('name', $name, 120, 'Name');
        $validator->required('slug', $slug, 'Slug');
        $validator->maxLength('slug', $slug, 140, 'Slug');
        $validator->regex('slug', $slug, '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'Slug may contain lowercase letters, numbers, and hyphens.');
        $validator->maxLength('description', $description, 400, 'Description');
        $validator->in('status', $status, ['active', 'inactive'], 'Status');
        $validator->throwIfFailed();

        return [
            'name' => $name,
            'slug' => $slug,
            'description' => $description !== '' ? $description : null,
            'status' => $status,
        ];
    }

    private function find(int $id): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT c.*, COUNT(g.id) AS image_count
             FROM gallery_categories c
             LEFT JOIN gallery_images g ON g.category_id = c.id
             WHERE c.id = :id
             GROUP BY c.id
             LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            Response::error('Category not found.', 404);
        }

        $row['id'] = (int) $row['id'];
        $row['image_count'] = (int) $row['image_count'];
        return $row;
    }
}
