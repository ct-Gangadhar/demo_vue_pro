<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\GalleryCategoryController;
use App\Controllers\GalleryController;
use App\Controllers\PostController;
use App\Controllers\RestApiController;
use App\Controllers\SettingController;
use App\Controllers\UserController;
use App\Env;
use App\Request;
use App\Response;
use App\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

Env::load(dirname(__DIR__) . '/.env');

$origin = Env::get('FRONTEND_URL', 'http://127.0.0.1:5173');
header('Access-Control-Allow-Origin: ' . $origin);
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Headers: Authorization, Content-Type, X-Requested-With, X-Api-Key');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Vary: Origin');

if (Env::bool('APP_DEBUG', false)) {
    ini_set('display_errors', '0');
}

set_exception_handler(static function (Throwable $e): void {
    $debug = Env::bool('APP_DEBUG', false);
    Response::error($debug ? $e->getMessage() : 'Unexpected server error.', 500);
});

$request = new Request();
$router = new Router();

$auth = new AuthController();
$dashboard = new DashboardController();
$gallery = new GalleryController();
$categories = new GalleryCategoryController();
$posts = new PostController();
$users = new UserController();
$settings = new SettingController();
$rest = new RestApiController();

$router->add('GET', '/api/auth/captcha', [$auth, 'captcha']);
$router->add('POST', '/api/auth/login', [$auth, 'login']);
$router->add('POST', '/api/auth/refresh', [$auth, 'refresh']);
$router->add('POST', '/api/auth/logout', [$auth, 'logout']);
$router->add('GET', '/api/auth/me', [$auth, 'me']);

$router->add('GET', '/api/dashboard', [$dashboard, 'index']);

$router->add('GET', '/api/gallery/categories', [$categories, 'index']);
$router->add('POST', '/api/gallery/categories', [$categories, 'store']);
$router->add('GET', '/api/gallery/categories/{id}', [$categories, 'show']);
$router->add('POST', '/api/gallery/categories/{id}', [$categories, 'update']);
$router->add('PUT', '/api/gallery/categories/{id}', [$categories, 'update']);
$router->add('DELETE', '/api/gallery/categories/{id}', [$categories, 'destroy']);

$router->add('GET', '/api/gallery', [$gallery, 'index']);
$router->add('POST', '/api/gallery', [$gallery, 'store']);
$router->add('GET', '/api/gallery/{id}', [$gallery, 'show']);
$router->add('POST', '/api/gallery/{id}', [$gallery, 'update']);
$router->add('PUT', '/api/gallery/{id}', [$gallery, 'update']);
$router->add('DELETE', '/api/gallery/{id}', [$gallery, 'destroy']);

$router->add('GET', '/api/posts', [$posts, 'index']);
$router->add('POST', '/api/posts', [$posts, 'store']);
$router->add('GET', '/api/posts/{id}', [$posts, 'show']);
$router->add('POST', '/api/posts/{id}', [$posts, 'update']);
$router->add('PUT', '/api/posts/{id}', [$posts, 'update']);
$router->add('DELETE', '/api/posts/{id}', [$posts, 'destroy']);

$router->add('GET', '/api/users', [$users, 'index']);
$router->add('POST', '/api/users', [$users, 'store']);
$router->add('GET', '/api/users/{id}', [$users, 'show']);
$router->add('POST', '/api/users/{id}', [$users, 'update']);
$router->add('PUT', '/api/users/{id}', [$users, 'update']);
$router->add('DELETE', '/api/users/{id}', [$users, 'destroy']);

$router->add('GET', '/api/settings', [$settings, 'index']);
$router->add('POST', '/api/settings', [$settings, 'store']);
$router->add('GET', '/api/settings/{id}', [$settings, 'show']);
$router->add('POST', '/api/settings/{id}', [$settings, 'update']);
$router->add('PUT', '/api/settings/{id}', [$settings, 'update']);
$router->add('DELETE', '/api/settings/{id}', [$settings, 'destroy']);

$router->add('GET', '/api/rest-api/settings', [$rest, 'adminSettings']);
$router->add('PUT', '/api/rest-api/settings', [$rest, 'updateSettings']);
$router->add('POST', '/api/rest-api/settings', [$rest, 'updateSettings']);
$router->add('GET', '/api/rest-api/tokens', [$rest, 'tokens']);
$router->add('POST', '/api/rest-api/tokens', [$rest, 'createToken']);
$router->add('DELETE', '/api/rest-api/tokens/{id}', [$rest, 'revokeToken']);

$router->add('GET', '/api/v1', [$rest, 'info']);
$router->add('GET', '/api/v1/gallery/categories', [$categories, 'index']);
$router->add('POST', '/api/v1/gallery/categories', [$categories, 'store']);
$router->add('GET', '/api/v1/gallery/categories/{id}', [$categories, 'show']);
$router->add('PUT', '/api/v1/gallery/categories/{id}', [$categories, 'update']);
$router->add('DELETE', '/api/v1/gallery/categories/{id}', [$categories, 'destroy']);
$router->add('GET', '/api/v1/gallery', [$gallery, 'index']);
$router->add('POST', '/api/v1/gallery', [$gallery, 'store']);
$router->add('GET', '/api/v1/gallery/{id}', [$gallery, 'show']);
$router->add('PUT', '/api/v1/gallery/{id}', [$gallery, 'update']);
$router->add('POST', '/api/v1/gallery/{id}', [$gallery, 'update']);
$router->add('DELETE', '/api/v1/gallery/{id}', [$gallery, 'destroy']);
$router->add('GET', '/api/v1/posts', [$posts, 'index']);
$router->add('POST', '/api/v1/posts', [$posts, 'store']);
$router->add('GET', '/api/v1/posts/{id}', [$posts, 'show']);
$router->add('PUT', '/api/v1/posts/{id}', [$posts, 'update']);
$router->add('POST', '/api/v1/posts/{id}', [$posts, 'update']);
$router->add('DELETE', '/api/v1/posts/{id}', [$posts, 'destroy']);

$router->add('GET', '/api/health', static function (): never {
    Response::success(['status' => 'ok', 'app' => 'demo-blogs']);
});

$router->dispatch($request);
