<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Database;
use App\HtmlSanitizer;
use App\Request;
use App\Response;
use App\Uploader;
use App\Validator;

final class PostController
{
    public function __construct(private readonly Auth $auth = new Auth())
    {
    }

    public function index(Request $request): never
    {
        $this->authorize($request);
        $search = trim((string) $request->input('q', ''));
        $status = trim((string) $request->input('status', ''));
        $dateFrom = trim((string) $request->input('date_from', ''));
        $dateTo = trim((string) $request->input('date_to', ''));
        $this->validateDateFilters($dateFrom, $dateTo);

        $sql = 'SELECT p.id, p.title, p.slug, p.excerpt, p.featured_image, p.status, p.published_at, p.created_at, p.updated_at,
                       p.author_id, u.name AS author_name
                FROM posts p
                INNER JOIN users u ON u.id = p.author_id
                WHERE 1=1';
        $params = [];

        if ($search !== '') {
            $sql .= ' AND (p.title LIKE :q_title OR p.excerpt LIKE :q_excerpt)';
            $params['q_title'] = '%' . $search . '%';
            $params['q_excerpt'] = '%' . $search . '%';
        }

        if (in_array($status, ['draft', 'published'], true)) {
            $sql .= ' AND p.status = :status';
            $params['status'] = $status;
        }

        if ($dateFrom !== '') {
            $sql .= ' AND p.created_at >= :date_from';
            $params['date_from'] = $dateFrom . ' 00:00:00';
        }

        if ($dateTo !== '') {
            $sql .= ' AND p.created_at <= :date_to';
            $params['date_to'] = $dateTo . ' 23:59:59';
        }

        $sql .= ' ORDER BY p.created_at DESC';
        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);

