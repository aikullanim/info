<?php
declare(strict_types=1);
require __DIR__ . '/../_inc/bootstrap.php';

$id = (int)($_GET['id'] ?? 0);
$p = db();
$s = $p->prepare("SELECT * FROM questions WHERE id=? AND status='published'");
$s->execute([$id]);
$q = $s->fetch();
if (!$q) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Soru bulunamadı</title><p style="font-family:sans-serif;padding:40px">Bu soru bulunamadı veya henüz yayında değil. <a href="/topluluk/">Topluluğa dön</a></p>';
    exit;
}
$canon = q_url($q, true);
// normalize slug
$want = parse_url(q_url($q), PHP_URL_PATH);
$cur = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if ($cur !== null && $cur !== $want && str_starts_with((string)$cur, '/topluluk/soru/')) { redirect($want); }

$errors = [];
$old = ['body' => '', 'name' => '', 'show' => 0];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'answer') {
    $old = ['body' => clean_block((string)($_POST['body'] ?? ''), 2000), 'name' => clean_line((string)($_POST['name'] ?? ''), 60), 'show' => !empty($_POST['show']) ? 1 : 0];
    if (!empty($_POST['website'])) redirect($want);
    if (!form_token_ok((string)($_POST['tok'] ?? ''))) $errors[] = 'Form süresi doldu veya çok hızlı gönderildi. Lütfen tekrar dene.';
    if (mb_strlen($old['body']) < 5) $errors[] = 'Cevap en az 5 karakter olmalı.';
    if (too_many_links($old['body'] . ' ' . $old['name'])) $errors[] = 'Mesajda birden fazla bağlantı olamaz.';
    if (!$errors && (!rl_allow('ans:' . ip_hash(), 10, 3600) || !rl_allow('ans:all', 300, 3600))) $errors[] = 'Çok fazla cevap gönderdin. Lütfen biraz sonra tekrar dene.';
    if (!$errors) {
        $status = setting('moderation', '1') === '1' ? 'pending' : 'published';
        $p->prepare('INSERT INTO answers (question_id, body, author_name, show_name, is_admin, status, vhash, created_at) VALUES (?,?,?,?,0,?,?,?)')
          ->execute([$id, $old['body'], $old['name'] !== '' ? $old['name'] : null, ($old['show'] && $old['name'] !== '') ? 1 : 0, $status, vhash(), now()]);
        track('answer', $want);
        if ($status === 'published') { refresh_counts('q', $id); redirect($want . '?cevaplandi=1#cevaplar'); }
        redirect($want . '?bekliyor=1#cevaplar');
    }
}

$as = $p->prepare("SELECT * FROM answers WHERE question_id=? AND status='published' ORDER BY is_admin DESC, likes DESC, created_at ASC");
$as->execute([$id]);
$answers = $as->fetchAll();
$likedQ = liked_set('q', [$id]);
$likedA = liked_set('a', array_column($answers, 'id'));

if (!is_bot()) {
    $p->prepare('UPDATE questions SET views = views + 1 WHERE id = ?')->execute([$id]);
}
track('view', $want);

$rel = $p->prepare("SELECT id, title, answers_count FROM questions WHERE status='published' AND category=? AND id<>? ORDER BY likes DESC, created_at DESC LIMIT 5");
$rel->execute([$q['category'], $id]);
$related = $rel->fetchAll();

$ld = [['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Ana sayfa', 'item' => base_url() . '/'],
    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Topluluk', 'item' => base_url() . '/topluluk/'],
    ['@type' => 'ListItem', 'position' => 3, 'name' => $q['title'], 'item' => $canon]]]];
