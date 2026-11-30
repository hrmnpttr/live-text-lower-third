/* Renderer not angka (notasi angka liturgi) — CSS murni, ES5.
   Sintaks markup:
     1-7   not, 0 istirahat        .    titik durasi
     1'    titik atas (oktaf naik) 1,   titik bawah (oktaf turun)
     4/    kres, naik ½ (angka dicoret /)   7\  mol, turun ½ (dicoret \)
     [43]      garis atas (beam), satu suku kata untuk 4 dan 3 (tanpa spasi)
     [4 3]     garis atas menyambung, tiap not suku kata sendiri (pakai spasi)
     [[2127,]] garis dobel
     [1 [. 1]] bersarang: garis tunggal di atas semua, dobel hanya di ". 1"
     (x)   lengkung/slur di bawah kolom
     |     garis birama            ||   selesai
     _     (di baris syl) tanpa suku kata
   Baris "not:" berpasangan dengan "syl:"; satu kolom (dipisah spasi) = satu
   suku kata. Kolom titik "." saja tidak butuh suku kata ("_" di syl boleh).
   Di syl boleh [ ] untuk grup, dipasangkan ke grup [ ] di baris not:
   not [5 4] + syl [da-] = "da-" untuk 5 dan 4 (melisma);
   not [61] + syl [sih- an] = tiap angka satu suku kata. Kurung syl tidak tampil. */
