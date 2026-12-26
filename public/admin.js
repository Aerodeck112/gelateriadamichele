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
