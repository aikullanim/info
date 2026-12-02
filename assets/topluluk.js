(function () {
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('.like');
    if (!b || b.disabled) return;
    b.disabled = true;
    var body = new URLSearchParams({ t: b.dataset.t, id: b.dataset.id });
    fetch('/topluluk/api.php', {
      method: 'POST',
      headers: { 'X-Requested-With': 'aik', 'Content-Type': 'application/x-www-form-urlencoded' },
      body: body,
      credentials: 'same-origin'
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (x) {
        if (x.ok && x.j.ok) {
          b.setAttribute('aria-pressed', x.j.liked ? 'true' : 'false');
          b.querySelector('span').textContent = x.j.likes;
          b.classList.remove('pop'); void b.offsetWidth; b.classList.add('pop');
        } else if (x.j && x.j.msg) { alert(x.j.msg); }
      })
      .catch(function () {})
      .then(function () { b.disabled = false; });
  });
})();