(function () {
  function isSpace(c) {
    return c === ' ' || c === '\t' || c === '\n' || c === '\r' || c === '\f' || c === '\v' || c === ' ';
  }

  /* Hasil: daftar kolom { notes, ids, level, slur, dotOnly } dan birama { bar }.
     ids = id grup kurung yang membungkus kolom, dari luar ke dalam;
     level = jumlah garis beam di atas kolom. */
  function parseTokens(notLine) {
    var s = String(notLine || '');
    var tokens = [];
    var stack = [];
    var nextId = 1;
    var slurDepth = 0;
    var pendingSlur = false;
    var cur = null;

    function endCol() {
      if (!cur) return;
      var dotOnly = true;
      for (var k = 0; k < cur.notes.length; k++) {
        if (cur.notes[k].d !== '.') { dotOnly = false; break; }
      }
      cur.dotOnly = dotOnly;
      tokens.push(cur);
      cur = null;
    }

    function lastCol() {
      if (cur) return cur;
      var t = tokens.length ? tokens[tokens.length - 1] : null;
      return t && !t.bar ? t : null;
    }

    for (var i = 0; i < s.length; i++) {
      var c = s.charAt(i);

      if (isSpace(c)) { endCol(); continue; }

      if (c === '|') {
        endCol();
        var dbl = s.charAt(i + 1) === '|';
        if (dbl) i++;
        tokens.push({ bar: dbl ? 2 : 1 });
        continue;
      }

      if (c === '[') { endCol(); stack.push(nextId++); continue; }
      if (c === ']') { endCol(); if (stack.length) stack.pop(); continue; }

      if (c === '(') {
        slurDepth++;
        if (cur) cur.slur = true; else pendingSlur = true;
        continue;
      }
      if (c === ')') {
        if (slurDepth) slurDepth--;
        var lc = lastCol();
        if (lc) lc.slur = true;
        continue;
      }

      if ((c >= '0' && c <= '9') || c === '.') {
        if (!cur) {
          cur = { notes: [], ids: stack.slice(), level: stack.length, slur: slurDepth > 0 || pendingSlur };
          pendingSlur = false;
        }
        cur.notes.push({ d: c, oct: 0 });
        continue;
      }

      if (c === "'" && cur) cur.notes[cur.notes.length - 1].oct++;
      else if (c === ',' && cur) cur.notes[cur.notes.length - 1].oct--;
      else if (c === '/' && cur) cur.notes[cur.notes.length - 1].acc = 1;
      else if (c === '\\' && cur) cur.notes[cur.notes.length - 1].acc = -1;
    }
    endCol();
    return tokens;
  }

  function el(tag, cls, parent) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (parent) parent.appendChild(e);
    return e;
  }

  /* Garis beam ke-k menyambung ke kolom tetangga bila keduanya di grup kurung yang sama. */
  function joined(a, b, k) {
    return !!(a && b && !a.bar && !b.bar && a.level >= k && b.level >= k && a.ids[k - 1] === b.ids[k - 1]);
  }

  /* Baris syl -> [{ s, g, first, size }]. Kurung [ ] di syl menandai grup suku kata
     (g = id grup, 0 = tanpa grup); kurungnya sendiri tidak ditampilkan. */
  function parseSyls(sylLine) {
    var raw = String(sylLine || '').split(/\s+/);
    var out = [];
    var sizes = {};
    var depth = 0;
    var gid = 0;
    var i;
    for (i = 0; i < raw.length; i++) {
      var t = raw[i];
      if (!t || t === '|' || t === '||') continue;
      var open = 0;
      var close = 0;
      while (t.charAt(0) === '[') { open++; t = t.slice(1); }
      while (t.length && t.charAt(t.length - 1) === ']') { close++; t = t.slice(0, -1); }
      if (open && depth === 0) gid++;
      depth += open;
      if (t !== '') {
        var g = depth > 0 ? gid : 0;
        out.push({ s: t, g: g });
        if (g) sizes[g] = (sizes[g] || 0) + 1;
      }
      depth = Math.max(0, depth - close);
    }
    for (i = 0; i < out.length; i++) {
      out[i].first = !!out[i].g && (i === 0 || out[i - 1].g !== out[i].g);
      out[i].size = out[i].g ? sizes[out[i].g] : 1;
    }
    return out;
  }

  function digitCount(tk) {
    var c = 0;
    for (var j = 0; j < tk.notes.length; j++) if (tk.notes[j].d !== '.') c++;
    return c;
  }

  /* Pasangkan kolom not dengan suku kata.
     - Suku kata biasa: satu per kolom (kolom titik saja dilewati / memakai "_").
     - Grup syl [ ... ] dipasangkan ke grup not [ ... ] yang dimulai di kolom itu:
         [da-]     di bawah [5 4]  -> "da-" di 5, 4 menyambung (melisma)
         [mai di]  di bawah [3 2]  -> satu suku kata per kolom
         [sih- an] di bawah [6,1]  -> kolom dipecah, satu suku kata per angka
       Garis beam tetap utuh karena id grupnya sama. */
  function pairColumns(tokens, syls) {
    var cols = [];
    var si = 0;
    var i = 0;
    var missing = 0;
    while (i < tokens.length) {
      var tk = tokens[i];
      var sy = syls[si];

      if (tk.bar) { cols.push({ tk: tk, s: '' }); i++; continue; }

      if (tk.dotOnly) {
        // Titik durasi: pakai "_" bila ditulis (format lama), selain itu lewati
        if (sy && sy.s === '_' && !sy.g) si++;
        cols.push({ tk: tk, s: '' });
        i++;
        continue;
      }

      if (!sy || !sy.first) {
        cols.push({ tk: tk, s: sy ? sy.s : '' });
        if (sy) si++; else missing++;
        i++;
        continue;
      }

      // Grup syl: kumpulkan kolom grup not (dari kolom ini sampai grupnya selesai)
      var end = i;
      while (tk.level && end + 1 < tokens.length) {
        var nx = tokens[end + 1];
        if (nx.bar || !nx.level || nx.ids[0] !== tk.ids[0]) break;
        end++;
      }
      var group = syls.slice(si, si + sy.size);
      si += sy.size;

      var noteCols = 0;
      var digits = 0;
      for (var a = i; a <= end; a++) {
        if (!tokens[a].dotOnly) { noteCols++; digits += digitCount(tokens[a]); }
      }
      var split = group.length !== noteCols && group.length === digits;
      var gi = 0;

      for (a = i; a <= end; a++) {
        var t = tokens[a];
        if (t.dotOnly) { cols.push({ tk: t, s: '' }); continue; }
        if (split && digitCount(t) > 1) {
          for (var j = 0; j < t.notes.length; j++) {
            var isDot = t.notes[j].d === '.';
            cols.push({
              tk: { notes: [t.notes[j]], ids: t.ids, level: t.level, slur: t.slur, dotOnly: isDot },
              s: isDot ? '' : (group[gi] ? group[gi++].s : '')
            });
          }
          continue;
        }
        cols.push({ tk: t, s: group[gi] ? group[gi++].s : '' });
      }
      i = end + 1;
    }
    cols.missing = missing;                          // not yang kehabisan suku kata
    cols.extra = Math.max(0, syls.length - si);      // suku kata sisa tanpa not
    return cols;
  }

  /* Cek cepat satu pasang baris: { missing, extra } — dipakai pratinjau admin. */
  function checkLine(notLine, sylLine) {
    var cols = pairColumns(parseTokens(notLine), parseSyls(sylLine));
    return { missing: cols.missing, extra: cols.extra };
  }

  /* Markup lengkap -> blok [{ lines: [{ not, syl }] }], sama dengan
     MassItem::compileNotation(): baris kosong memisahkan blok (satu layar). */
  function parseMarkup(markup) {
    var text = String(markup || '').replace(/\r\n/g, '\n').replace(/^\s+|\s+$/g, '');
    if (!text) return [];
    var chunks = text.split(/\n\s*\n/);
    var blocks = [];
    for (var c = 0; c < chunks.length; c++) {
      var rows = chunks[c].split('\n');
      var lines = [];
      var pending = null;
      for (var r = 0; r < rows.length; r++) {
        var row = rows[r].replace(/^\s+|\s+$/g, '');
        if (row.indexOf('not:') === 0) {
          if (pending !== null) lines.push({ not: pending, syl: '' });
          pending = row.slice(4).replace(/^\s+|\s+$/g, '');
        } else if (row.indexOf('syl:') === 0) {
          lines.push({ not: pending === null ? '' : pending, syl: row.slice(4).replace(/^\s+|\s+$/g, '') });
          pending = null;
        }
      }
      if (pending !== null) lines.push({ not: pending, syl: '' });
      if (lines.length) blocks.push({ lines: lines });
    }
    return blocks;
  }

  function renderLine(notLine, sylLine) {
    var cols = pairColumns(parseTokens(notLine), parseSyls(sylLine));
    var line = el('div', 'nk-line');
    var i, k, tk;

    // Semua kolom bergaris memesan jumlah garis yang sama (terdalam di baris ini),
    // jadi garis tunggal sejajar dengan garis atas grup dobel — seperti partitur cetak
    var depth = 0;
    for (i = 0; i < cols.length; i++) {
      if (!cols[i].tk.bar && cols[i].tk.level > depth) depth = cols[i].tk.level;
    }

    for (i = 0; i < cols.length; i++) {
      tk = cols[i].tk;

      if (tk.bar) {
        var bc = el('span', 'nk-col', line);
        var bl = el('span', 'nk-bars', bc);
        el('span', 'nk-bar', bl);
        if (tk.bar === 2) el('span', 'nk-bar', bl);
        el('span', 'nk-slurspace', bc);
        el('span', 'nk-syl', bc).innerHTML = '&nbsp;';
        continue;
      }

      var col = el('span', 'nk-col', line);
      var row = el('span', 'nk-row', col);
      var fl = el('span', 'nk-fill nk-fl', row);
      var mid = el('span', 'nk-mid', row);
      var fr = el('span', 'nk-fill nk-fr', row);
      var slots = tk.level ? depth : 0;
      var prev = i > 0 ? cols[i - 1].tk : null;
      var next = i + 1 < cols.length ? cols[i + 1].tk : null;

      for (k = 1; k <= slots; k++) {
        var on = k <= tk.level;
        el('span', 'nk-ln' + (on && joined(prev, tk, k) ? ' on' : ''), fl);
        el('span', 'nk-ln' + (on ? ' on' : ''), mid);
        el('span', 'nk-ln' + (on && joined(tk, next, k) ? ' on' : ''), fr);
      }

      var grp = el('span', 'nk-grp', mid);
      for (var j = 0; j < tk.notes.length; j++) {
        var n = tk.notes[j];
        var nw = el('span', 'nk-note', grp);
        el('span', 'nk-dot' + (n.oct > 0 ? ' on' : ''), nw);
        var dg = el('span', 'nk-digit', nw);
        dg.textContent = n.d;
        if (n.acc) el('span', 'nk-acc' + (n.acc < 0 ? ' down' : ''), dg); // coretan kres / mol
        el('span', 'nk-dot' + (n.oct < 0 ? ' on' : ''), nw);
      }

      // Lengkung di bawah not (bukan selebar suku kata)
      el('span', 'nk-slurspace' + (tk.slur ? ' nk-slur' : ''), mid);

      var s = cols[i].s;
      var sylEl = el('span', 'nk-syl', col);
      if (s === '_' || s === '') sylEl.innerHTML = '&nbsp;';
      else sylEl.textContent = s;
    }
    return line;
  }

  function renderBlock(lines) {
    var wrap = document.createElement('div');
    wrap.className = 'nk-block';
    for (var i = 0; i < lines.length; i++) {
      wrap.appendChild(renderLine(lines[i].not, lines[i].syl));
    }
    return wrap;
  }

  var api = {
    parseTokens: parseTokens,
    parseSyls: parseSyls,
    parseMarkup: parseMarkup,
    checkLine: checkLine,
    renderLine: renderLine,
    renderBlock: renderBlock
  };

  if (typeof window !== 'undefined') window.NotAngka = api;
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
})();
