/* Halaman kontrol — bisa dibuka bersamaan di komputer OBS, HP, dan tablet.
   Semua controller sinkron via websocket (state juga di-broadcast balik). */
(function () {
  var state = null;
  var rundown = null;
  var rundownMassId = null;
  // Rundown menampilkan lirik penuh per blok (default) atau cuplikan satu baris
  var fullLyrics = (function () {
    try { return localStorage.getItem('lg_full_lyrics') !== '0'; } catch (e) { return true; }
  })();

  function $(id) { return document.getElementById(id); }

  function getJSON(url, cb) {
    fetch(url, { credentials: 'same-origin' })
      .then(function (r) { return r.json(); }).then(cb)
      ['catch'](function (e) { console.error(url, e); });
  }

  function post(action, body, cb) {
    body = body || {};
    body.pin = localStorage.getItem('lg_pin') || '';
    body.operator = localStorage.getItem('lg_operator') || '';
    fetch('/api/control/' + action, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify(body)
    }).then(function (r) {
      if (r.status === 403) { alert('PIN salah — isi PIN di "Pengaturan operator".'); throw new Error('pin'); }
      return r.json();
    }).then(function (s) {
      onState(s);
      if (cb) cb(s);
    })['catch'](function () { /* sudah dilaporkan */ });
  }

  /* ---------- render ---------- */

  function renderNow() {
    if (!state) return;
    var item = rundown && rundown.items[state.item];
    $('now-header').textContent = state.quick ? (state.quick.header || 'QUICK TEXT')
      : (item ? (item.header || '') : '');
    $('now-title').textContent = state.quick ? state.quick.text.slice(0, 60)
      : (item ? (item.title || '') : '—');
    var pos = '';
    if (item) {
      pos = 'Blok ' + (state.block + 1) + '/' + item.blocks.length +
        ' · Item ' + (state.item + 1) + '/' + rundown.items.length;
    }
    if (state.mode === 'clear') pos += (pos ? ' · ' : '') + 'LAYAR CLEAR';
    if (state.paused) pos += (pos ? ' · ' : '') + 'JEDA — Next untuk tampilkan';
    $('now-pos').textContent = pos;
    $('lastby').textContent = state.updated_by ? 'oleh ' + state.updated_by : '';

    var btns = document.querySelectorAll('#modes button');
    for (var i = 0; i < btns.length; i++) {
      btns[i].className = btns[i].getAttribute('data-mode') === state.mode
        ? btns[i].className.replace(/ ?active/, '') + ' active'
        : btns[i].className.replace(/ ?active/, '');
    }
    if (document.activeElement !== $('preset')) $('preset').value = state.preset || 'scrim';
    if (document.activeElement !== $('badge')) $('badge').value = state.badge || 'accent';
    var abtns = document.querySelectorAll('#aligns button');
    for (var a = 0; a < abtns.length; a++) {
      abtns[a].className = abtns[a].getAttribute('data-align') === (state.align || 'center')
        ? 'active' : '';
    }
    var scale = state.full_scale || 100;
    $('scale-now').textContent = scale + '%';
    var sbtns = document.querySelectorAll('#scales button[data-scale]');
    for (var sc = 0; sc < sbtns.length; sc++) {
      sbtns[sc].className = +sbtns[sc].getAttribute('data-scale') === scale ? 'active' : '';
    }
    var fbg = document.querySelectorAll('#fullbgs button');
    for (var fx = 0; fx < fbg.length; fx++) {
      fbg[fx].className = fbg[fx].getAttribute('data-fullbg') === (state.full_bg || 'theme') ? 'active' : '';
    }
    var sb = state.standby || { mode: 'theme', has_image: false };
    var stb = document.querySelectorAll('#standbys button');
    for (var sx = 0; sx < stb.length; sx++) {
      var sm = stb[sx].getAttribute('data-standby');
      stb[sx].className = sm === sb.mode ? 'active' : '';
      if (sm === 'image') {
        stb[sx].disabled = !sb.has_image;
        stb[sx].textContent = sb.has_image ? 'Foto' : 'Foto (belum diupload)';
      }
    }
    if (state.theme && document.activeElement !== $('theme')) $('theme').value = state.theme.id;
    if (document.activeElement !== $('mass') && state.mass_id) $('mass').value = state.mass_id;
  }

  function renderRundown() {
    var box = $('rundown');
    if (!rundown) { box.innerHTML = '<div class="muted">Pilih misa dulu.</div>'; return; }
    box.innerHTML = '';
    for (var i = 0; i < rundown.items.length; i++) {
      (function (i) {
        var it = rundown.items[i];
        var div = document.createElement('div');
        div.className = 'item' + (state && state.item === i && !state.quick ? ' active' : '');
        var html = '<div class="h">' + (i + 1) + ' · ' + esc(it.header || '—') + '</div>';
        if (it.title) html += '<div class="t">' + esc(it.title) + '</div>';
        div.innerHTML = html;

        // Lirik penuh: blok tunggal pun ditampilkan (kecuali item judul saja)
        if (it.blocks.length > 1 || (fullLyrics && it.blocks.length === 1 && !it.title_only)) {
          var chips = document.createElement('div');
          chips.className = 'chips' + (fullLyrics ? ' full' : '');
          for (var b = 0; b < it.blocks.length; b++) {
            (function (b) {
              var chip = document.createElement('button');
              chip.className = 'chip' + (state && state.item === i && state.block === b && !state.quick ? ' active' : '');
              if (fullLyrics) chip.innerHTML = blockFull(it.blocks[b], b);
              else chip.textContent = (b + 1) + ' · ' + blockPreview(it.blocks[b]);
              chip.onclick = function (e) {
                e.stopPropagation();
                post('goto', { item: i, block: b });
              };
              chips.appendChild(chip);
            })(b);
          }
          div.appendChild(chips);
        }

        div.onclick = function () { post('goto', { item: i, block: 0 }); };
        box.appendChild(div);
      })(i);
    }
    scrollToActive();
  }

  /* Gulir daftar ke blok yang sedang tayang — hanya saat posisinya berubah,
     agar tidak melawan operator yang sedang menggulir untuk melihat lagu lain. */
  var lastActiveKey = '';
  function scrollToActive() {
    if (!state || state.quick) return;
    var key = state.mass_id + ':' + state.item + ':' + state.block;
    if (key === lastActiveKey) return;
    lastActiveKey = key;
    var box = $('rundown');
    var el = box.querySelector('.chip.active') || box.querySelector('.item.active');
    if (!el) return;
    var top = el.offsetTop - box.offsetTop;
    if (top < box.scrollTop || top + el.offsetHeight > box.scrollTop + box.clientHeight) {
      box.scrollTop = Math.max(0, top - 60);
    }
  }

  /* Isi blok lengkap untuk mode "lirik penuh": label, lalu semua baris.
     Not angka ditampilkan sebagai lirik dari baris syl. */
  function blockFull(b, index) {
    var html = '<span class="cn">' + (index + 1) + '</span>';
    if (b.label) html += '<span class="cl">' + esc(b.label) + '</span>';
    var lines = [];
    if (b.type === 'img') {
      lines.push('<span class="cue">[GAMBAR — full layar]</span>');
    } else if (b.type === 'not') {
      for (var i = 0; i < (b.lines || []).length; i++) {
        var syl = String(b.lines[i].syl || '')
          .replace(/\|+/g, ' ')
          .replace(/(^|\s)_(?=\s|$)/g, ' ')
          .replace(/(\S)- +/g, '$1')
          .replace(/\s+/g, ' ')
          .trim();
        lines.push((i === 0 ? '♪ ' : '') + esc(syl || 'not angka'));
      }
    } else {
      var raw = String(b.text || '').split('\n');
      for (var j = 0; j < raw.length; j++) {
        lines.push(/^\(.*\)$/.test(raw[j]) ? '<span class="cue">' + esc(raw[j]) + '</span>' : esc(raw[j]));
      }
    }
    return html + '<span class="ct">' + lines.join('\n') + '</span>';
  }

  /* Cuplikan isi blok untuk tombol loncat: label (Refren/Ayat 1),
     lirik dari suku kata not angka, atau awal teksnya. */
  function blockPreview(b) {
    var prefix = b.label ? b.label + ' — ' : '';
    var t = '';
    if (b.type === 'img') {
      return prefix + '[GAMBAR — full layar]';
    }
    if (b.type === 'not') {
      if (b.lines && b.lines[0]) {
        t = String(b.lines[0].syl || '')
          .replace(/_/g, ' ')
          .replace(/(\S)- +/g, '$1')
          .replace(/\s+/g, ' ')
          .trim();
      }
      t = '♪ ' + (t || 'not angka');
    } else {
      t = String(b.text || '').replace(/\s+/g, ' ').trim();
    }
    var s = prefix + t;
    return s.length > 46 ? s.slice(0, 45) + '…' : s;
  }

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  }

  function render() { renderNow(); renderRundown(); }

  /* ---------- state ---------- */

  function onState(s) {
    state = s;
    if (s.mass_id && s.mass_id !== rundownMassId) {
      getJSON('/api/rundown/' + s.mass_id, function (rd) {
        rundown = rd; rundownMassId = s.mass_id; render();
      });
    } else {
      if (!s.mass_id) { rundown = null; rundownMassId = null; }
      render();
    }
  }

  function refresh() { getJSON('/api/state', onState); }

  /* ---------- init ---------- */

  function loadMasses() {
    getJSON('/api/masses', function (list) {
      var sel = $('mass');
      sel.innerHTML = '<option value="">— pilih misa —</option>';
      for (var i = 0; i < list.length; i++) {
        var m = list[i];
        var o = document.createElement('option');
        o.value = m.id;
        o.textContent = (m.is_template ? '[TEMPLATE] ' : '') + m.title +
          (m.celebrated_at ? ' · ' + m.celebrated_at : '');
        sel.appendChild(o);
      }
      if (state && state.mass_id) sel.value = state.mass_id;
    });
  }

  function loadThemes() {
    getJSON('/api/themes', function (list) {
      var sel = $('theme');
      sel.innerHTML = '<option value="">(ikut misa)</option>';
      for (var i = 0; i < list.length; i++) {
        var o = document.createElement('option');
        o.value = list[i].id;
        o.textContent = list[i].name;
        sel.appendChild(o);
      }
      if (state && state.theme) sel.value = state.theme.id;
    });
  }

  $('mass').onchange = function () { post('mass', { mass_id: this.value || 0 }); };
  $('next').onclick = function () { post('next'); };
  $('prev').onclick = function () { post('prev'); };
  $('preset').onchange = function () { post('preset', { preset: this.value }); };
  $('badge').onchange = function () { post('badge', { badge: this.value }); };
  var alignBtns = document.querySelectorAll('#aligns button');
  for (var ai = 0; ai < alignBtns.length; ai++) {
    alignBtns[ai].onclick = function () {
      post('align', { align: this.getAttribute('data-align') });
    };
  }
  $('theme').onchange = function () { post('theme', { theme_id: this.value || 0 }); };
  // Ukuran teks output full: preset 100/150/200% atau langkah ±10% (batas 50–300%)
  var scaleBtns = document.querySelectorAll('#scales button');
  for (var si = 0; si < scaleBtns.length; si++) {
    scaleBtns[si].onclick = function () {
      var cur = (state && state.full_scale) || 100;
      var preset = this.getAttribute('data-scale');
      var next = preset ? +preset : cur + (+this.getAttribute('data-step'));
      post('scale', { scale: Math.max(50, Math.min(300, next)) });
    };
  }
  // Tombol lirik penuh / ringkas (diingat per perangkat)
  function syncLyricsToggle() { $('lyrics-toggle').textContent = fullLyrics ? 'Lirik: penuh' : 'Lirik: ringkas'; }
  syncLyricsToggle();
  $('lyrics-toggle').onclick = function (e) {
    e.preventDefault();
    fullLyrics = !fullLyrics;
    try { localStorage.setItem('lg_full_lyrics', fullLyrics ? '1' : '0'); } catch (err) { /* abaikan */ }
    syncLyricsToggle();
    lastActiveKey = '';
    renderRundown();
  };

  // Background output full saat tayang: tema / hitam polos (tanpa judul misa)
  var fullBgBtns = document.querySelectorAll('#fullbgs button');
  for (var fbi = 0; fbi < fullBgBtns.length; fbi++) {
    fullBgBtns[fbi].onclick = function () {
      post('fullbg', { fullbg: this.getAttribute('data-fullbg') });
    };
  }

  // Layar standby output full: background tema / hitam polos / foto
  var standbyBtns = document.querySelectorAll('#standbys button');
  for (var sbi = 0; sbi < standbyBtns.length; sbi++) {
    standbyBtns[sbi].onclick = function () {
      post('standby', { standby: this.getAttribute('data-standby') });
    };
  }

  var modeBtns = document.querySelectorAll('#modes button');
  for (var i = 0; i < modeBtns.length; i++) {
    modeBtns[i].onclick = function () {
      var m = this.getAttribute('data-mode');
      post(m === 'clear' ? 'clear' : 'mode', { mode: m });
    };
  }

  $('q-show').onclick = function () {
    var text = $('q-text').value.trim();
    if (!text) return;
    post('quick', { header: $('q-header').value.trim(), text: text, target: $('q-target').value });
  };

  var opInput = $('operator'), pinInput = $('pin');
  opInput.value = localStorage.getItem('lg_operator') || '';
  pinInput.value = localStorage.getItem('lg_pin') || '';
  opInput.onchange = function () { localStorage.setItem('lg_operator', this.value); };
  pinInput.onchange = function () { localStorage.setItem('lg_pin', this.value); };

  // Keyboard: panah / spasi untuk operator di komputer
  document.addEventListener('keydown', function (e) {
    var tag = (e.target.tagName || '').toLowerCase();
    if (tag === 'input' || tag === 'textarea' || tag === 'select') return;
    if (e.key === 'Tab') { e.preventDefault(); post(e.shiftKey ? 'prev' : 'next'); return; }
    if (e.key === 'ArrowRight' || e.key === ' ' || e.key === 'PageDown') { e.preventDefault(); post('next'); }
    if (e.key === 'ArrowLeft' || e.key === 'PageUp') { e.preventDefault(); post('prev'); }
  });

  var sock = new LiturgiaSocket({ key: window.__CLIENT.key, port: window.__CLIENT.port });
  sock.on('state.updated', onState);
  sock.on('_connected', function () { $('conn').className = 'dot on'; refresh(); });
  sock.on('_disconnected', function () { $('conn').className = 'dot'; });

  refresh();
  loadMasses();
  loadThemes();
  setInterval(refresh, 30000);
})();
