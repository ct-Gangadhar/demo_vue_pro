<?php

declare(strict_types=1);

use App\Env;

require dirname(__DIR__) . '/vendor/autoload.php';

Env::load(dirname(__DIR__) . '/.env');

$pdo = new PDO(
    sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        Env::get('DB_HOST', '127.0.0.1'),
        Env::get('DB_PORT', '3306'),
        Env::get('DB_NAME', 'demo_blogs')
    ),
    Env::get('DB_USER', 'root'),
    Env::get('DB_PASS', ''),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS user_modules (
        user_id INT UNSIGNED NOT NULL,
        module_key VARCHAR(40) NOT NULL,
        PRIMARY KEY (user_id, module_key),
        CONSTRAINT fk_user_modules_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS gallery_categories (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        slug VARCHAR(140) NOT NULL UNIQUE,
        description VARCHAR(400) NULL,
        status ENUM("active", "inactive") NOT NULL DEFAULT "active",
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_gallery_categories_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS api_tokens (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        token_prefix VARCHAR(16) NOT NULL,
        token_hash CHAR(64) NOT NULL UNIQUE,
        modules VARCHAR(120) NOT NULL,
        can_write TINYINT(1) NOT NULL DEFAULT 0,
        status ENUM("active", "revoked") NOT NULL DEFAULT "active",
        created_by INT UNSIGNED NOT NULL,
        last_used_at DATETIME NULL,
        expires_at DATETIME NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        CONSTRAINT fk_api_tokens_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
        INDEX idx_api_tokens_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$column = $pdo->query("SHOW COLUMNS FROM gallery_images LIKE 'category_id'")->fetch();
if (!$column) {
    $pdo->exec('ALTER TABLE gallery_images ADD COLUMN category_id INT UNSIGNED NULL AFTER id');
}

$pdo->exec(
    "INSERT INTO gallery_categories (id, name, slug, description, status)
     VALUES
        (1, 'Nature', 'nature', 'Landscapes, trails, and outdoor scenes.', 'active'),
        (2, 'Urban', 'urban', 'City lights, streets, and architecture.', 'active')
     ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), status = VALUES(status)"
);

$pdo->exec("UPDATE gallery_images SET category_id = 1 WHERE title IN ('Sunrise Ridge', 'Forest Path') AND (category_id IS NULL OR category_id = 0)");
$pdo->exec("UPDATE gallery_images SET category_id = 2 WHERE title IN ('Harbor Lights', 'City Lines') AND (category_id IS NULL OR category_id = 0)");
$pdo->exec('UPDATE gallery_images SET category_id = 1 WHERE category_id IS NULL');
$pdo->exec('ALTER TABLE gallery_images MODIFY category_id INT UNSIGNED NOT NULL');

$fk = $pdo->query(
    "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'gallery_images' AND CONSTRAINT_NAME = 'fk_gallery_category'"
)->fetch();
if (!$fk) {
    $pdo->exec('ALTER TABLE gallery_images ADD CONSTRAINT fk_gallery_category FOREIGN KEY (category_id) REFERENCES gallery_categories(id) ON DELETE RESTRICT');
}

$index = $pdo->query("SHOW INDEX FROM gallery_images WHERE Key_name = 'idx_gallery_category'")->fetch();
if (!$index) {
    $pdo->exec('ALTER TABLE gallery_images ADD INDEX idx_gallery_category (category_id)');
}

$users = $pdo->query('SELECT id, role FROM users')->fetchAll(PDO::FETCH_ASSOC);
$insertModule = $pdo->prepare('INSERT IGNORE INTO user_modules (user_id, module_key) VALUES (:user_id, :module_key)');
foreach ($users as $user) {
    $modules = $user['role'] === 'admin'
        ? ['dashboard', 'gallery', 'posts', 'users', 'settings', 'api']
        : ['dashboard', 'gallery', 'posts'];
    foreach ($modules as $module) {
        $insertModule->execute(['user_id' => $user['id'], 'module_key' => $module]);
    }
}

$settings = [
    ['rest_api_enabled', '1', 'api', 'Enable the REST API service'],
    ['rest_api_gallery_enabled', '1', 'api', 'Enable gallery REST API module'],
    ['rest_api_posts_enabled', '1', 'api', 'Enable posts REST API module'],
];
$insertSetting = $pdo->prepare(
    'INSERT INTO settings (setting_key, setting_value, setting_group, description, updated_by)
     VALUES (:setting_key, :setting_value, :setting_group, :description, 1)
     ON DUPLICATE KEY UPDATE setting_group = VALUES(setting_group), description = VALUES(description)'
);
foreach ($settings as [$key, $value, $group, $description]) {
    $insertSetting->execute([
        'setting_key' => $key,
        'setting_value' => $value,
        'setting_group' => $group,
        'description' => $description,
    ]);
}

echo "Gallery categories, module access, and REST API tables are ready.\n";
