<?php

declare(strict_types=1);

use App\Env;

require dirname(__DIR__) . '/vendor/autoload.php';

Env::load(dirname(__DIR__) . '/.env');

$host = Env::get('DB_HOST', '127.0.0.1');
$port = Env::get('DB_PORT', '3306');
$user = Env::get('DB_USER', 'root');
$pass = Env::get('DB_PASS', '');

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $host, $port),
    $user,
    $pass,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_MULTI_STATEMENTS => true,
    ]
);

$sqlFile = dirname(__DIR__, 2) . '/db/demo_blogs.sql';
$schema = file_get_contents($sqlFile);
if ($schema === false) {
    fwrite(STDERR, "Unable to read db/demo_blogs.sql\n");
    exit(1);
}

$pdo->exec($schema);

$uploadRoot = dirname(__DIR__) . '/public/uploads';
foreach (['gallery', 'posts', 'avatars'] as $folder) {
    $dir = $uploadRoot . '/' . $folder;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
}

$gallerySeeds = [
    ['Sunrise Ridge', '#f59e0b', '#b45309', 'sunrise-ridge.svg'],
    ['Harbor Lights', '#0ea5e9', '#1d4ed8', 'harbor-lights.svg'],
    ['Forest Path', '#22c55e', '#166534', 'forest-path.svg'],
    ['City Lines', '#6366f1', '#312e81', 'city-lines.svg'],
];

foreach ($gallerySeeds as [$title, $from, $to, $filename]) {
    file_put_contents($uploadRoot . '/gallery/' . $filename, placeholderSvg($title, $from, $to));
}

$postImages = [
    'welcome-demo-blogs.svg' => ['Welcome to Demo Blogs', '#0f766e', '#134e4a'],
    'editorial-workflow.svg' => ['Editorial Workflow', '#7c3aed', '#4c1d95'],
    'gallery-notes.svg' => ['Gallery Notes', '#db2777', '#9d174d'],
];

foreach ($postImages as $filename => [$label, $from, $to]) {
    file_put_contents($uploadRoot . '/posts/' . $filename, placeholderSvg($label, $from, $to));
}

echo "Database demo_blogs is ready from db/demo_blogs.sql\n";
echo "Admin: admin@demo-blogs.local / Admin@12345\n";
echo "User:  jane@demo-blogs.local / User@12345\n";

function placeholderSvg(string $label, string $from, string $to): string
{
    $safe = htmlspecialchars($label, ENT_QUOTES | ENT_XML1, 'UTF-8');

    return <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="1200" height="720" viewBox="0 0 1200 720" role="img" aria-label="{$safe}">
  <defs>
    <linearGradient id="g" x1="0" y1="0" x2="1" y2="1">
      <stop offset="0%" stop-color="{$from}"/>
      <stop offset="100%" stop-color="{$to}"/>
    </linearGradient>
  </defs>
  <rect width="1200" height="720" fill="url(#g)"/>
  <circle cx="980" cy="140" r="90" fill="rgba(255,255,255,0.16)"/>
  <circle cx="180" cy="560" r="140" fill="rgba(255,255,255,0.10)"/>
  <text x="600" y="370" fill="#ffffff" font-family="Georgia, serif" font-size="56" text-anchor="middle">{$safe}</text>
</svg>
SVG;
}
