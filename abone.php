<?php
declare(strict_types=1);
require __DIR__ . '/_inc/bootstrap.php';
/* E-posta bildirimi kaydı: yeni video, anket veya bilgilendirme için. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out(int $code, array $d): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'aik') out(400, ['ok' => false, 'msg' => 'Geçersiz istek.']);
$host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && strtolower((string)parse_url($origin, PHP_URL_HOST)) !== $host) out(403, ['ok' => false, 'msg' => 'Geçersiz istek.']);
if (is_bot()) out(403, ['ok' => false, 'msg' => 'Geçersiz istek.']);
if (trim((string)($_POST['website'] ?? '')) !== '') out(200, ['ok' => true, 'msg' => 'Kaydedildi.']); // honeypot
if (empty($_POST['consent'])) out(422, ['ok' => false, 'msg' => 'Devam etmek için onay kutusunu işaretle.']);
$email = strtolower(trim((string)($_POST['email'] ?? '')));
if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(422, ['ok' => false, 'msg' => 'Geçerli bir e-posta adresi yaz.']);
if (!rl_allow('sub:' . ip_hash(), 5, 3600)) out(429, ['ok' => false, 'msg' => 'Çok fazla deneme. Biraz sonra tekrar dene.']);
try {
    db()->prepare('INSERT INTO subscribers (email, source, consent_at, ip_hash) VALUES (?,?,?,?)')->execute([$email, 'anasayfa', now(), ip_hash()]);
} catch (Throwable $e) { /* zaten kayıtlıysa da aynı cevabı ver (e-posta sızdırma) */ }
out(200, ['ok' => true, 'msg' => 'Tamam! Yeni video, anket ya da önemli bir bilgi olduğunda e-postayla haber vereceğiz.']);
