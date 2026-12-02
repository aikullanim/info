<?php
declare(strict_types=1);
require __DIR__ . '/_inc/bootstrap.php';
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=900');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
echo '<url><loc>' . base_url() . '/topluluk/</loc><changefreq>daily</changefreq><priority>0.7</priority></url>' . "\n";
if (setting('urunler_acik', '0') === '1') echo '<url><loc>' . base_url() . '/dijital-urunler/</loc><priority>0.5</priority></url>' . "\n";
$rows = db()->query("SELECT id, title, updated_at, created_at FROM questions WHERE status='published' AND answers_count>0 ORDER BY id DESC LIMIT 5000")->fetchAll();
foreach ($rows as $q) {
    echo '<url><loc>' . e(q_url($q, true)) . '</loc><lastmod>' . date('Y-m-d', strtotime($q['updated_at'] ?: $q['created_at'])) . '</lastmod><priority>0.6</priority></url>' . "\n";
}
echo '</urlset>' . "\n";
