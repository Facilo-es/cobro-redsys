(function () {
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-cr-copy]');
    if (!btn) return;
    e.preventDefault();
    var text = btn.getAttribute('data-cr-copy');
    var done = function () {
      var note = document.getElementById(btn.getAttribute('data-cr-note'));
      if (note) note.classList.remove('hidden');
      if (window.Craft && Craft.cp) Craft.cp.displayNotice(btn.getAttribute('data-cr-done') || '');
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done, function () { fallback(text); done(); });
    } else { fallback(text); done(); }
  });
  function fallback(text) {
    var t = document.createElement('textarea');
    t.value = text; t.style.position = 'fixed'; t.style.opacity = '0';
    document.body.appendChild(t); t.select();
    try { document.execCommand('copy'); } catch (err) {}
    document.body.removeChild(t);
  }
})();
