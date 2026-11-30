{{-- Kirim isi kolom not angka ke tab /liturgia/preview-notasi.html (localStorage → event "storage" di tab itu). --}}
<script>
(function () {
  var KEY = 'lg_nk_preview';
  var SRC = 'textarea[data-nk-source]';
  var timer = null;

  function labelFor(ta) {
    var item = ta.closest('.fi-fo-repeater-item');
    var lab = item && item.querySelector('.fi-fo-repeater-item-header-label');
    return lab ? lab.textContent.replace(/\s+/g, ' ').trim() : '';
  }

  function send(ta) {
    try {
      window.localStorage.setItem(KEY, JSON.stringify({ markup: ta.value, label: labelFor(ta), t: Date.now() }));
    } catch (e) {}
  }

  document.addEventListener('input', function (e) {
    var ta = e.target;
    if (!ta || !ta.matches || !ta.matches(SRC)) return;
    clearTimeout(timer);
    timer = setTimeout(function () { send(ta); }, 120);
  }, true);

  // Pindah ke kolom not angka lain → pratinjau ikut pindah
  document.addEventListener('focusin', function (e) {
    var ta = e.target;
    if (ta && ta.matches && ta.matches(SRC)) send(ta);
  });

  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('[data-nk-open]') : null;
    if (!a) return;
    e.preventDefault();
    var field = a.closest('.fi-fo-field');
    var ta = field ? field.querySelector(SRC) : null;
    if (ta) send(ta);
    window.open(a.getAttribute('href'), 'lg-nk-preview');
  });
})();
</script>