        Response::success($stmt->fetchAll());
    }

    public function show(Request $request): never
    {
        $this->authorize($request);
        Response::success($this->find((int) $request->params['id']));
    }

    public function store(Request $request): never
    {
        $user = $this->authorizeCreate($request);
        $payload = $this->validated($request, null, true);

        $featured = null;
        try {
            $featured = Uploader::store($request->files['featured_image'], 'posts')['path'];
        } catch (\RuntimeException $e) {
            Response::error($e->getMessage(), 422, ['featured_image' => $e->getMessage()]);
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO posts (title, slug, excerpt, content, featured_image, status, author_id, published_at)
             VALUES (:title, :slug, :excerpt, :content, :featured_image, :status, :author_id, :published_at)'
        );
        $stmt->execute([
            'title' => $payload['title'],
            'slug' => $this->uniqueSlug($payload['title']),
            'excerpt' => $payload['excerpt'],
            'content' => $payload['content'],
            'featured_image' => $featured,
            'status' => $payload['status'],
            'author_id' => $user['id'],
            'published_at' => $payload['status'] === 'published' ? date('Y-m-d H:i:s') : null,
        ]);

        Response::success($this->find((int) Database::pdo()->lastInsertId()), 'Post created.', 201);
    }

    public function update(Request $request): never
    {
        $this->authorizeWrite($request);
        $post = $this->find((int) $request->params['id']);
        $payload = $this->validated($request, $post);

        $featured = $post['featured_image'];
        if (!empty($request->files['featured_image']) && ($request->files['featured_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $upload = Uploader::store($request->files['featured_image'], 'posts');
            } catch (\RuntimeException $e) {
                Response::error($e->getMessage(), 422, ['featured_image' => $e->getMessage()]);
            }
            Uploader::delete($post['featured_image']);
            $featured = $upload['path'];
        }

        $publishedAt = $post['published_at'];
        if ($payload['status'] === 'published' && !$publishedAt) {
            $publishedAt = date('Y-m-d H:i:s');
        }
        if ($payload['status'] === 'draft') {
            $publishedAt = null;
        }

        $slug = $payload['title'] !== $post['title']
            ? $this->uniqueSlug($payload['title'], (int) $post['id'])
            : $post['slug'];

        $stmt = Database::pdo()->prepare(
            'UPDATE posts
             SET title = :title, slug = :slug, excerpt = :excerpt, content = :content,
                 featured_image = :featured_image, status = :status, published_at = :published_at
             WHERE id = :id'
        );
        $stmt->execute([
            'title' => $payload['title'],
            'slug' => $slug,
            'excerpt' => $payload['excerpt'],
            'content' => $payload['content'],
            'featured_image' => $featured,
            'status' => $payload['status'],
            'published_at' => $publishedAt,
            'id' => $post['id'],
        ]);

        Response::success($this->find((int) $post['id']), 'Post updated.');
    }

    public function destroy(Request $request): never
    {
        $this->authorizeWrite($request);
        $post = $this->find((int) $request->params['id']);
        $stmt = Database::pdo()->prepare('DELETE FROM posts WHERE id = :id');
        $stmt->execute(['id' => $post['id']]);
        Uploader::delete($post['featured_image']);

        Response::success(null, 'Post deleted.');
    }

    private function authorize(Request $request): array
    {
        if (str_starts_with($request->path, '/api/v1/')) {
            return $this->auth->requireRestModule($request, 'posts');
        }

        return $this->auth->requireModule($request, 'posts');
    }

    private function authorizeCreate(Request $request): array
    {
        if (str_starts_with($request->path, '/api/v1/')) {
            return $this->auth->requireRestCreate($request, 'posts');
        }

        return $this->auth->requireModule($request, 'posts');
    }

    private function authorizeWrite(Request $request): array
    {
        if (str_starts_with($request->path, '/api/v1/')) {
            return $this->auth->requireRestWrite($request, 'posts');
        }

        return $this->auth->requireAdminModule($request, 'posts');
    }

    private function validateDateFilters(string $dateFrom, string $dateTo): void
    {
        $validator = new Validator();

        if ($dateFrom !== '' && !$this->isValidDate($dateFrom)) {
            $validator->add('date_from', 'From date must be a valid date in YYYY-MM-DD format.');
        }

        if ($dateTo !== '' && !$this->isValidDate($dateTo)) {
            $validator->add('date_to', 'To date must be a valid date in YYYY-MM-DD format.');
        }

        if ($dateFrom !== '' && $dateTo !== '' && $this->isValidDate($dateFrom) && $this->isValidDate($dateTo) && $dateFrom > $dateTo) {
            $validator->add('date_to', 'To date must be the same as or later than the from date.');
        }

        $validator->throwIfFailed('Please correct the date filter.');
    }

    private function isValidDate(string $value): bool
    {
        $date = \DateTime::createFromFormat('!Y-m-d', $value);
        return $date instanceof \DateTime && $date->format('Y-m-d') === $value;
    }

    private function validated(Request $request, ?array $existing = null, bool $creating = false): array
    {
        $title = trim((string) $request->input('title', $existing['title'] ?? ''));
        $excerpt = trim((string) $request->input('excerpt', $existing['excerpt'] ?? ''));
        $content = HtmlSanitizer::clean((string) $request->input('content', $existing['content'] ?? ''));
        $status = (string) $request->input('status', $existing['status'] ?? 'draft');
        $plainContent = trim(html_entity_decode(strip_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        $validator = new Validator();
        $validator->required('title', $title, 'Title');
        $validator->minLength('title', $title, 3, 'Title');
        $validator->maxLength('title', $title, 220, 'Title');
        $validator->maxLength('excerpt', $excerpt, 400, 'Excerpt');
        $validator->required('content', $plainContent, 'Content');
        $validator->in('status', $status, ['draft', 'published'], 'Status');
        $validator->image('featured_image', $request->files['featured_image'] ?? null, $creating && empty($existing['featured_image']));
        $validator->throwIfFailed();

        return [
            'title' => $title,
            'excerpt' => $excerpt !== '' ? $excerpt : null,
            'content' => $content,
            'status' => $status,
        ];
    }

    private function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title) ?? '', '-')) ?: 'post';
        $slug = $base;
        $i = 2;

        while (true) {
            $sql = 'SELECT id FROM posts WHERE slug = :slug';
            $params = ['slug' => $slug];
            if ($ignoreId) {
                $sql .= ' AND id <> :id';
                $params['id'] = $ignoreId;
            }
            $stmt = Database::pdo()->prepare($sql . ' LIMIT 1');
            $stmt->execute($params);
            if (!$stmt->fetch()) {
                return $slug;
            }
            $slug = $base . '-' . $i;
            $i++;
        }
    }

    private function find(int $id): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT p.*, u.name AS author_name, u.email AS author_email
             FROM posts p
             INNER JOIN users u ON u.id = p.author_id
             WHERE p.id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        if (!$row) {
            Response::error('Post not found.', 404);
        }

        $row['id'] = (int) $row['id'];
        $row['author_id'] = (int) $row['author_id'];
        return $row;
    }
}
