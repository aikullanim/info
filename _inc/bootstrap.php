<?php
declare(strict_types=1);
mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Istanbul');
define('ROOT', dirname(__DIR__));

$CFG = is_file(ROOT . '/_private/config.php') ? require ROOT . '/_private/config.php' : null;
if (!is_array($CFG)) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Topluluk şu an bakımda.';
    exit;
}

const CATS = ['genel' => 'Genel', 'claude' => 'AI asistanları & Skill', 'animasyon' => 'Animasyon', 'ses' => 'Ses & Medya', 'diger' => 'Diğer'];

function cfg(string $k, $d = null) { global $CFG; return $CFG[$k] ?? $d; }
function base_url(): string { return rtrim((string)cfg('site', 'https://aikullanim.com'), '/'); }
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function text_html(string $s): string { return nl2br(e($s), false); }

/* ---------- database ---------- */
function is_sqlite(): bool { return str_starts_with((string)cfg('dsn'), 'sqlite'); }

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $pdo = new PDO((string)cfg('dsn'), cfg('user'), cfg('pass'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    if (is_sqlite()) $pdo->exec('PRAGMA foreign_keys=ON');
    else $pdo->exec("SET NAMES utf8mb4");
    migrate($pdo);
    return $pdo;
}

function migrate(PDO $p): void {
    try {
        if ($p->query("SELECT v FROM settings WHERE k='schema'")->fetchColumn() === '2') return;
    } catch (Throwable $e) { /* first run */ }
    $ai = is_sqlite() ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $tail = is_sqlite() ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    $p->exec("CREATE TABLE IF NOT EXISTS settings (k VARCHAR(64) NOT NULL PRIMARY KEY, v TEXT)$tail");
    $p->exec("CREATE TABLE IF NOT EXISTS questions (
        id $ai, title VARCHAR(200) NOT NULL, body TEXT, category VARCHAR(20) NOT NULL DEFAULT 'genel',
        author_name VARCHAR(80), show_name TINYINT NOT NULL DEFAULT 0, status VARCHAR(12) NOT NULL DEFAULT 'pending',
        pinned TINYINT NOT NULL DEFAULT 0, likes INT NOT NULL DEFAULT 0, answers_count INT NOT NULL DEFAULT 0,
        views INT NOT NULL DEFAULT 0, vhash VARCHAR(32), created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL)$tail");
    $p->exec("CREATE TABLE IF NOT EXISTS answers (
        id $ai, question_id INT NOT NULL, body TEXT NOT NULL, author_name VARCHAR(80), show_name TINYINT NOT NULL DEFAULT 0,
        is_admin TINYINT NOT NULL DEFAULT 0, status VARCHAR(12) NOT NULL DEFAULT 'pending', likes INT NOT NULL DEFAULT 0,
        vhash VARCHAR(32), created_at DATETIME NOT NULL)$tail");
    $p->exec("CREATE TABLE IF NOT EXISTS likes (
        id $ai, target VARCHAR(1) NOT NULL, target_id INT NOT NULL, vhash VARCHAR(32) NOT NULL, created_at DATETIME NOT NULL,
        UNIQUE (target, target_id, vhash))$tail");
    $p->exec("CREATE TABLE IF NOT EXISTS events (
        id $ai, ts DATETIME NOT NULL, day VARCHAR(10) NOT NULL, hour TINYINT NOT NULL, type VARCHAR(12) NOT NULL,
        path VARCHAR(120), vhash VARCHAR(32), device VARCHAR(10), ref VARCHAR(80))$tail");
    $p->exec("CREATE TABLE IF NOT EXISTS admin (id INT NOT NULL PRIMARY KEY, pass_hash VARCHAR(255) NOT NULL, updated_at DATETIME NOT NULL)$tail");
    $p->exec("CREATE TABLE IF NOT EXISTS subscribers (
        id $ai, email VARCHAR(190) NOT NULL, source VARCHAR(20), consent_at DATETIME NOT NULL, ip_hash VARCHAR(24),
        UNIQUE (email))$tail");
    $p->exec("CREATE TABLE IF NOT EXISTS rl (id $ai, k VARCHAR(80) NOT NULL, ts INT NOT NULL)$tail");
    foreach ([
        'CREATE INDEX idx_q_status ON questions (status, created_at)',
        'CREATE INDEX idx_a_q ON answers (question_id, status)',
        'CREATE INDEX idx_e_day ON events (day, type)',
        'CREATE INDEX idx_e_v ON events (vhash)',
        'CREATE INDEX idx_rl ON rl (k, ts)',
    ] as $sql) { try { $p->exec($sql); } catch (Throwable $e) {} }
    try { $p->exec("INSERT INTO settings (k, v) VALUES ('moderation', '1')"); } catch (Throwable $e) {}
    try { $p->exec("INSERT INTO settings (k, v) VALUES ('schema', '2')"); } catch (Throwable $e) { try { $p->exec("UPDATE settings SET v='2' WHERE k='schema'"); } catch (Throwable $e2) {} }
}

function setting(string $k, string $d = ''): string {
    $s = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $s->execute([$k]);
    $v = $s->fetchColumn();
    return $v === false ? $d : (string)$v;
}
function set_setting(string $k, string $v): void {
    $p = db();
    $p->prepare('DELETE FROM settings WHERE k = ?')->execute([$k]);
    $p->prepare('INSERT INTO settings (k, v) VALUES (?, ?)')->execute([$k, $v]);
}
function now(): string { return date('Y-m-d H:i:s'); }

/* ---------- visitor identity (pseudonymous, no cookies) ---------- */
function client_ip(): string {
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $h) {
        if (!empty($_SERVER[$h]) && filter_var($_SERVER[$h], FILTER_VALIDATE_IP)) return $_SERVER[$h];
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $c = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($c, FILTER_VALIDATE_IP)) return $c;
    }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
