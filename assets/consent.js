(function () {
  var d = document, C = 'aik_c', V = 'aik_v';
  function gc(n) { var m = d.cookie.match(new RegExp('(?:^|; )' + n + '=([^;]*)')); return m ? m[1] : null; }
  function sc(n, v, days) { d.cookie = n + '=' + v + '; max-age=' + (days * 86400) + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : ''); }
  function rid() { var a = new Uint8Array(12); crypto.getRandomValues(a); return Array.prototype.map.call(a, function (x) { return ('0' + x.toString(16)).slice(-2); }).join(''); }

  /* Dijital ürünler bağlantıları: yönetici açana kadar gizli */
  var hs = d.createElement('style'); hs.id = 'aik-hide';
  hs.textContent = 'a[href*="dijital-urunler"]{display:none!important}';
  d.head.appendChild(hs);
  fetch('/data/flags.json', { cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : {}; })
    .then(function (f) { if (f && f.urunler === true) hs.remove(); }).catch(function () {});

  /* Banner */
  var st = d.createElement('style');
  st.textContent = '.ck{position:fixed;left:12px;right:12px;bottom:12px;z-index:200;max-width:560px;margin:0 auto;background:#0E0F14;border:1px solid rgba(255,255,255,.18);border-radius:16px;padding:16px 18px;color:#F4F5F8;font:14px/1.5 Inter,system-ui,sans-serif;box-shadow:0 12px 40px rgba(0,0,0,.6)}.ck p{margin:0 0 12px;color:#C9CCD6}.ck a{color:#FFB38F;text-decoration:underline}.ck .r{display:flex;gap:8px;flex-wrap:wrap}.ck button{font:600 14px Inter,system-ui,sans-serif;border-radius:10px;padding:10px 16px;cursor:pointer;border:1px solid rgba(255,255,255,.25);background:transparent;color:#F4F5F8}.ck button.y{background:#FF6B35;border-color:#FF6B35;color:#fff}';
  d.head.appendChild(st);
  var box;
  function close() { if (box) { box.remove(); box = null; } }
  function open() {
    if (box) return;
    box = d.createElement('div'); box.className = 'ck'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-label', 'Çerez tercihi');
    box.innerHTML = '<p>Siteyi geliştirmek için, izin verirsen, sayfa görüntülemelerini her durumda çerezsiz ve anonim sayarız. İzin verirsen anonim bir kimlik çerezi ile tekrar gelenleri daha doğru ayırt ederiz. Reddedersen site aynen çalışır. <a href="/gizlilik/#cerezler">Ayrıntılar</a></p><div class="r"><button class="y" type="button" data-a="1">Kabul et</button><button type="button" data-a="0">Reddet</button></div>';
    box.addEventListener('click', function (e) {
      var a = e.target && e.target.getAttribute && e.target.getAttribute('data-a');
      if (a === null || a === undefined) return;
      if (a === '1') { sc(C, '1', 180); sc(V, rid(), 180); } else { sc(C, '0', 180); d.cookie = V + '=; max-age=0; path=/'; }
      close();
    });
    d.body.appendChild(box);
  }
  function hit() {
    if (d.querySelector('meta[name="aik-srv"]') || gc('aik_ex') === '1') return; /* PHP sayfaları sunucuda sayılır */
        try {
      var b = new URLSearchParams({ p: location.pathname, r: d.referrer || '' });
      fetch('/topluluk/hit.php', { method: 'POST', headers: { 'X-Requested-With': 'aik' }, body: b, keepalive: true });
    } catch (e) {}
  }
  d.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-consent]');
    if (t) { e.preventDefault(); open(); }
  });
  var c = gc(C);
  if (c === null) open();
  else if (c === '1' && !gc(V)) sc(V, rid(), 180);
  hit();
})();
