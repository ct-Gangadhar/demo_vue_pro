<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth;
use App\Database;
use App\Request;
use App\Response;

final class DashboardController
{
    public function __construct(private readonly Auth $auth = new Auth())
    {
    }

    public function index(Request $request): never
    {
        $this->auth->requireModule($request, 'dashboard');
        $pdo = Database::pdo();

        $stats = [
            'posts' => (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn(),
            'published_posts' => (int) $pdo->query("SELECT COUNT(*) FROM posts WHERE status = 'published'")->fetchColumn(),
            'gallery_images' => (int) $pdo->query('SELECT COUNT(*) FROM gallery_images')->fetchColumn(),
            'gallery_categories' => (int) $pdo->query('SELECT COUNT(*) FROM gallery_categories')->fetchColumn(),
            'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'settings' => (int) $pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn(),
        ];

        $recentPosts = $pdo->query(
            'SELECT p.id, p.title, p.slug, p.status, p.featured_image, p.created_at, u.name AS author_name
             FROM posts p
             INNER JOIN users u ON u.id = p.author_id
             ORDER BY p.created_at DESC
             LIMIT 5'
        )->fetchAll();

        $recentImages = $pdo->query(
            'SELECT g.id, g.title, g.file_path, g.created_at, u.name AS uploaded_by_name, c.name AS category_name
             FROM gallery_images g
             INNER JOIN users u ON u.id = g.uploaded_by
             INNER JOIN gallery_categories c ON c.id = g.category_id
             ORDER BY g.created_at DESC
             LIMIT 6'
        )->fetchAll();

        Response::success([
            'stats' => $stats,
            'recent_posts' => $recentPosts,
            'recent_images' => $recentImages,
        ]);
    }
}