function ip_hash(): string { return substr(hash_hmac('sha256', client_ip(), (string)cfg('secret')), 0, 24); }
function vhash_ip(): string { return substr(hash_hmac('sha256', client_ip() . '|' . ($_SERVER['HTTP_USER_AGENT'] ?? ''), (string)cfg('secret')), 0, 32); }
/* Ziyaretçi çerezi yalnızca açık rıza (aik_c=1) varsa kullanılır. */
function visitor_cookie(): ?string {
    if (($_COOKIE['aik_c'] ?? '') === '1' && preg_match('/^[a-f0-9]{24}$/', (string)($_COOKIE['aik_v'] ?? ''))) return (string)$_COOKIE['aik_v'];
    return null;
}
function vhash(): string {
    $c = visitor_cookie();
    return $c !== null ? substr(hash_hmac('sha256', 'c|' . $c, (string)cfg('secret')), 0, 32) : vhash_ip();
}
function is_excluded(): bool { return ($_COOKIE['aik_ex'] ?? '') === '1'; }
function write_flags(): void {
    @file_put_contents(ROOT . '/data/flags.json', json_encode(['urunler' => setting('urunler_acik', '0') === '1']), LOCK_EX);
}

function is_bot(): bool {
    return (bool)preg_match('/bot|crawl|spider|slurp|preview|fetch|monitor|curl|wget|python|headless/i', $_SERVER['HTTP_USER_AGENT'] ?? '');
}
function device_type(): string {
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    if (preg_match('/ipad|tablet/i', $ua)) return 'tablet';
    if (preg_match('/mobi|android|iphone/i', $ua)) return 'mobil';
    return 'masaüstü';
}
function ref_host(): string {
    $r = $_SERVER['HTTP_REFERER'] ?? '';
    $h = strtolower((string)parse_url($r, PHP_URL_HOST));
    $h = preg_replace('/^www\./', '', $h);
    $own = preg_replace('/^www\./', '', strtolower($_SERVER['HTTP_HOST'] ?? ''));
    if ($h === '' || $h === $own) return '';
    return substr($h, 0, 80);
}
function track(string $type, string $path = '', ?string $ref = null): void {
    if (is_bot() || is_excluded()) return;
    try {
        db()->prepare('INSERT INTO events (ts, day, hour, type, path, vhash, device, ref) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([now(), date('Y-m-d'), (int)date('G'), $type, substr($path, 0, 120), vhash(), device_type(), $type === 'view' ? ($ref ?? ref_host()) : '']);
    } catch (Throwable $e) {}
}

/* ---------- rate limit ---------- */
function rl_allow(string $key, int $max, int $window): bool {
    $p = db(); $t = time();
    if (random_int(1, 25) === 1) $p->prepare('DELETE FROM rl WHERE ts < ?')->execute([$t - 86400]);
    $s = $p->prepare('SELECT COUNT(*) FROM rl WHERE k = ? AND ts > ?');
    $s->execute([$key, $t - $window]);
    if ((int)$s->fetchColumn() >= $max) return false;
    $p->prepare('INSERT INTO rl (k, ts) VALUES (?, ?)')->execute([$key, $t]);
    return true;
}

/* ---------- form token (stateless CSRF + time trap) ---------- */
function form_token(): string {
    $t = (string)time();
    return $t . '.' . substr(hash_hmac('sha256', $t . '|' . vhash_ip(), (string)cfg('secret')), 0, 32);
}
function form_token_ok(string $tok, int $minAge = 3, int $maxAge = 7200): bool {
    $p = explode('.', $tok, 2);
    if (count($p) !== 2 || !ctype_digit($p[0])) return false;
    $exp = substr(hash_hmac('sha256', $p[0] . '|' . vhash_ip(), (string)cfg('secret')), 0, 32);
    if (!hash_equals($exp, $p[1])) return false;
    $age = time() - (int)$p[0];
    return $age >= $minAge && $age <= $maxAge;
}

/* ---------- text helpers ---------- */
function clean_line(string $s, int $max): string {
    $s = trim(preg_replace('/\s+/u', ' ', strip_tags($s)));
    return mb_substr($s, 0, $max);
}
function clean_block(string $s, int $max): string {
    $s = str_replace(["\r\n", "\r"], "\n", strip_tags($s));
    $s = preg_replace("/[ \t]+/u", ' ', $s);
    $s = preg_replace("/\n{3,}/", "\n\n", $s);
    return mb_substr(trim($s), 0, $max);
}
function too_many_links(string $s): bool { return preg_match_all('~https?://|www\.|\b[a-z0-9-]+\.(?:com|net|org|ru|xyz|top|info)\b~i', $s) > 1; }
function slugify(string $s): string {
    $s = strtr($s, ['ı' => 'i', 'İ' => 'i', 'ş' => 's', 'Ş' => 's', 'ğ' => 'g', 'Ğ' => 'g', 'ü' => 'u', 'Ü' => 'u', 'ö' => 'o', 'Ö' => 'o', 'ç' => 'c', 'Ç' => 'c']);
    $s = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $s));
    return trim(substr(trim($s, '-'), 0, 60), '-') ?: 'soru';
}
function q_url(array $q, bool $abs = false): string {
    return ($abs ? base_url() : '') . '/topluluk/soru/' . (int)$q['id'] . '-' . slugify($q['title']) . '/';
}
function pub_name(array $r): string {
    if (!empty($r['is_admin'])) return 'ai.kullanım ekibi';
    return (!empty($r['show_name']) && trim((string)$r['author_name']) !== '') ? (string)$r['author_name'] : 'Anonim';
}
function tr_ago(string $dt): string {
    $d = time() - strtotime($dt);
    if ($d < 60) return 'az önce';
    if ($d < 3600) return intdiv($d, 60) . ' dk önce';
    if ($d < 86400) return intdiv($d, 3600) . ' sa önce';
    if ($d < 86400 * 30) return intdiv($d, 86400) . ' gün önce';
    return date('d.m.Y', strtotime($dt));
}
function excerpt(string $s, int $n = 160): string {
    $s = trim(preg_replace('/\s+/u', ' ', $s));
    return mb_strlen($s) > $n ? rtrim(mb_substr($s, 0, $n - 1)) . '…' : $s;
}
function redirect(string $to): never { header('Location: ' . $to, true, 303); exit; }

