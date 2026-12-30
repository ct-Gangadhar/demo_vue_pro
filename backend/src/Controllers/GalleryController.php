<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Database;
use App\Request;
use App\Response;
use App\Uploader;
use App\Validator;

final class GalleryController
{
    public function __construct(private readonly Auth $auth = new Auth())
    {
    }

    public function index(Request $request): never
    {
        $this->authorize($request);
        $search = trim((string) $request->input('q', ''));
        $categoryId = (int) $request->input('category_id', 0);
        $categorySlug = trim((string) $request->input('category', ''));

        $sql = 'SELECT g.*, u.name AS uploaded_by_name, c.name AS category_name, c.slug AS category_slug
                FROM gallery_images g
                INNER JOIN users u ON u.id = g.uploaded_by
                INNER JOIN gallery_categories c ON c.id = g.category_id
                WHERE 1=1';
        $params = [];

        if ($search !== '') {
            $sql .= ' AND (g.title LIKE :q_title OR g.description LIKE :q_description)';
            $params['q_title'] = '%' . $search . '%';
            $params['q_description'] = '%' . $search . '%';
        }

        if ($categoryId > 0) {
            $sql .= ' AND g.category_id = :category_id';
            $params['category_id'] = $categoryId;
        } elseif ($categorySlug !== '') {
            $sql .= ' AND c.slug = :category_slug';
            $params['category_slug'] = $categorySlug;
        }

        $sql .= ' ORDER BY g.created_at DESC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row = $this->present($row);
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
        $user = $this->authorizeCreate($request);
        $title = trim((string) $request->input('title', ''));
        $description = trim((string) $request->input('description', ''));
        $categoryId = (int) $request->input('category_id', 0);
        $this->validateGallery($title, $description, $categoryId, $request->files['image'] ?? null, true);

        try {
            $upload = Uploader::store($request->files['image'], 'gallery');
        } catch (\RuntimeException $e) {
            Response::error($e->getMessage(), 422, ['image' => $e->getMessage()]);
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO gallery_images (category_id, title, description, file_path, mime_type, file_size, uploaded_by)
             VALUES (:category_id, :title, :description, :file_path, :mime_type, :file_size, :uploaded_by)'
        );
        $stmt->execute([
            'category_id' => $categoryId,
            'title' => $title,
            'description' => $description !== '' ? $description : null,
            'file_path' => $upload['path'],
            'mime_type' => $upload['mime_type'],
            'file_size' => $upload['file_size'],
            'uploaded_by' => $user['id'],
        ]);

        Response::success($this->find((int) Database::pdo()->lastInsertId()), 'Image uploaded.', 201);
    }

    public function update(Request $request): never
    {
        $this->authorizeWrite($request);
        $image = $this->find((int) $request->params['id']);
        $title = trim((string) $request->input('title', $image['title']));
        $description = trim((string) $request->input('description', (string) $image['description']));
        $categoryId = (int) $request->input('category_id', $image['category_id']);
        $this->validateGallery($title, $description, $categoryId, $request->files['image'] ?? null, false);

        $filePath = $image['file_path'];
        $mime = $image['mime_type'];
        $size = (int) $image['file_size'];

        if (!empty($request->files['image']) && ($request->files['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $upload = Uploader::store($request->files['image'], 'gallery');
            } catch (\RuntimeException $e) {
                Response::error($e->getMessage(), 422, ['image' => $e->getMessage()]);
            }
            Uploader::delete($image['file_path']);
            $filePath = $upload['path'];
            $mime = $upload['mime_type'];
            $size = $upload['file_size'];
        }

        $stmt = Database::pdo()->prepare(
            'UPDATE gallery_images
             SET category_id = :category_id, title = :title, description = :description,
                 file_path = :file_path, mime_type = :mime_type, file_size = :file_size
             WHERE id = :id'
        );
        $stmt->execute([
            'category_id' => $categoryId,
            'title' => $title,
            'description' => $description !== '' ? $description : null,
            'file_path' => $filePath,
            'mime_type' => $mime,
            'file_size' => $size,
            'id' => $image['id'],
        ]);

        Response::success($this->find((int) $image['id']), 'Image updated.');
    }

    public function destroy(Request $request): never
    {
        $this->authorizeWrite($request);
        $image = $this->find((int) $request->params['id']);
        $stmt = Database::pdo()->prepare('DELETE FROM gallery_images WHERE id = :id');
        $stmt->execute(['id' => $image['id']]);
        Uploader::delete($image['file_path']);

        Response::success(null, 'Image deleted.');
    }

    private function authorize(Request $request): array
    {
        if (str_starts_with($request->path, '/api/v1/')) {
            return $this->auth->requireRestModule($request, 'gallery');
        }

        return $this->auth->requireModule($request, 'gallery');
    }

    private function authorizeCreate(Request $request): array
    {
        if (str_starts_with($request->path, '/api/v1/')) {
            return $this->auth->requireRestCreate($request, 'gallery');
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

    private function validateGallery(string $title, string $description, int $categoryId, ?array $file, bool $imageRequired): void
    {
        $validator = new Validator();
        $validator->required('title', $title, 'Title');
        $validator->minLength('title', $title, 3, 'Title');
        $validator->maxLength('title', $title, 180, 'Title');
        $validator->maxLength('description', $description, 1000, 'Description');
        $validator->image('image', $file, $imageRequired);

        if ($categoryId <= 0) {
            $validator->add('category_id', 'Category is required.');
        } else {
            $stmt = Database::pdo()->prepare('SELECT id, status FROM gallery_categories WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $categoryId]);
            $category = $stmt->fetch();
            if (!$category) {
                $validator->add('category_id', 'Choose a valid category.');
            } elseif ($category['status'] !== 'active') {
                $validator->add('category_id', 'Choose an active category.');
            }
        }

        $validator->throwIfFailed();
    }

    private function find(int $id): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT g.*, u.name AS uploaded_by_name, c.name AS category_name, c.slug AS category_slug
             FROM gallery_images g
             INNER JOIN users u ON u.id = g.uploaded_by
             INNER JOIN gallery_categories c ON c.id = g.category_id
             WHERE g.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            Response::error('Image not found.', 404);
        }

        return $this->present($row);
    }

    private function present(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['category_id'] = (int) $row['category_id'];
        $row['file_size'] = (int) $row['file_size'];
        $row['uploaded_by'] = (int) $row['uploaded_by'];
        return $row;
    }
}
