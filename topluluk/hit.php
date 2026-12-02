<?php
declare(strict_types=1);
require __DIR__ . '/../_inc/bootstrap.php';
/* Statik sayfalar için görüntüleme kaydı. Tüm ziyaretçiler sayılır: çerez onayı varsa anonim çerez kimliği, yoksa IP+tarayıcı özetinden (HMAC) cihaz anahtarı kullanılır. */
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'aik') { http_response_code(400); exit; }
$host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && strtolower((string)parse_url($origin, PHP_URL_HOST)) !== $host) { http_response_code(403); exit; }
if (is_excluded() || is_bot()) { http_response_code(204); exit; }
if (!rl_allow('hit:' . ip_hash(), 120, 600)) { http_response_code(204); exit; }
$path = (string)($_POST['p'] ?? '');
if (!preg_match('~^/[A-Za-z0-9_./-]{0,118}$~', $path)) { http_response_code(204); exit; }
$ref = strtolower((string)parse_url((string)($_POST['r'] ?? ''), PHP_URL_HOST));
$ref = preg_replace('/^www\./', '', $ref);
if ($ref === preg_replace('/^www\./', '', $host)) $ref = '';
track('view', $path, substr((string)$ref, 0, 80));
http_response_code(204);