/* ---------- layout ---------- */
function layout_part(string $name): string { return (string)@file_get_contents(ROOT . '/_inc/' . $name); }

function html_head(array $o): void {
    $title = $o['title']; $desc = $o['desc']; $canon = $o['canonical'] ?? ''; $robots = $o['robots'] ?? 'index,follow,max-image-preview:large,max-snippet:-1';
    header('Content-Type: text/html; charset=utf-8');
    if (!empty($o['noindex_header'])) header('X-Robots-Tag: noindex, nofollow');
    echo "<!DOCTYPE html>\n<html lang=\"tr\"><head><meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n<meta name=\"aik-srv\" content=\"1\">\n";
    echo '<title>' . e($title) . "</title>\n<meta name=\"description\" content=\"" . e($desc) . "\">\n";
    if ($canon) echo '<link rel="canonical" href="' . e($canon) . "\">\n";
    echo '<meta name="robots" content="' . e($robots) . "\">\n";
    echo '<meta name="geo.region" content="TR-34"><meta name="geo.placename" content="İstanbul"><meta name="geo.position" content="41.0082;28.9784"><meta name="ICBM" content="41.0082, 28.9784">' . "\n";
    echo '<meta property="og:type" content="website"><meta property="og:site_name" content="ai.kullanım"><meta property="og:locale" content="tr_TR">';
    echo '<meta property="og:title" content="' . e($title) . '"><meta property="og:description" content="' . e($desc) . '">';
    if ($canon) echo '<meta property="og:url" content="' . e($canon) . '">';
    echo '<meta property="og:image" content="' . base_url() . '/img/og.jpg"><meta name="twitter:card" content="summary_large_image">' . "\n";
    echo layout_part('icons.html');
    foreach ((array)($o['jsonld'] ?? []) as $ld) {
        echo '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n";
    }
    echo "</head><body>\n<a class=\"skip\" href=\"#icerik\">İçeriğe geç</a>\n<div class=\"glow\" aria-hidden=\"true\"></div>\n";
    $cur = (string)($o['cur'] ?? 'topluluk');
    echo str_replace('<a class="lk" href="/' . $cur . '/">', '<a class="lk" aria-current="page" href="/' . $cur . '/">', layout_part('nav.html')) . "\n";
}
function html_foot(): void {
    echo layout_part('footer.html') . "\n" . layout_part('tail.html') . "\n</body></html>";
}

