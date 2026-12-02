<?php
declare(strict_types=1);
require __DIR__ . '/../_inc/bootstrap.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
function ex_cookie(bool $on): void {
    setcookie('aik_ex', $on ? '1' : '', ['expires' => $on ? time() + 365 * 86400 : time() - 3600, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax']);
}
session_name('aik_admin');
session_set_cookie_params(['lifetime' => 0, 'path' => '/yonetim/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
session_start();

$p = db();
if (random_int(1, 30) === 1) {
    $p->prepare('DELETE FROM events WHERE day < ?')->execute([date('Y-m-d', strtotime('-400 days'))]);
}
$hasAdmin = (bool)$p->query('SELECT COUNT(*) FROM admin')->fetchColumn();
$logged = !empty($_SESSION['ok']);
$msg = ''; $err = '';

/* Şifresiz cihaz hariç tutma bağlantısı (telefon vb.): yalnızca bu cihazı analizden çıkarır. */
function ex_token(): string { return substr(hash_hmac('sha256', 'excl-device', (string)cfg('secret')), 0, 24); }
if (isset($_GET['disla'])) {
    if (hash_equals(ex_token(), (string)$_GET['disla'])) {
        ex_cookie(true);
        adm_head('Cihaz hariç tutuldu');
        echo '<div class="card" style="max-width:460px;margin:60px auto"><h1>Bu cihaz hariç tutuldu</h1><p class="mu" style="margin-top:8px">Bu tarayıcıdan yaptığın ziyaretler artık analize ve GoatCounter istatistiklerine dahil edilmeyecek. Tarayıcı verilerini silersen bu bağlantıyı tekrar aç.</p></div>';
        adm_foot(); exit;
    }
    http_response_code(404); exit;
}

function adm_css(): string {
    return '<style>:root{--bg:#050507;--card:#0E0F14;--line:rgba(255,255,255,.1);--tx:#F4F5F8;--mu:#9095A3;--or:#FF6B35;--or2:#FFB38F;--gr:#3DDC97;--rd:#FF4D6D;--bl:#5EB1FF}
*{box-sizing:border-box;margin:0}body{background:var(--bg);color:var(--tx);font:15px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;padding:20px 16px 60px;max-width:1100px;margin:0 auto}
a{color:var(--or2)}h1{font-size:22px}h2{font-size:17px;margin:26px 0 10px}h1 i{color:var(--or);font-style:normal}
.top{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:18px}
.tabs{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:20px}.tabs a{padding:8px 14px;border-radius:999px;border:1px solid var(--line);text-decoration:none;color:#C4C7D0;font-size:14px}.tabs a.on{background:var(--or);border-color:var(--or);color:#160700;font-weight:700}
.card{background:var(--card);border:1px solid var(--line);border-radius:16px;padding:16px 18px;margin-bottom:12px}
.kpi{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;margin-bottom:14px}.kpi .card{margin:0}.kpi small{display:block;color:var(--mu);font-size:12.5px}.kpi b{font-size:28px;font-variant-numeric:tabular-nums}
.grid2{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:12px}
table{width:100%;border-collapse:collapse;font-size:14px}th,td{text-align:left;padding:8px 6px;border-bottom:1px solid var(--line);vertical-align:top}th{color:var(--mu);font-weight:600;font-size:12.5px}
.btn,button{font:inherit;color:#fff;background:#171922;border:1px solid var(--line);border-radius:10px;padding:7px 12px;cursor:pointer;text-decoration:none;display:inline-block}.btn:hover,button:hover{border-color:var(--or)}
.ok{background:#14532d;border-color:#22c55e}.no{background:#4c1d24;border-color:var(--rd)}.pr{background:var(--or);border-color:var(--or);color:#160700;font-weight:700}
input[type=text],input[type=password],textarea,select{width:100%;background:#08090D;border:1px solid rgba(255,255,255,.16);border-radius:10px;color:#fff;font:inherit;padding:10px 12px;margin:4px 0 10px}
label{font-size:13.5px;color:#C4C7D0}.st{display:inline-block;font-size:11.5px;font-weight:700;padding:2px 8px;border-radius:999px;border:1px solid var(--line)}
.st.published{color:var(--gr);border-color:var(--gr)}.st.pending{color:#FFD23F;border-color:#FFD23F}.st.hidden{color:var(--mu)}
.msg{padding:10px 14px;border-radius:12px;margin-bottom:14px}.msg.g{background:rgba(61,220,151,.1);border:1px solid var(--gr)}.msg.r{background:rgba(255,77,109,.1);border:1px solid var(--rd)}
.mu{color:var(--mu);font-size:13px}.bar{height:8px;border-radius:6px;background:rgba(255,255,255,.07);overflow:hidden;margin-top:4px}.bar i{display:block;height:100%;background:var(--or)}
form.inl{display:inline}svg text{fill:#9095A3;font-size:10px}.act{display:flex;flex-wrap:wrap;gap:6px}</style>';
}
function adm_head(string $t, string $tab = ''): void {
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . e($t) . ' · Yönetim</title>' . adm_css() . '</head><body>';
    if ($tab !== '') {
        $tabs = ['panel' => 'Panel', 'bekleyen' => 'Bekleyenler', 'sorular' => 'Sorular', 'cevaplar' => 'Cevaplar', 'aboneler' => 'Aboneler', 'ayarlar' => 'Ayarlar'];
        echo '<div class="top"><h1>ai<i>.</i>kullanım · Yönetim</h1><div class="act"><a class="btn" href="/topluluk/" target="_blank" rel="noopener">Topluluğu aç</a>'
           . '<form class="inl" method="post"><input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="do" value="logout"><button>Çıkış</button></form></div></div><div class="tabs">';
        foreach ($tabs as $k => $v) echo '<a href="?s=' . $k . '"' . ($tab === $k ? ' class="on"' : '') . '>' . $v . '</a>';
        echo '</div>';
    }
}
function adm_foot(): void { echo '<script src="/assets/admin.js"></script></body></html>'; }
function csrf_ok(): bool { return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? '')); }
function back(string $to): never { redirect('/yonetim/' . $to); }
function field(string $n, string $l, string $type = 'text', string $extra = ''): string { return '<label>' . $l . '<input type="' . $type . '" name="' . $n . '" ' . $extra . '></label>'; }

/* ---------- first-time setup ---------- */
if (!$hasAdmin) {
    $tok = (string)($_REQUEST['t'] ?? '');
    $valid = $tok !== '' && hash_equals((string)cfg('setup_token_hash'), hash('sha256', $tok));
    if (!$valid) { adm_head('Kurulum'); echo '<div class="card"><h1>Kurulum bekleniyor</h1><p class="mu">Yönetici hesabı henüz oluşturulmadı. Kurulum bağlantısı gerekli.</p></div>'; adm_foot(); exit; }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $pw = (string)($_POST['pw'] ?? ''); $pw2 = (string)($_POST['pw2'] ?? '');
        if (mb_strlen($pw) < 12) $err = 'Şifre en az 12 karakter olmalı.';
        elseif ($pw !== $pw2) $err = 'Şifreler eşleşmiyor.';
        else {
            $p->prepare('INSERT INTO admin (id, pass_hash, updated_at) VALUES (1, ?, ?)')->execute([password_hash($pw, PASSWORD_DEFAULT), now()]);
            session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(16)); ex_cookie(true);
            back('?s=panel');
        }
    }
    adm_head('Kurulum');
    echo '<div class="card" style="max-width:460px;margin:40px auto"><h1>Yönetici şifresini belirle</h1><p class="mu">Bu bağlantı yalnızca bir kez çalışır. En az 12 karakterli, tahmin edilmesi zor bir şifre seç.</p>';
    if ($err) echo '<div class="msg r">' . e($err) . '</div>';
    echo '<form method="post"><input type="hidden" name="t" value="' . e($tok) . '">' . field('pw', 'Şifre', 'password', 'required minlength="12" autocomplete="new-password"') . field('pw2', 'Şifre (tekrar)', 'password', 'required autocomplete="new-password"') . '<button class="pr">Hesabı oluştur</button></form></div>';
    adm_foot(); exit;
}

/* ---------- login ---------- */
if (!$logged) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'login') {
        if (!rl_allow('adm:' . ip_hash(), 6, 900)) { $err = 'Çok fazla deneme. 15 dakika sonra tekrar dene.'; }
        else {
            $h = (string)$p->query('SELECT pass_hash FROM admin WHERE id=1')->fetchColumn();
            if ($h !== '' && password_verify((string)($_POST['pw'] ?? ''), $h)) {
                session_regenerate_id(true); $_SESSION['ok'] = 1; $_SESSION['csrf'] = bin2hex(random_bytes(16)); ex_cookie(true);
                back('?s=panel');
            }
            usleep(400000); $err = 'Şifre hatalı.';
        }
    }
    adm_head('Giriş');
    echo '<div class="card" style="max-width:420px;margin:60px auto"><h1>ai<i>.</i>kullanım · Yönetim</h1>';
    if ($err) echo '<div class="msg r" style="margin-top:12px">' . e($err) . '</div>';
    echo '<form method="post" style="margin-top:14px"><input type="hidden" name="do" value="login">' . field('pw', 'Şifre', 'password', 'required autocomplete="current-password" autofocus') . '<button class="pr">Giriş yap</button></form></div>';
    adm_foot(); exit;
}

/* ---------- actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_ok()) { http_response_code(400); adm_head('Hata'); echo '<div class="msg r">Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar dene.</div>'; adm_foot(); exit; }
    $do = (string)($_POST['do'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $ret = (string)($_POST['ret'] ?? '?s=bekleyen');
    if (!preg_match('/^\?s=[a-z]+(&id=\d+)?(&f=[a-z]*)?$/', $ret)) $ret = '?s=panel';
    switch ($do) {
        case 'logout': session_destroy(); redirect('/yonetim/');
        case 'q_set':
            $st = (string)($_POST['status'] ?? '');
            if (in_array($st, ['published', 'hidden', 'pending'], true)) { $p->prepare('UPDATE questions SET status=?, updated_at=? WHERE id=?')->execute([$st, now(), $id]); }
            back($ret);
        case 'q_pin':
            $p->prepare('UPDATE questions SET pinned = 1 - pinned WHERE id=?')->execute([$id]); back($ret);
        case 'q_del':
            $p->prepare("DELETE FROM likes WHERE target='a' AND target_id IN (SELECT id FROM answers WHERE question_id=?)")->execute([$id]);
            $p->prepare('DELETE FROM answers WHERE question_id=?')->execute([$id]);
            $p->prepare("DELETE FROM likes WHERE target='q' AND target_id=?")->execute([$id]);
            $p->prepare('DELETE FROM questions WHERE id=?')->execute([$id]);
            back('?s=sorular');
        case 'q_edit':
            $cat = (string)($_POST['cat'] ?? 'genel'); if (!isset(CATS[$cat])) $cat = 'genel';
            $t = clean_line((string)($_POST['title'] ?? ''), 200);
            if (mb_strlen($t) >= 5) {
                $p->prepare('UPDATE questions SET title=?, body=?, category=?, updated_at=? WHERE id=?')->execute([$t, clean_block((string)($_POST['body'] ?? ''), 2000), $cat, now(), $id]);
            }
            back($ret);
        case 'a_set':
            $st = (string)($_POST['status'] ?? '');
            if (in_array($st, ['published', 'hidden', 'pending'], true)) {
                $p->prepare('UPDATE answers SET status=? WHERE id=?')->execute([$st, $id]);
                $qid = (int)$p->query('SELECT question_id FROM answers WHERE id=' . $id)->fetchColumn(); if ($qid) refresh_counts('q', $qid);
            }
            back($ret);
        case 'a_del':
            $qid = (int)$p->query('SELECT question_id FROM answers WHERE id=' . $id)->fetchColumn();
            $p->prepare("DELETE FROM likes WHERE target='a' AND target_id=?")->execute([$id]);
            $p->prepare('DELETE FROM answers WHERE id=?')->execute([$id]);
            if ($qid) refresh_counts('q', $qid);
            back($ret);
        case 'a_admin':
            $qid = (int)($_POST['qid'] ?? 0); $b = clean_block((string)($_POST['body'] ?? ''), 4000);
            if ($qid && mb_strlen($b) >= 2) {
                $p->prepare("INSERT INTO answers (question_id, body, author_name, show_name, is_admin, status, vhash, created_at) VALUES (?,?,?,?,1,'published',?,?)")
                  ->execute([$qid, $b, 'ai.kullanım ekibi', 1, 'admin', now()]);
                refresh_counts('q', $qid);
            }
            back($ret);
        case 'set_save':
            set_setting('moderation', !empty($_POST['moderation']) ? '1' : '0');
            $_SESSION['flash'] = 'Ayarlar kaydedildi.'; back('?s=ayarlar');
        case 'set_urun':
            set_setting('urunler_acik', !empty($_POST['urunler']) ? '1' : '0'); write_flags();
            $_SESSION['flash'] = 'Dijital ürünler ayarı kaydedildi.'; back('?s=ayarlar');
        case 'ex_on':  ex_cookie(true);  $_SESSION['flash'] = 'Bu cihaz analizden hariç tutuluyor.'; back('?s=ayarlar');
        case 'ex_off': ex_cookie(false); $_SESSION['flash'] = 'Bu cihaz artık analize dahil.'; back('?s=ayarlar');
        case 'sub_del':
            $p->prepare('DELETE FROM subscribers WHERE id=?')->execute([(int)($_POST['id'] ?? 0)]);
            $_SESSION['flash'] = 'Abone silindi.'; back('?s=aboneler');
        case 'pw':
            $h = (string)$p->query('SELECT pass_hash FROM admin WHERE id=1')->fetchColumn();
            $n = (string)($_POST['new'] ?? '');
            if (!password_verify((string)($_POST['cur'] ?? ''), $h)) $_SESSION['flash_err'] = 'Mevcut şifre hatalı.';
            elseif (mb_strlen($n) < 12) $_SESSION['flash_err'] = 'Yeni şifre en az 12 karakter olmalı.';
            elseif ($n !== (string)($_POST['new2'] ?? '')) $_SESSION['flash_err'] = 'Yeni şifreler eşleşmiyor.';
            else { $p->prepare('UPDATE admin SET pass_hash=?, updated_at=? WHERE id=1')->execute([password_hash($n, PASSWORD_DEFAULT), now()]); $_SESSION['flash'] = 'Şifre değiştirildi.'; }
            back('?s=ayarlar');
    }
    back('?s=panel');
}

$s = (string)($_GET['s'] ?? 'panel');
if ($s === 'export_abone') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="aboneler-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['id', 'e-posta', 'kaynak', 'onay_tarihi']);
    foreach ($p->query('SELECT * FROM subscribers ORDER BY id') as $r) fputcsv($o, [$r['id'], preg_match('/^[=+\-@\t\r]/', $r['email']) ? "'" . $r['email'] : $r['email'], $r['source'], $r['consent_at']]);
    exit;
}
if ($s === 'aboneler') {
    adm_head('Aboneler', 'aboneler'); flashes();
    $rows = $p->query('SELECT * FROM subscribers ORDER BY id DESC LIMIT 1000')->fetchAll();
    echo '<div class="card"><h2 style="margin-top:0">E-posta bildirim listesi (' . count($rows) . ')</h2><p class="mu">Yeni video, anket veya bilgilendirme e-postası için adres bırakanlar. Her biri onay kutusunu işaretlemiştir. Listeyi yalnızca bu amaçlarla kullan, e-posta başına "abonelikten çık" imkanı sun.</p><div class="act" style="margin-bottom:12px"><a class="btn" href="?s=export_abone">CSV indir</a></div>';
    if (!$rows) echo '<p class="mu">Henüz kimse kaydolmadı.</p>';
    else {
        echo '<table><tr><th>E-posta</th><th>Tarih</th><th></th></tr>';
        foreach ($rows as $r) echo '<tr><td>' . e($r['email']) . '</td><td>' . e($r['consent_at']) . '</td><td>' . del_form('sub_del', (int)$r['id'], '?s=aboneler') . '</td></tr>';
        echo '</table>';
    }
    echo '</div>'; adm_foot(); exit;
}
if ($s === 'export') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sorular-' . date('Ymd') . '.csv"');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, ['id', 'tarih', 'durum', 'konu', 'baslik', 'ayrinti', 'girilen_ad', 'ad_gorunur', 'begeni', 'cevap', 'goruntulenme']);
    foreach ($p->query('SELECT * FROM questions ORDER BY id') as $r) {
        $cell = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v;
        fputcsv($o, [$r['id'], $r['created_at'], $r['status'], $r['category'], $cell($r['title']), $cell($r['body']), $cell($r['author_name']), $r['show_name'], $r['likes'], $r['answers_count'], $r['views']]);
    }
    exit;
}

function qrow_actions(array $q, string $ret): string {
    $f = fn($do, $extra, $label, $cls = '') => '<form class="inl" method="post"><input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . (int)$q['id'] . '"><input type="hidden" name="ret" value="' . e($ret) . '">' . $extra . '<button class="' . $cls . '">' . $label . '</button></form>';
    $h = '<div class="act">';
    if ($q['status'] !== 'published') $h .= $f('q_set', '<input type="hidden" name="status" value="published">', 'Yayınla', 'ok');
    if ($q['status'] !== 'hidden') $h .= $f('q_set', '<input type="hidden" name="status" value="hidden">', 'Gizle', 'no');
    $h .= $f('q_pin', '', $q['pinned'] ? 'Sabitlemeyi kaldır' : 'Sabitle');
    return $h . '</div>';
}
function aform(array $a, string $ret): string {
    $f = fn($do, $extra, $label, $cls = '') => '<form class="inl" method="post"><input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . (int)$a['id'] . '"><input type="hidden" name="ret" value="' . e($ret) . '">' . $extra . '<button class="' . $cls . '">' . $label . '</button></form>';
    $h = '<div class="act">';
    if ($a['status'] !== 'published') $h .= $f('a_set', '<input type="hidden" name="status" value="published">', 'Yayınla', 'ok');
    if ($a['status'] !== 'hidden') $h .= $f('a_set', '<input type="hidden" name="status" value="hidden">', 'Gizle', 'no');
    return $h . '</div>';
}
function del_form(string $do, int $id, string $ret): string {
    return '<form class="inl" method="post" data-confirm="Kalıcı olarak silinsin mi?"><input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="do" value="' . $do . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="ret" value="' . e($ret) . '"><button class="no">Sil</button></form>';
}
function bars(array $vals, array $labels, int $w = 520, int $h = 120): string {
    $n = max(1, count($vals)); $max = max(1, max($vals ?: [1])); $bw = ($w - 10) / $n;
    $o = '<svg viewBox="0 0 ' . $w . ' ' . ($h + 16) . '" width="100%" role="img">';
    foreach ($vals as $i => $v) {
        $bh = (int)round($v / $max * $h); $x = 5 + $i * $bw;
        $o .= '<rect x="' . round($x + 1, 1) . '" y="' . ($h - $bh) . '" width="' . round(max(1, $bw - 2), 1) . '" height="' . max(0, $bh) . '" rx="2" fill="#FF6B35"><title>' . e($labels[$i] . ': ' . $v) . '</title></rect>';
    }
    $o .= '<text x="5" y="' . ($h + 12) . '">' . e($labels[0] ?? '') . '</text><text x="' . ($w - 5) . '" y="' . ($h + 12) . '" text-anchor="end">' . e($labels[count($labels) - 1] ?? '') . ' · maks ' . $max . '</text></svg>';
    return $o;
}
function flashes(): void {
    if (!empty($_SESSION['flash'])) { echo '<div class="msg g">' . e($_SESSION['flash']) . '</div>'; unset($_SESSION['flash']); }
    if (!empty($_SESSION['flash_err'])) { echo '<div class="msg r">' . e($_SESSION['flash_err']) . '</div>'; unset($_SESSION['flash_err']); }
}
$one = fn(string $sql, array $a = []) => (function () use ($p, $sql, $a) { $st = $p->prepare($sql); $st->execute($a); return $st->fetchColumn(); })();
$all = fn(string $sql, array $a = []) => (function () use ($p, $sql, $a) { $st = $p->prepare($sql); $st->execute($a); return $st->fetchAll(); })();

/* ---------- pages ---------- */
if ($s === 'panel') {
    adm_head('Panel', 'panel'); flashes();
    $since = date('Y-m-d', strtotime('-29 days'));
    $days = []; for ($i = 29; $i >= 0; $i--) $days[] = date('Y-m-d', strtotime("-$i days"));
    $map = fn(string $type) => array_column($all("SELECT day, COUNT(*) c FROM events WHERE type=? AND day>=? GROUP BY day", [$type, $since]), 'c', 'day');
    $v = $map('view'); $ask = $map('ask'); $ans = $map('answer'); $lk = $map('like');
    $sv = array_map(fn($d) => (int)($v[$d] ?? 0), $days);
    $sa = array_map(fn($d) => (int)($ask[$d] ?? 0) + (int)($ans[$d] ?? 0) + (int)($lk[$d] ?? 0), $days);
    $uniq = (int)$one("SELECT COUNT(DISTINCT vhash) FROM events WHERE type='view' AND day>=?", [$since]);
    $newv = (int)$one("SELECT COUNT(DISTINCT vhash) FROM events WHERE type='view' AND day>=? AND vhash NOT IN (SELECT vhash FROM events WHERE day<?)", [$since, $since]);
    $pend = (int)$one("SELECT COUNT(*) FROM questions WHERE status='pending'") + (int)$one("SELECT COUNT(*) FROM answers WHERE status='pending'");
    echo '<div class="kpi">'
       . '<div class="card"><small>Yayındaki soru</small><b>' . (int)$one("SELECT COUNT(*) FROM questions WHERE status='published'") . '</b></div>'
       . '<div class="card"><small>Yayındaki cevap</small><b>' . (int)$one("SELECT COUNT(*) FROM answers WHERE status='published'") . '</b></div>'
       . '<div class="card"><small>Toplam beğeni</small><b>' . (int)$one('SELECT COUNT(*) FROM likes') . '</b></div>'
       . '<div class="card"><small>Onay bekleyen</small><b>' . $pend . '</b></div>'
       . '<div class="card"><small>Farklı cihaz (bugün)</small><b>' . (int)$one("SELECT COUNT(DISTINCT vhash) FROM events WHERE type='view' AND day=?", [date('Y-m-d')]) . '</b></div>'
       . '<div class="card"><small>Farklı cihaz (7 gün)</small><b>' . (int)$one("SELECT COUNT(DISTINCT vhash) FROM events WHERE type='view' AND day>=?", [date('Y-m-d', strtotime('-6 days'))]) . '</b></div>'
       . '<div class="card"><small>Farklı cihaz (30 gün)</small><b>' . $uniq . '</b></div>'
       . '<div class="card"><small>Sayfa görüntüleme (30 gün)</small><b>' . array_sum($sv) . '</b></div></div>';
    $ud = array_column($all("SELECT day, COUNT(DISTINCT vhash) c FROM events WHERE type='view' AND day>=? GROUP BY day", [$since]), 'c', 'day');
    $su = array_map(fn($d) => (int)($ud[$d] ?? 0), $days);
    echo '<div class="grid2"><div class="card"><h2 style="margin-top:0">Günlük farklı cihaz (30 gün)</h2>' . bars($su, $days) . '<p class="mu" style="margin:8px 0 0">Aynı cihaz bir günde bir kez sayılır. Çerez kabul edenler çerez kimliğiyle, diğerleri IP+tarayıcı özetiyle ayırt edilir; bu yüzden değerler yaklaşıktır.</p></div>'
       . '<div class="card"><h2 style="margin-top:0">Günlük sayfa görüntüleme (30 gün)</h2>' . bars($sv, $days) . '</div></div>';
    echo '<div class="grid2"><div class="card"><h2 style="margin-top:0">Günlük etkileşim: soru + cevap + beğeni</h2>' . bars($sa, $days) . '</div></div>';
    $hrs = array_column($all("SELECT hour, COUNT(*) c FROM events WHERE type='view' AND day>=? GROUP BY hour", [$since]), 'c', 'hour');
    $hv = []; $hl = []; for ($h = 0; $h < 24; $h++) { $hv[] = (int)($hrs[$h] ?? 0); $hl[] = sprintf('%02d:00', $h); }
    echo '<div class="grid2"><div class="card"><h2 style="margin-top:0">Saat dağılımı (İstanbul saati)</h2>' . bars($hv, $hl) . '</div>';
    echo '<div class="card"><h2 style="margin-top:0">Ziyaretçi türü</h2><table><tr><td>Yeni ziyaretçi</td><td>' . $newv . '</td></tr><tr><td>Geri dönen</td><td>' . max(0, $uniq - $newv) . '</td></tr></table>';
    $dev = $all("SELECT device, COUNT(DISTINCT vhash) c FROM events WHERE type='view' AND day>=? GROUP BY device ORDER BY c DESC", [$since]);
    echo '<h2>Cihaz</h2><table>'; foreach ($dev as $d) echo '<tr><td>' . e($d['device']) . '</td><td>' . (int)$d['c'] . '</td></tr>'; echo '</table></div></div>';
    $refs = $all("SELECT ref, COUNT(*) c FROM events WHERE type='view' AND day>=? GROUP BY ref ORDER BY c DESC LIMIT 8", [$since]);
    $pgs = $all("SELECT path, COUNT(*) c FROM events WHERE type='view' AND day>=? GROUP BY path ORDER BY c DESC LIMIT 8", [$since]);
    echo '<div class="grid2"><div class="card"><h2 style="margin-top:0">Nereden geldiler</h2><table>';
    foreach ($refs as $r) echo '<tr><td>' . ($r['ref'] === '' ? 'Doğrudan / bilinmiyor' : e($r['ref'])) . '</td><td>' . (int)$r['c'] . '</td></tr>';
    echo '</table></div><div class="card"><h2 style="margin-top:0">En çok görüntülenen sayfalar</h2><table>';
    foreach ($pgs as $r) echo '<tr><td>' . e($r['path']) . '</td><td>' . (int)$r['c'] . '</td></tr>';
    echo '</table></div></div>';
    $top = $all("SELECT id, title, likes, views, answers_count FROM questions WHERE status='published' ORDER BY likes DESC, views DESC LIMIT 5");
    echo '<div class="grid2"><div class="card"><h2 style="margin-top:0">En çok beğenilen sorular</h2><table><tr><th>Soru</th><th>Beğeni</th><th>Cevap</th></tr>';
    foreach ($top as $r) echo '<tr><td><a href="?s=soru&id=' . (int)$r['id'] . '">' . e(excerpt($r['title'], 70)) . '</a></td><td>' . (int)$r['likes'] . '</td><td>' . (int)$r['answers_count'] . '</td></tr>';
    echo '</table></div>';
    $cats = $all('SELECT category, COUNT(*) c FROM questions GROUP BY category ORDER BY c DESC');
    $tot = max(1, array_sum(array_column($cats, 'c')));
    $nm = $one('SELECT SUM(show_name) FROM questions'); $qt = (int)$one('SELECT COUNT(*) FROM questions');
    echo '<div class="card"><h2 style="margin-top:0">Konular ve gizlilik tercihi</h2>';
    foreach ($cats as $c) echo '<div style="margin-bottom:8px">' . e(CATS[$c['category']] ?? $c['category']) . ' <span class="mu">' . (int)$c['c'] . '</span><div class="bar"><i style="width:' . round($c['c'] / $tot * 100) . '%"></i></div></div>';
    echo '<p class="mu" style="margin-top:12px">Adını herkese açık yapan: <b>' . (int)$nm . '</b> / ' . $qt . ' soru. Kalanı Anonim yayınlanır.</p></div></div>';
    echo '<p class="mu" style="margin-top:14px">Ziyaretçi sayıları IP ve tarayıcı bilgisinden üretilen anonim bir kodla (hash) hesaplanır. Ham IP adresi saklanmaz. Olay kayıtları 400 gün sonra silinir. Tüm siteyi kapsayan analiz için <a href="https://aikullanim.goatcounter.com" target="_blank" rel="noopener">GoatCounter panelini</a> aç.</p>';
    adm_foot(); exit;
}

if ($s === 'bekleyen') {
    adm_head('Bekleyenler', 'bekleyen'); flashes();
    $qs = $all("SELECT * FROM questions WHERE status='pending' ORDER BY created_at ASC LIMIT 100");
    $as = $all("SELECT a.*, q.title qt FROM answers a JOIN questions q ON q.id=a.question_id WHERE a.status='pending' ORDER BY a.created_at ASC LIMIT 100");
    echo '<h2>Bekleyen sorular (' . count($qs) . ')</h2>';
    foreach ($qs as $q) {
        echo '<div class="card"><b>' . e($q['title']) . '</b><p style="margin:6px 0;white-space:pre-wrap">' . e((string)$q['body']) . '</p><p class="mu">' . e(CATS[$q['category']] ?? '') . ' · Girilen ad: ' . e((string)$q['author_name'] ?: '—') . ' · ' . ($q['show_name'] ? 'ad görünsün' : 'anonim') . ' · ' . e($q['created_at']) . '</p>'
           . qrow_actions($q, '?s=bekleyen') . ' ' . del_form('q_del', (int)$q['id'], '?s=bekleyen') . '</div>';
    }
    if (!$qs) echo '<p class="mu">Bekleyen soru yok.</p>';
    echo '<h2>Bekleyen cevaplar (' . count($as) . ')</h2>';
    foreach ($as as $a) {
        echo '<div class="card"><p class="mu">Soru: ' . e($a['qt']) . '</p><p style="margin:6px 0;white-space:pre-wrap">' . e($a['body']) . '</p><p class="mu">Girilen ad: ' . e((string)$a['author_name'] ?: '—') . ' · ' . ($a['show_name'] ? 'ad görünsün' : 'anonim') . ' · ' . e($a['created_at']) . '</p>'
           . aform($a, '?s=bekleyen') . ' ' . del_form('a_del', (int)$a['id'], '?s=bekleyen') . '</div>';
    }
    if (!$as) echo '<p class="mu">Bekleyen cevap yok.</p>';
    adm_foot(); exit;
}

if ($s === 'sorular') {
    adm_head('Sorular', 'sorular'); flashes();
    $f = (string)($_GET['f'] ?? '');
    $w = in_array($f, ['published', 'pending', 'hidden'], true) ? "WHERE status='$f'" : '';
    $rows = $all("SELECT * FROM questions $w ORDER BY created_at DESC LIMIT 200");
    echo '<div class="act" style="margin-bottom:12px"><a class="btn" href="?s=sorular">Hepsi</a><a class="btn" href="?s=sorular&f=published">Yayında</a><a class="btn" href="?s=sorular&f=pending">Bekleyen</a><a class="btn" href="?s=sorular&f=hidden">Gizli</a><a class="btn" href="?s=export">CSV indir</a></div>';
    echo '<div class="card"><table><tr><th>Soru</th><th>Durum</th><th>Beğeni</th><th>Cevap</th><th>Girilen ad</th><th>Tarih</th></tr>';
    foreach ($rows as $q) echo '<tr><td><a href="?s=soru&id=' . (int)$q['id'] . '">' . e(excerpt($q['title'], 80)) . '</a>' . ($q['pinned'] ? ' 📌' : '') . '</td><td><span class="st ' . e($q['status']) . '">' . e($q['status']) . '</span></td><td>' . (int)$q['likes'] . '</td><td>' . (int)$q['answers_count'] . '</td><td>' . e((string)$q['author_name'] ?: '—') . '</td><td class="mu">' . e(substr($q['created_at'], 0, 16)) . '</td></tr>';
    echo '</table></div>'; adm_foot(); exit;
}

if ($s === 'soru') {
    $id = (int)($_GET['id'] ?? 0);
    $q = $all('SELECT * FROM questions WHERE id=?', [$id])[0] ?? null;
    if (!$q) back('?s=sorular');
    $ret = '?s=soru&id=' . $id;
    adm_head('Soru #' . $id, 'sorular'); flashes();
    echo '<div class="card"><p class="mu">#' . $id . ' · <span class="st ' . e($q['status']) . '">' . e($q['status']) . '</span> · ' . (int)$q['likes'] . ' beğeni · ' . (int)$q['views'] . ' görüntülenme · Girilen ad: ' . e((string)$q['author_name'] ?: '—') . ' (' . ($q['show_name'] ? 'görünür' : 'anonim') . ')</p>'
       . qrow_actions($q, $ret) . ' ' . del_form('q_del', $id, $ret) . ' <a class="btn" href="' . e(q_url($q)) . '" target="_blank" rel="noopener">Sayfada gör</a></div>';
    echo '<div class="card"><h2 style="margin-top:0">Soruyu düzenle</h2><form method="post"><input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="do" value="q_edit"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="ret" value="' . e($ret) . '">'
       . '<label>Başlık<input type="text" name="title" value="' . e($q['title']) . '" maxlength="200"></label><label>Ayrıntı<textarea name="body" rows="4" maxlength="2000">' . e((string)$q['body']) . '</textarea></label>'
       . '<label>Konu<select name="cat">'; foreach (CATS as $k => $v) echo '<option value="' . $k . '"' . ($q['category'] === $k ? ' selected' : '') . '>' . e($v) . '</option>';
    echo '</select></label><button class="pr">Kaydet</button></form></div>';
    $as = $all('SELECT * FROM answers WHERE question_id=? ORDER BY is_admin DESC, created_at ASC', [$id]);
    echo '<h2>Cevaplar (' . count($as) . ')</h2>';
    foreach ($as as $a) {
        echo '<div class="card"><p class="mu">' . ($a['is_admin'] ? 'Yönetici' : 'Girilen ad: ' . e((string)$a['author_name'] ?: '—') . ' (' . ($a['show_name'] ? 'görünür' : 'anonim') . ')') . ' · <span class="st ' . e($a['status']) . '">' . e($a['status']) . '</span> · ' . (int)$a['likes'] . ' beğeni · ' . e($a['created_at']) . '</p><p style="margin:6px 0;white-space:pre-wrap">' . e($a['body']) . '</p>'
           . aform($a, $ret) . ' ' . del_form('a_del', (int)$a['id'], $ret) . '</div>';
    }
    echo '<div class="card"><h2 style="margin-top:0">Yönetici cevabı yaz</h2><form method="post"><input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="do" value="a_admin"><input type="hidden" name="qid" value="' . $id . '"><input type="hidden" name="ret" value="' . e($ret) . '"><textarea name="body" rows="5" maxlength="4000" required></textarea><button class="pr">Yayınla</button></form></div>';
    adm_foot(); exit;
}

if ($s === 'cevaplar') {
    adm_head('Cevaplar', 'cevaplar'); flashes();
    $as = $all('SELECT a.*, q.title qt FROM answers a JOIN questions q ON q.id=a.question_id ORDER BY a.created_at DESC LIMIT 100');
    foreach ($as as $a) {
        echo '<div class="card"><p class="mu"><a href="?s=soru&id=' . (int)$a['question_id'] . '">' . e(excerpt($a['qt'], 80)) . '</a> · <span class="st ' . e($a['status']) . '">' . e($a['status']) . '</span> · ' . ($a['is_admin'] ? 'Yönetici' : e((string)$a['author_name'] ?: '—')) . ' · ' . e($a['created_at']) . '</p><p style="margin:6px 0;white-space:pre-wrap">' . e($a['body']) . '</p>'
           . aform($a, '?s=cevaplar') . ' ' . del_form('a_del', (int)$a['id'], '?s=cevaplar') . '</div>';
    }
    if (!$as) echo '<p class="mu">Henüz cevap yok.</p>';
    adm_foot(); exit;
}

if ($s === 'ayarlar') {
    adm_head('Ayarlar', 'ayarlar'); flashes();
    echo '<div class="card"><h2 style="margin-top:0">Moderasyon</h2><form method="post"><input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="do" value="set_save">'
       . '<label style="display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="moderation" value="1" style="width:auto;margin-top:5px"' . (setting('moderation', '1') === '1' ? ' checked' : '') . '><span>Yeni soru ve cevaplar yayınlanmadan önce benim onayımı beklesin. (Önerilen. Kapatırsan spam hemen yayınlanabilir.)</span></label><button class="pr">Kaydet</button></form></div>';
    echo '<div class="card"><h2 style="margin-top:0">Dijital ürünler sayfası</h2><form method="post"><input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="do" value="set_urun">'
       . '<label style="display:flex;gap:10px;align-items:flex-start"><input type="checkbox" name="urunler" value="1" style="width:auto;margin-top:5px"' . (setting('urunler_acik', '0') === '1' ? ' checked' : '') . '><span>Ziyaretçilere açık olsun. Kapalıyken sayfa 404 verir, menü ve ana sayfadaki bağlantılar gizlenir. (Şu an: ' . (setting('urunler_acik', '0') === '1' ? 'AÇIK' : 'KAPALI') . ')</span></label><button class="pr">Kaydet</button></form></div>';
    $ex = is_excluded();
    echo '<div class="card"><h2 style="margin-top:0">Kendi girişlerim</h2><p class="mu">Bu cihaz şu an analizde: <b>' . ($ex ? 'HARİÇ' : 'DAHİL') . '</b>. Yönetici girişi yapınca bu tarayıcı otomatik hariç tutulur (sitedeki GoatCounter istatistiklerinden de). Telefon gibi başka bir cihazı hariç tutmak için aşağıdaki bağlantıyı o cihazın tarayıcısında bir kez aç (şifre gerekmez, gizli tut):</p><p style="word-break:break-all"><a href="' . e(base_url() . '/yonetim/?disla=' . ex_token()) . '">' . e(base_url() . '/yonetim/?disla=' . ex_token()) . '</a></p><p class="mu">Bu cihaz için:</p><form method="post"><input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="do" value="' . ($ex ? 'ex_off' : 'ex_on') . '"><button class="pr">' . ($ex ? 'Bu cihazı tekrar say' : 'Bu cihazı hariç tut') . '</button></form></div>';
    echo '<div class="card"><h2 style="margin-top:0">Şifre değiştir</h2><form method="post"><input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '"><input type="hidden" name="do" value="pw">'
       . field('cur', 'Mevcut şifre', 'password', 'required autocomplete="current-password"') . field('new', 'Yeni şifre (en az 12 karakter)', 'password', 'required minlength="12" autocomplete="new-password"') . field('new2', 'Yeni şifre (tekrar)', 'password', 'required autocomplete="new-password"') . '<button class="pr">Şifreyi değiştir</button></form></div>';
    adm_foot(); exit;
}
back('?s=panel');
