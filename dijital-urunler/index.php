<?php
declare(strict_types=1);
require __DIR__ . '/../_inc/bootstrap.php';

if (setting('urunler_acik', '0') !== '1') {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Sayfa bulunamadı</title><p style="font-family:sans-serif;padding:40px">Bu sayfa şu an yayında değil. <a href="/">Ana sayfaya dön</a></p>';
    exit;
}

$data = json_decode((string)@file_get_contents(ROOT . '/data/urunler.json'), true);
$products = [];
foreach ((array)($data['urunler'] ?? []) as $x) {
    if (!is_array($x) || empty($x['ad'])) continue;
    $link = (string)($x['link'] ?? '');
    if ($link !== '' && !preg_match('~^https://~i', $link)) $link = '';
    $products[] = [
        'ad' => (string)$x['ad'], 'aciklama' => (string)($x['aciklama'] ?? ''), 'kategori' => (string)($x['kategori'] ?? ''),
        'fiyat' => (string)($x['fiyat'] ?? ''), 'fiyat_tl' => isset($x['fiyat_tl']) ? (float)$x['fiyat_tl'] : null,
        'link' => $link, 'gorsel' => preg_match('~^/[A-Za-z0-9_./-]+$~', (string)($x['gorsel'] ?? '')) ? (string)$x['gorsel'] : '',
    ];
}
$has = count($products) > 0;
track('view', '/dijital-urunler/');

$ld = [['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Ana sayfa', 'item' => base_url() . '/'],
    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Dijital ürünler', 'item' => base_url() . '/dijital-urunler/']]]];
if ($has) {
    foreach ($products as $x) {
        $pr = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $x['ad'], 'description' => $x['aciklama'], 'brand' => ['@type' => 'Brand', 'name' => 'ai.kullanım']];
        if ($x['gorsel']) $pr['image'] = base_url() . $x['gorsel'];
        if ($x['fiyat_tl'] !== null && $x['link']) $pr['offers'] = ['@type' => 'Offer', 'price' => number_format($x['fiyat_tl'], 2, '.', ''), 'priceCurrency' => 'TRY', 'url' => $x['link'], 'availability' => 'https://schema.org/InStock'];
        $ld[] = $pr;
    }
}
html_head([
    'cur' => 'dijital-urunler',
    'title' => 'Dijital ürünler | ai.kullanım',
    'desc' => $has ? 'ai.kullanım dijital ürünleri: AI için hazır prompt paketleri, şablonlar ve rehberler.' : 'ai.kullanım dijital ürünleri çok yakında burada. Yeni ürünlerden haberdar olmak için kanallarımıza abone ol.',
    'canonical' => base_url() . '/dijital-urunler/',
    'robots' => $has ? 'index,follow,max-image-preview:large' : 'noindex,follow',
    'jsonld' => $ld,
]);
?>
<main class="pg wide" id="icerik">
<nav class="crumb" aria-label="Sayfa yolu"><ol><li><a href="/">Ana sayfa</a></li><li aria-current="page">Dijital ürünler</li></ol></nav>
<h1>Dijital <em>ürünler</em></h1>
<?php if (!$has): ?>
<p class="lead">Dijital ürünlerimiz çok yakında burada olacak.</p>
<div class="soon">
<span class="soon-b"><i></i>ÇOK YAKINDA</span>
<h2>Ürünleri hazırlıyoruz</h2>
<p>Yeni dijital ürünler eklendiğinde bu sayfada listeleyeceğiz. Ücretsiz kitler yayında kalmaya devam ediyor. Haberdar olmak için kanallarımıza abone ol, ne görmek istediğini de toplulukta bize yaz.</p>
<div class="row"><a class="btn yt" href="https://www.youtube.com/@ai.kullanim?sub_confirmation=1" target="_blank" rel="noopener">YouTube'da abone ol</a><a class="btn o" href="/topluluk/?sor=1#soru-sor">Ne istediğini yaz</a><a class="btn g" href="/#kitler">Ücretsiz kitlere git</a></div>
</div>
<?php else: ?>
<p class="lead">AI için hazır prompt paketleri, şablonlar ve rehberler.</p>
<div class="rc-grid">
<?php foreach ($products as $x): ?>
<article class="rc pc">
<?php if ($x['gorsel']): ?><img src="<?= e($x['gorsel']) ?>" alt="<?= e($x['ad']) ?>" loading="lazy" width="640" height="360"><?php endif; ?>
<?php if ($x['kategori'] !== ''): ?><small><?= e($x['kategori']) ?></small><?php endif; ?>
<h2><?= e($x['ad']) ?></h2>
<p><?= e($x['aciklama']) ?></p>
<?php if ($x['fiyat'] !== ''): ?><p class="price"><?= e($x['fiyat']) ?></p><?php endif; ?>
<?php if ($x['link'] !== ''): ?><a class="btn o sm" href="<?= e($x['link']) ?>" target="_blank" rel="noopener">İncele</a><?php endif; ?>
</article>
<?php endforeach; ?>
</div>
<p class="muted">Ödeme, ürünü satın aldığın platformun güvenli sayfasında yapılır. Ödeme bilgilerini bu sitede girmezsin.</p>
<?php endif; ?>
</main>
<?php html_foot(); ?>