/* ---------- questions ---------- */
function refresh_counts(string $kind, int $id): void {
    $p = db();
    if ($kind === 'q') {
        $p->prepare("UPDATE questions SET likes=(SELECT COUNT(*) FROM likes WHERE target='q' AND target_id=?),
            answers_count=(SELECT COUNT(*) FROM answers WHERE question_id=? AND status='published') WHERE id=?")->execute([$id, $id, $id]);
    } else {
        $p->prepare("UPDATE answers SET likes=(SELECT COUNT(*) FROM likes WHERE target='a' AND target_id=?) WHERE id=?")->execute([$id, $id]);
    }
}
function liked_set(string $kind, array $ids): array {
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) return [];
    $in = implode(',', $ids);
    $s = db()->prepare("SELECT target_id FROM likes WHERE target=? AND vhash=? AND target_id IN ($in)");
    $s->execute([$kind, vhash()]);
    return array_flip(array_map('intval', $s->fetchAll(PDO::FETCH_COLUMN)));
}
function like_button(string $kind, int $id, int $count, bool $on): string {
    return '<button class="like" type="button" data-t="' . $kind . '" data-id="' . $id . '" aria-pressed="' . ($on ? 'true' : 'false') . '" aria-label="Beğen">'
        . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7.5-4.6-9.6-9.2C.9 8.4 3 5 6.4 5c2 0 3.5 1 4.6 2.6C12.1 6 13.6 5 15.6 5 19 5 21.1 8.4 19.6 11.8 17.5 16.4 12 21 12 21z"/></svg>'
        . '<span>' . $count . '</span></button>';
}
