<?php
declare(strict_types=1);
require __DIR__ . '/../_inc/bootstrap.php';

$errors = [];
$old = ['title' => '', 'body' => '', 'name' => '', 'cat' => 'genel', 'show' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'ask') {
    $old = [
        'title' => clean_line((string)($_POST['title'] ?? ''), 200),
        'body'  => clean_block((string)($_POST['body'] ?? ''), 2000),
        'name'  => clean_line((string)($_POST['name'] ?? ''), 60),
        'cat'   => (string)($_POST['cat'] ?? 'genel'),
        'show'  => !empty($_POST['show']) ? 1 : 0,
    ];
    if (!empty($_POST['website'])) { redirect('/topluluk/'); } // honeypot: pretend success
    if (!form_token_ok((string)($_POST['tok'] ?? ''))) $errors[] = 'Form süresi doldu veya çok hızlı gönderildi. Lütfen tekrar dene.';
    if (!isset(CATS[$old['cat']])) $old['cat'] = 'genel';
    if (mb_strlen($old['title']) < 10) $errors[] = 'Soru başlığı en az 10 karakter olmalı.';
    if ($old['body'] !== '' && mb_strlen($old['body']) < 10) $errors[] = 'Ayrıntı yazacaksan en az 10 karakter olsun.';
    if (too_many_links($old['title'] . ' ' . $old['body'] . ' ' . $old['name'])) $errors[] = 'Mesajda birden fazla bağlantı olamaz.';
    if (!$errors && (!rl_allow('ask:' . ip_hash(), 4, 3600) || !rl_allow('ask:all', 120, 3600))) $errors[] = 'Çok fazla soru gönderdin. Lütfen biraz sonra tekrar dene.';
    if (!$errors) {
        $status = setting('moderation', '1') === '1' ? 'pending' : 'published';
        $t = now();
        $p = db();
        $p->prepare('INSERT INTO questions (title, body, category, author_name, show_name, status, vhash, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)')
          ->execute([$old['title'], $old['body'], $old['cat'], $old['name'] !== '' ? $old['name'] : null, ($old['show'] && $old['name'] !== '') ? 1 : 0, $status, vhash(), $t, $t]);
        $id = (int)$p->lastInsertId();
        track('ask', '/topluluk/');
        if ($status === 'published') redirect(q_url(['id' => $id, 'title' => $old['title']]) . '?yeni=1');
        redirect('/topluluk/?gonderildi=1#soru-sor');
    }
}

$cat = (string)($_GET['kat'] ?? '');
if (!isset(CATS[$cat])) $cat = '';
$sort = (($_GET['sirala'] ?? '') === 'yeni') ? 'yeni' : 'populer';
$page = max(1, (int)($_GET['sayfa'] ?? 1));
$per = 15;
$where = "status='published'"; $args = [];
if ($cat !== '') { $where .= ' AND category=?'; $args[] = $cat; }
$order = $sort === 'yeni' ? 'pinned DESC, created_at DESC, id DESC' : 'pinned DESC, likes DESC, created_at DESC, id DESC';

$p = db();
$cs = $p->prepare("SELECT COUNT(*) FROM questions WHERE $where"); $cs->execute($args);
$total = (int)$cs->fetchColumn();
$pages = max(1, (int)ceil($total / $per));
$page = min($page, $pages);
$off = ($page - 1) * $per;
$st = $p->prepare("SELECT * FROM questions WHERE $where ORDER BY $order LIMIT $per OFFSET $off");
$st->execute($args);
$rows = $st->fetchAll();
$liked = liked_set('q', array_column($rows, 'id'));
track('view', '/topluluk/');

$plain = ($cat === '' && $sort === 'populer' && $page === 1);
$qs = function (array $o) use ($cat, $sort) {
    $a = array_filter(['kat' => $cat, 'sirala' => $sort === 'yeni' ? 'yeni' : '', 'sayfa' => ''], fn($v) => $v !== '');
    foreach ($o as $k => $v) { if ($v === '' || $v === null) unset($a[$k]); else $a[$k] = $v; }
    return '/topluluk/' . ($a ? '?' . http_build_query($a) : '');
};

$ld = [
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'CollectionPage', 'name' => 'ai.kullanım Topluluk', 'url' => base_url() . '/topluluk/', 'inLanguage' => 'tr-TR',
         'description' => 'İstanbul’dan Türkiye’nin AI meraklıları için soru-cevap topluluğu.',
         'isPartOf' => ['@type' => 'WebSite', 'name' => 'ai.kullanım', 'url' => base_url() . '/'],
         'contentLocation' => ['@type' => 'Place', 'name' => 'İstanbul, Türkiye']],
        ['@type' => 'BreadcrumbList', 'itemListElement' => [
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Ana sayfa', 'item' => base_url() . '/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Topluluk', 'item' => base_url() . '/topluluk/']]],
    ],
];
html_head([
    'title' => 'Topluluk: AI ve Claude skill soru-cevap | ai.kullanım',
    'desc' => 'İstanbul’dan, Türkiye’nin AI meraklıları için soru-cevap topluluğu. Claude skill, AI animasyon ve ses üzerine sorunu sor, cevapları ve beğenileri gör.',
    'canonical' => base_url() . '/topluluk/',
    'robots' => $plain ? 'index,follow,max-image-preview:large' : 'noindex,follow',
    'jsonld' => [$ld],
]);
?>
<main class="pg wide tl" id="icerik">
<nav class="crumb" aria-label="Sayfa yolu"><ol><li><a href="/">Ana sayfa</a></li><li aria-current="page">Topluluk</li></ol></nav>
<h1>ai.kullanım <em>Topluluk</em></h1>
<p class="lead">İstanbul’dan, Türkiye’nin AI meraklıları için soru-cevap alanı. Claude skill, AI animasyon ve ses üzerine sorunu sor, cevapları oku, işine yarayanı beğen.</p>
<p class="loc"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.6"/></svg>İstanbul, Türkiye</p>

