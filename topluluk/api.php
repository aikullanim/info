<?php
declare(strict_types=1);
require __DIR__ . '/../_inc/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function out(int $code, array $d): never { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'aik') out(400, ['ok' => false]);
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$host = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
if ($origin !== '' && strtolower((string)parse_url($origin, PHP_URL_HOST)) !== $host) out(403, ['ok' => false]);
if (is_bot()) out(403, ['ok' => false]);

$kind = (string)($_POST['t'] ?? '');
$id = (int)($_POST['id'] ?? 0);
if (!in_array($kind, ['q', 'a'], true) || $id < 1) out(400, ['ok' => false]);
if (!rl_allow('like:' . ip_hash(), 60, 600)) out(429, ['ok' => false, 'msg' => 'Çok hızlı. Biraz bekle.']);

$p = db();
if ($kind === 'q') {
    $s = $p->prepare("SELECT id FROM questions WHERE id=? AND status='published'");
} else {
    $s = $p->prepare("SELECT a.id FROM answers a JOIN questions q ON q.id=a.question_id WHERE a.id=? AND a.status='published' AND q.status='published'");
}
$s->execute([$id]);
if (!$s->fetch()) out(404, ['ok' => false]);

$vh = vhash();
$ex = $p->prepare('SELECT id FROM likes WHERE target=? AND target_id=? AND vhash=?');
$ex->execute([$kind, $id, $vh]);
$row = $ex->fetch();
if ($row) {
    $p->prepare('DELETE FROM likes WHERE id=?')->execute([$row['id']]);
    $liked = false;
} else {
    try { $p->prepare('INSERT INTO likes (target, target_id, vhash, created_at) VALUES (?,?,?,?)')->execute([$kind, $id, $vh, now()]); } catch (Throwable $e) {}
    $liked = true;
    track('like', $kind . ':' . $id);
}
refresh_counts($kind, $id);
$t = $kind === 'q' ? 'questions' : 'answers';
$c = $p->prepare("SELECT likes FROM $t WHERE id=?");
$c->execute([$id]);
out(200, ['ok' => true, 'liked' => $liked, 'likes' => (int)$c->fetchColumn()]);