$indexable = count($answers) > 0;
if ($indexable) {
    $mk = function (array $a) use ($canon) {
        return ['@type' => 'Answer', 'text' => $a['body'], 'dateCreated' => date('c', strtotime($a['created_at'])), 'upvoteCount' => (int)$a['likes'],
                'url' => $canon . '#cevap-' . $a['id'], 'author' => ['@type' => !empty($a['is_admin']) ? 'Organization' : 'Person', 'name' => pub_name($a)]];
    };
    $admin = array_values(array_filter($answers, fn($a) => !empty($a['is_admin'])));
    $others = array_values(array_filter($answers, fn($a) => empty($a['is_admin'])));
    $qa = ['@type' => 'Question', 'name' => $q['title'], 'text' => trim((string)$q['body']) !== '' ? $q['body'] : $q['title'],
           'answerCount' => count($answers), 'upvoteCount' => (int)$q['likes'], 'dateCreated' => date('c', strtotime($q['created_at'])),
           'author' => ['@type' => 'Person', 'name' => pub_name($q)]];
    if ($admin) { $qa['acceptedAnswer'] = $mk($admin[0]); $rest = array_merge(array_slice($admin, 1), $others); }
    else { $rest = $others; }
    if ($rest) $qa['suggestedAnswer'] = array_map($mk, $rest);
    $ld[] = ['@context' => 'https://schema.org', '@type' => 'QAPage', 'mainEntity' => $qa, 'inLanguage' => 'tr-TR'];
}
html_head([
    'title' => mb_substr($q['title'], 0, 70) . ' | ai.kullanım Topluluk',
    'desc' => excerpt(trim((string)$q['body']) !== '' ? (string)$q['body'] : $q['title'] . ' sorusuna topluluk cevapları.', 155),
    'canonical' => $canon,
    'robots' => $indexable ? 'index,follow,max-image-preview:large' : 'noindex,follow',
    'jsonld' => $ld,
]);
?>
<main class="pg tl" id="icerik">
<nav class="crumb" aria-label="Sayfa yolu"><ol><li><a href="/">Ana sayfa</a></li><li><a href="/topluluk/">Topluluk</a></li><li aria-current="page">Soru</li></ol></nav>
<?php if (isset($_GET['yeni'])): ?><div class="flash ok" role="status">Sorun yayınlandı. Teşekkürler!</div><?php endif; ?>
<?php if (isset($_GET['cevaplandi'])): ?><div class="flash ok" role="status">Cevabın yayınlandı. Teşekkürler!</div><?php endif; ?>
<?php if (isset($_GET['bekliyor'])): ?><div class="flash ok" role="status">Cevabın alındı. İncelendikten sonra yayınlanacak.</div><?php endif; ?>
<article class="qd">
<div class="qd-h"><div class="qv"><?= like_button('q', $id, (int)$q['likes'], isset($likedQ[$id])) ?></div>
<div><h1><?= e($q['title']) ?></h1>
<div class="qm"><span class="tag"><?= e(CATS[$q['category']] ?? 'Genel') ?></span><span><?= e(pub_name($q)) ?></span><span>·</span><time datetime="<?= e(date('c', strtotime($q['created_at']))) ?>"><?= e(tr_ago($q['created_at'])) ?></time><span>·</span><span><?= (int)$q['views'] ?> görüntülenme</span></div></div></div>
<?php if (trim((string)$q['body']) !== ''): ?><div class="qd-b"><?= text_html((string)$q['body']) ?></div><?php endif; ?>
</article>

<section id="cevaplar" aria-labelledby="ch">
<h2 id="ch"><?= count($answers) ?> cevap</h2>
<?php if (!$answers): ?><p class="muted">Henüz cevap yok. Bildiğin bir şey varsa ilk cevabı sen yaz.</p><?php endif; ?>
<?php foreach ($answers as $a): ?>
<div class="ans<?= $a['is_admin'] ? ' adm' : '' ?>" id="cevap-<?= (int)$a['id'] ?>">
<div class="qv"><?= like_button('a', (int)$a['id'], (int)$a['likes'], isset($likedA[(int)$a['id']])) ?></div>
<div class="ab"><div class="qm"><?php if ($a['is_admin']): ?><span class="pin">Yönetici cevabı</span><?php endif; ?><strong><?= e(pub_name($a)) ?></strong><span>·</span><span><?= e(tr_ago($a['created_at'])) ?></span></div>
<div class="qd-b"><?= text_html((string)$a['body']) ?></div></div>
</div>
<?php endforeach; ?>
</section>

<section class="ask-inline" aria-labelledby="ah">
<h2 id="ah">Cevap yaz</h2>
<form method="post" action="<?= e(q_url($q)) ?>#ah" novalidate>
<?php if ($errors): ?><div class="flash err" role="alert"><?php foreach ($errors as $er) echo '<div>' . e($er) . '</div>'; ?></div><?php endif; ?>
<input type="hidden" name="do" value="answer">
<input type="hidden" name="tok" value="<?= e(form_token()) ?>">
<div class="hp" aria-hidden="true"><label>Bu alanı boş bırak <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
<label class="fld">Cevabın<textarea name="body" rows="5" maxlength="2000" required placeholder="Bildiğini paylaş. Kişisel bilgi yazma."><?= e($old['body']) ?></textarea></label>
<label class="fld">Adın <small>(isteğe bağlı)</small><input type="text" name="name" maxlength="60" value="<?= e($old['name']) ?>" autocomplete="nickname"></label>
<label class="chk"><input type="checkbox" name="show" value="1"<?= $old['show'] ? ' checked' : '' ?>><span>Adım herkese açık görünsün. İşaretlemezsen <b>Anonim</b> olarak yayınlanır. Adını yalnızca site yöneticisi görebilir.</span></label>
<p class="fine">Göndererek <a href="/gizlilik/">Gizlilik ve KVKK Aydınlatma Metni</a> ile <a href="/kullanim-sartlari/">Kullanım Şartları</a>'nı kabul edersin.</p>
<button class="btn o" type="submit">Cevabı gönder</button>
</form>
</section>

<?php if ($related): ?>
<section class="rel"><h2>Aynı konudan sorular</h2><ul class="relist">
<?php foreach ($related as $r): ?><li><a href="<?= e(q_url($r)) ?>"><?= e($r['title']) ?></a> <span class="muted"><?= (int)$r['answers_count'] ?> cevap</span></li><?php endforeach; ?>
</ul></section>
<?php endif; ?>
<p class="back"><a href="/topluluk/">← Tüm sorulara dön</a></p>
</main>
<script src="/assets/topluluk.js?v=1" defer></script>
<?php html_foot(); ?>