<?php if (isset($_GET['gonderildi'])): ?>
<div class="flash ok" role="status">Sorun alındı, teşekkürler. İncelendikten sonra yayınlanacak.</div>
<?php endif; ?>

<details class="ask" id="soru-sor"<?= ($errors || isset($_GET['sor'])) ? ' open' : '' ?>>
<summary>Soru sor</summary>
<form method="post" action="/topluluk/#soru-sor" novalidate>
<?php if ($errors): ?><div class="flash err" role="alert"><?php foreach ($errors as $er) echo '<div>' . e($er) . '</div>'; ?></div><?php endif; ?>
<input type="hidden" name="do" value="ask">
<input type="hidden" name="tok" value="<?= e(form_token()) ?>">
<div class="hp" aria-hidden="true"><label>Bu alanı boş bırak <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
<label class="fld">Sorun
<input type="text" name="title" maxlength="200" required minlength="10" placeholder="Örn. Claude skill'i telefonuma nasıl kurarım?" value="<?= e($old['title']) ?>"></label>
<label class="fld">Ayrıntı <small>(isteğe bağlı)</small>
<textarea name="body" rows="4" maxlength="2000" placeholder="Ne denedin, nerede takıldın?"><?= e($old['body']) ?></textarea></label>
<div class="row2">
<label class="fld">Konu
<select name="cat"><?php foreach (CATS as $k => $v) echo '<option value="' . $k . '"' . ($old['cat'] === $k ? ' selected' : '') . '>' . e($v) . '</option>'; ?></select></label>
<label class="fld">Adın <small>(isteğe bağlı)</small>
<input type="text" name="name" maxlength="60" placeholder="Takma ad da olur" value="<?= e($old['name']) ?>" autocomplete="nickname"></label>
</div>
<label class="chk"><input type="checkbox" name="show" value="1"<?= $old['show'] ? ' checked' : '' ?>><span>Adım herkese açık görünsün. İşaretlemezsen sorun <b>Anonim</b> olarak yayınlanır. Adını yalnızca site yöneticisi görebilir.</span></label>
<p class="fine">Göndererek <a href="/gizlilik/">Gizlilik ve KVKK Aydınlatma Metni</a> ile <a href="/kullanim-sartlari/">Kullanım Şartları</a>'nı okuduğunu kabul edersin. Kişisel bilgi, telefon veya e-posta yazma.</p>
<button class="btn o" type="submit">Soruyu gönder</button>
</form>
</details>

<div class="bar" id="sorular">
<div class="chips" role="navigation" aria-label="Konular">
<a href="<?= e($qs(['kat' => '', 'sayfa' => ''])) ?>"<?= $cat === '' ? ' aria-current="true"' : '' ?>>Hepsi</a>
<?php foreach (CATS as $k => $v): ?><a href="<?= e($qs(['kat' => $k, 'sayfa' => ''])) ?>"<?= $cat === $k ? ' aria-current="true"' : '' ?>><?= e($v) ?></a><?php endforeach; ?>
</div>
<div class="sortb" role="navigation" aria-label="Sıralama">
<a href="<?= e($qs(['sirala' => '', 'sayfa' => ''])) ?>"<?= $sort === 'populer' ? ' aria-current="true"' : '' ?>>Popüler</a>
<a href="<?= e($qs(['sirala' => 'yeni', 'sayfa' => ''])) ?>"<?= $sort === 'yeni' ? ' aria-current="true"' : '' ?>>Yeni</a>
</div>
</div>

<?php if (!$rows): ?>
<div class="empty"><p>Henüz yayınlanmış soru yok. İlk soruyu sen sor.</p><a class="btn o" href="/topluluk/?sor=1#soru-sor">Soru sor</a></div>
<?php else: ?>
<ul class="qlist">
<?php foreach ($rows as $q): ?>
<li class="qi">
<div class="qv"><?= like_button('q', (int)$q['id'], (int)$q['likes'], isset($liked[(int)$q['id']])) ?></div>
<div class="qb">
<h2 class="qt"><a href="<?= e(q_url($q)) ?>"><?= e($q['title']) ?></a></h2>
<?php if (trim((string)$q['body']) !== ''): ?><p class="qx"><?= e(excerpt((string)$q['body'])) ?></p><?php endif; ?>
<div class="qm">
<?php if ($q['pinned']): ?><span class="pin">Sabit</span><?php endif; ?>
<span class="tag"><?= e(CATS[$q['category']] ?? 'Genel') ?></span>
<span><?= e(pub_name($q)) ?></span><span>·</span><span><?= e(tr_ago($q['created_at'])) ?></span><span>·</span>
<a href="<?= e(q_url($q)) ?>#cevaplar"><?= (int)$q['answers_count'] ?> cevap</a>
</div>
</div>
</li>
<?php endforeach; ?>
</ul>
<?php if ($pages > 1): ?>
<nav class="pager" aria-label="Sayfalar">
<?php if ($page > 1): ?><a href="<?= e($qs(['sayfa' => $page > 2 ? (string)($page - 1) : ''])) ?>" rel="prev">← Önceki</a><?php endif; ?>
<span>Sayfa <?= $page ?> / <?= $pages ?></span>
<?php if ($page < $pages): ?><a href="<?= e($qs(['sayfa' => (string)($page + 1)])) ?>" rel="next">Sonraki →</a><?php endif; ?>
</nav>
<?php endif; ?>
<?php endif; ?>
</main>
<script src="/assets/topluluk.js?v=1" defer></script>
<?php html_foot(); ?>
