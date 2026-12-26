// Panou: comportamente minime, fără dependențe.
document.addEventListener('submit', function (e) {
  var f = e.target;
  if (f.dataset.confirm && !window.confirm(f.dataset.confirm)) { e.preventDefault(); return; }
  if (f.dataset.submitted) { e.preventDefault(); return; }
  f.dataset.submitted = '1';
  setTimeout(function () { delete f.dataset.submitted; }, 4000);
});
document.addEventListener('click', function (e) {
  var t = e.target.closest('.nav-toggle');
  if (t) {
    var open = document.body.classList.toggle('nav-open');
    t.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  var add = e.target.closest('[data-add-row]');
  if (add) {
    var tpl = document.getElementById(add.dataset.addRow);
    var body = document.getElementById(add.dataset.target);
    var i = body.children.length + Date.now() % 100000;
    body.insertAdjacentHTML('beforeend', tpl.innerHTML.replace(/__i__/g, i));
  }
  var rm = e.target.closest('[data-remove-row]');
  if (rm) { rm.closest('tr, .row').remove(); }
});

// ——— Selector media: fereastră cu biblioteca, încărcată la cerere. Fără JavaScript rămâne câmpul cu numărul fișierului. ———
(function () {
  var dialog, body, current;
  function ready() {
    document.querySelectorAll('[data-picker-open],[data-picker-clear]').forEach(function (b) { if (window.HTMLDialogElement) b.hidden = false; });
  }
  function load(url) {
    body.innerHTML = '<p class="hint">Se încarcă…</p>';
    fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (r) { if (!r.ok) throw new Error(); return r.text(); })
      .then(function (html) { body.innerHTML = html; })
      .catch(function () { body.innerHTML = '<p class="error">Biblioteca nu a putut fi încărcată. Scrieți numărul fișierului în câmp.</p>'; });
  }
  function open(picker) {
    current = picker;
    if (!dialog) {
      dialog = document.createElement('dialog');
      dialog.className = 'media-dialog';
      dialog.setAttribute('aria-labelledby', 'media-dialog-title');
      dialog.innerHTML = '<header><h2 id="media-dialog-title">Alege din biblioteca media</h2><button type="button" class="btn" data-picker-close>Închide</button></header><div data-picker-body></div>';
      document.body.appendChild(dialog);
      body = dialog.querySelector('[data-picker-body]');
      dialog.addEventListener('click', function (e) {
        if (e.target.closest('[data-picker-close]')) { dialog.close(); return; }
        var page = e.target.closest('[data-picker-page]');
        if (page) { e.preventDefault(); load(page.href); return; }
        var pick = e.target.closest('[data-pick]');
        if (pick) { choose(pick); }
      });
      dialog.addEventListener('submit', function (e) {
        var f = e.target.closest('[data-picker-search]');
        if (!f) return;
        e.preventDefault(); e.stopPropagation();
        load(f.action + '?' + new URLSearchParams(new FormData(f)).toString());
      }, true);
    }
    load(picker.dataset.url);
    dialog.showModal();
  }
  function choose(btn) {
    var input = current.querySelector('[data-picker-input]');
    var label = current.querySelector('[data-picker-label]');
    if (current.hasAttribute('data-multi')) {
      var ids = input.value.split(/[\s,;]+/).filter(Boolean);
      if (ids.indexOf(btn.dataset.pick) === -1) ids.push(btn.dataset.pick);
      input.value = ids.join(', ');
      if (label) label.textContent = 'Alese: ' + ids.length + '. Puteți alege în continuare sau închide fereastra.';
      btn.style.borderColor = '#5d7a3a';
      return;
    }
    input.value = btn.dataset.pick;
    setThumb(current, btn.dataset.thumb);
    if (label) label.textContent = btn.dataset.label;
    dialog.close();
    input.focus();
  }
  function setThumb(picker, url) {
    var t = picker.querySelector('[data-picker-thumb]');
    if (!t) return;
    t.textContent = '';
    if (url) { var img = document.createElement('img'); img.src = url; img.alt = ''; t.appendChild(img); }
  }
  document.addEventListener('click', function (e) {
    var o = e.target.closest('[data-picker-open]');
    if (o) { open(o.closest('[data-picker]')); return; }
    var c = e.target.closest('[data-picker-clear]');
    if (c) {
      var p = c.closest('[data-picker]');
      p.querySelector('[data-picker-input]').value = '';
      setThumb(p, '');
      var l = p.querySelector('[data-picker-label]'); if (l) l.textContent = 'Niciun fișier ales.';
    }
    // Punct focal: clic pe imagine.
    var focal = e.target.closest('[data-focal]');
    if (focal) {
      var x = document.querySelector('[data-focal-x]'), y = document.querySelector('[data-focal-y]');
      if (!x || x.disabled) return;
      var r = focal.querySelector('img').getBoundingClientRect();
      x.value = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width)).toFixed(2);
      y.value = Math.min(1, Math.max(0, (e.clientY - r.top) / r.height)).toFixed(2);
      moveDot();
    }
  });
  function moveDot() {
    var x = document.querySelector('[data-focal-x]'), y = document.querySelector('[data-focal-y]'), d = document.querySelector('[data-focal-dot]');
    if (x && y && d) { d.style.left = (parseFloat(x.value) || 0) * 100 + '%'; d.style.top = (parseFloat(y.value) || 0) * 100 + '%'; }
  }
  document.addEventListener('input', function (e) { if (e.target.matches('[data-focal-x],[data-focal-y]')) moveDot(); });

  // ——— Import de conținut: loturile se înlănțuie singure; fără JavaScript se apasă „Continuă importul”. ———
  document.addEventListener('submit', function (e) {
    var f = e.target.closest('[data-import-run]');
    if (!f || e.defaultPrevented || !window.fetch) return;
    e.preventDefault();
    var btn = f.querySelector('button'), err = document.querySelector('[data-import-error]');
    var bar = document.querySelector('[data-import-progress]'), text = document.querySelector('[data-import-text]');
    btn.disabled = true; btn.textContent = 'Se importă…';
    (function step() {
      fetch(f.action, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(f) })
        .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.error || j.message || 'Eroare la import.'); return j; }); })
        .then(function (j) {
          if (bar) { bar.max = Math.max(1, j.totals.media + j.totals.pages); bar.value = j.media_done + j.pages_done; }
          if (text) text.textContent = j.media_done + ' din ' + j.totals.media + ' fișiere, ' + j.pages_done + ' din ' + j.totals.pages + ' pagini';
          btn.textContent = 'Se importă… ' + (j.media_done + j.pages_done) + ' / ' + (j.totals.media + j.totals.pages);
          if (j.done) { window.location.reload(); } else { step(); }
        })
        .catch(function (x) {
          btn.disabled = false; btn.textContent = 'Continuă importul';
          if (err) { err.hidden = false; err.textContent = x.message + ' Importul poate fi reluat de unde a rămas.'; }
        });
    })();
  });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
