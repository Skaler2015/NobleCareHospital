/* Staff panel: menu, colours, "are you sure", new bookings, printing */
(function () {
  'use strict';
  var root = document.documentElement, body = document.body;
  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };
  var keep = function (k, v) { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { return null; } };

  // Menu on a phone
  var nav = $('#pnav'), veil = $('.veil'), from = null;
  var menu = function (on) {
    body.classList.toggle('menu-on', on); veil.hidden = !on;
    $$('.open').forEach(function (b) { b.setAttribute('aria-expanded', on); });
    if (on) $('.shut', nav).focus(); else if (from) from.focus();
  };
  if (nav) {
    $$('.open').forEach(function (b) { b.addEventListener('click', function () { from = b; menu(true); }); });
    $('.shut', nav).addEventListener('click', function () { menu(false); });
    veil.addEventListener('click', function () { menu(false); });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && body.classList.contains('menu-on')) menu(false);
      if (e.key === '/' && !/INPUT|SELECT|TEXTAREA/.test(document.activeElement.tagName)) { e.preventDefault(); $('.quick [name=q]').focus(); }
    });
  }

  var shade = $('.shade');
  if (shade) shade.addEventListener('click', function () {
    var dark = root.dataset.theme !== 'dark';
    if (dark) root.dataset.theme = 'dark'; else delete root.dataset.theme;
    keep('nch-theme', dark ? 'dark' : 'light');
  });

  // Ask before anything that cannot be taken back
  var sure = $('.sure');
  document.addEventListener('submit', function (e) {
    var f = e.target, by = e.submitter, q = by && by.dataset.confirm || f.dataset.confirm;
    if (!q || f.dataset.said) return;
    e.preventDefault();
    if (!sure || !sure.showModal) { if (window.confirm(q)) { f.dataset.said = '1'; f.requestSubmit(by); } return; }
    $('p', sure).textContent = q; sure.classList.toggle('red', !!$('.red', f) || !!(by && by.dataset.confirm)); sure.showModal(); $('.no', sure).focus();
    $('.no', sure).onclick = function () { sure.close(); };
    $('.yes', sure).onclick = function () { sure.close(); f.dataset.said = '1'; f.requestSubmit(by); };
  });
  // One press is enough: a second one while the page loads does nothing
  document.addEventListener('submit', function (e) {
    if (e.defaultPrevented || e.target.method !== 'post' || e.target.target === '_blank') return;
    if (e.target.dataset.sent) { e.preventDefault(); return; }
    e.target.dataset.sent = '1'; setTimeout(function () { delete e.target.dataset.sent; delete e.target.dataset.said; }, 6000);
  });
  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  // Appointments: small menus, a date that opens at once, and work on several at a time
  document.addEventListener('click', function (e) { $$('.more[open]').forEach(function (m) { if (!m.contains(e.target)) m.open = false; }); });
  document.addEventListener('keydown', function (e) { var m = e.key === 'Escape' && $('.more[open]'); if (m) { m.open = false; $('summary', m).focus(); } });
  $$('.more').forEach(function (m) { m.addEventListener('toggle', function () { if (!m.open) return; m.classList.remove('up'); var r = m.lastElementChild.getBoundingClientRect(); if (r.bottom > window.innerHeight - 80 && r.height < m.getBoundingClientRect().top - 80) m.classList.add('up'); }); });
  $$('[data-go]').forEach(function (i) { i.form.classList.add('js'); i.addEventListener('change', function () { if (i.value && i.value > '2000') i.form.requestSubmit(); }); });
  $$('.topline .tabs [aria-current], .cal .days [aria-current], .drs [aria-current]').forEach(function (a) { for (var b = a.parentNode; b && b !== body; b = b.parentNode) if (b.scrollWidth > b.clientWidth + 1 && getComputedStyle(b).overflowX === 'auto') { b.scrollLeft += a.getBoundingClientRect().left - b.getBoundingClientRect().left - (b.clientWidth - a.offsetWidth) / 2; break; } });
  var bulk = $('#bulk'), all = $('[data-all]');
  if (bulk && all) {
    var ones = $$('.appt input[type=checkbox]');
    var picked = function () { var n = ones.filter(function (c) { return c.checked; }).length; bulk.hidden = !n; $('[data-picked]', bulk).textContent = n; all.checked = n === ones.length; all.indeterminate = n > 0 && n < ones.length; };
    var each = function (on) { ones.forEach(function (c) { c.checked = on; }); picked(); };
    ones.forEach(function (c) { c.addEventListener('change', picked); });
    all.addEventListener('change', function () { each(all.checked); });
    $('[data-none]', bulk).addEventListener('click', function () { each(false); all.focus(); });
    window.addEventListener('pageshow', picked); picked();
  }

  // Dates: today, tomorrow at one press. Times: the free ones of the chosen doctor
  var iso = function (n) { var d = new Date(Date.now() + n * 864e5 + 198e5); return d.toISOString().slice(0, 10); };
  var tell = function (i) { i.dispatchEvent(new Event('change', { bubbles: true })); };
  $$('[data-quick]').forEach(function (i) {
    var box = document.createElement('div'); box.className = 'quick2';
    i.dataset.quick.split(',').forEach(function (x) { var b = document.createElement('button'), k = x.split(':'); b.type = 'button'; b.textContent = k[1]; b.addEventListener('click', function () { i.value = iso(+k[0]); tell(i); }); box.append(b); });
    i.after(box);
  });
  $$('[data-free]').forEach(function (box) {
    var f = box.closest('form'), slot = f.elements.slot, turn = 0;
    var mark = function () { $$('button', box).forEach(function (b) { b.setAttribute('aria-pressed', b.value === slot.value); }); };
    var say = function (t, bad) { var p = document.createElement('p'); p.textContent = t; if (bad) p.className = 'bad'; box.append(p); };
    var load = function () {
      var doc = f.elements.doctor.value, day = f.elements.date.value, me = ++turn; if (!doc || !day) { box.hidden = true; return; }
      fetch('./?p=slots&doctor=' + encodeURIComponent(doc) + '&date=' + day + '&id=' + box.dataset.free).then(function (r) { return r.ok && /json/.test(r.headers.get('content-type')) ? r.json() : null; }).then(function (r) {
        if (me !== turn) return; box.textContent = ''; box.hidden = !r || r.state === 'none'; if (box.hidden) return;
        if (r.state === 'leave') say('इस दिन डॉक्टर छुट्टी पर हैं।', true); else if (r.state === 'off') say('इस दिन इनकी OPD नहीं है।', true); else if (r.state === 'unknown') say('इनका टाइम-टेबल नहीं भरा है, समय ख़ाली छोड़ सकते हैं।'); else if (!r.slots.length) say('इस दिन के सारे समय भर चुके हैं या निकल गए हैं।', true); else say('ख़ाली समय (' + r.slots.length + ')');
        r.slots.forEach(function (t) { var h = +t.slice(0, 2), b = document.createElement('button'); b.type = 'button'; b.value = t; b.textContent = (h % 12 || 12) + t.slice(2) + (h < 12 ? ' AM' : ' PM'); b.addEventListener('click', function () { slot.value = t; mark(); }); box.append(b); }); mark();
      }).catch(function () { box.hidden = true; });
    };
    f.addEventListener('change', function (e) { if (e.target.name === 'doctor' || e.target.name === 'date') load(); else if (e.target === slot) mark(); }); load();
  });
  // A timetable that is the same from Monday to Saturday
  $$('[data-copyweek]').forEach(function (p) {
    p.hidden = false; var f = p.closest('form').elements;
    $('button', p).addEventListener('click', function () { ['s', 'e'].forEach(function (k) { [0, 1].forEach(function (n) { for (var d = 2; d < 7; d++) f[k + d + '_' + n].value = f[k + '1_' + n].value; }); }); });
  });
  // The chosen photo, before it is sent
  if ($('[data-look]')) body.classList.add('js2');
  $$('[data-look]').forEach(function (i) {
    i.addEventListener('change', function () {
      var l = i.previousElementSibling, was = $('img', l), file = i.files[0]; if (was) { URL.revokeObjectURL(was.src); was.remove(); } $('.i', l).style.display = file ? 'none' : '';
      if (!file) return; var g = new Image(); g.alt = ''; g.src = URL.createObjectURL(file); l.prepend(g); $('b', l).textContent = file.name;
    });
  });
  // Search inside a long list on the page
  $$('[data-sift]').forEach(function (i) {
    var none = i.nextElementSibling, all = $$(i.dataset.sift); i.parentNode.hidden = false;
    i.addEventListener('input', function () {
      var w = i.value.trim().toLowerCase(), n = 0; all.forEach(function (l) { var ok = !w || l.textContent.toLowerCase().indexOf(w) >= 0; l.hidden = !ok; if (ok) n++; });
      $$('.card2', i.closest('main')).forEach(function (c) { if ($('li', c)) c.hidden = !!w && !$$('li', c).some(function (l) { return !l.hidden; }); }); none.hidden = n > 0;
    });
  });

  // Articles: buttons that turn the line under the cursor into a heading or a list line, and back
  $$('textarea[data-rich]').forEach(function (a) {
    var bar = document.createElement('div'); bar.className = 'fmt';
    [['शीर्षक', '# '], ['सूची', '- ']].forEach(function (x) {
      var b = document.createElement('button'); b.type = 'button'; b.textContent = x[0];
      b.addEventListener('click', function () {
        var from = a.value.lastIndexOf('\n', a.selectionStart - 1) + 1, to = a.value.indexOf('\n', a.selectionEnd); if (to < 0) to = a.value.length;
        var part = a.value.slice(from, to).split('\n'), on = part.every(function (l) { return !l.trim() && part.length > 1 || l.indexOf(x[1]) === 0; });
        var now = part.map(function (l) { var t = l.replace(/^\s*(#+|[-•*])\s+/, ''); return on || (!l.trim() && part.length > 1) ? t : x[1] + t; }).join('\n');
        a.focus(); a.setRangeText(now, from, to, part.length > 1 ? 'select' : 'end');
      });
      bar.append(b);
    });
    a.before(bar);
  });

  // Show what is typed in a password box
  $$('input[type=password]').forEach(function (i) {
    var b = document.createElement('button'); b.type = 'button'; b.className = 'peek'; b.textContent = 'दिखाएँ';
    b.addEventListener('click', function () { var on = i.type === 'password'; i.type = on ? 'text' : 'password'; b.textContent = on ? 'छिपाएँ' : 'दिखाएँ'; });
    i.after(b); i.parentNode.classList.add('has-peek');
  });

  if (!body.dataset.last) return;
  // New bookings: the count everywhere, a line on the page and, if wanted, a sound
  var last = +body.dataset.last, title = document.title, sound = $('.sound'), ears = null, on = keep('nch-sound') === '1';
  var count = function (n) { $$('[data-count]').forEach(function (c) { c.textContent = n; c.hidden = !n; }); document.title = (n ? '(' + n + ') ' : '') + title; };
  var ring = function () {
    if (!on) return;
    try {
      ears = ears || new AudioContext();
      [[0, 660], [0.18, 880]].forEach(function (x) { var o = ears.createOscillator(), g = ears.createGain(), t = ears.currentTime + x[0]; o.frequency.value = x[1]; g.gain.setValueAtTime(0.0001, t); g.gain.exponentialRampToValueAtTime(0.25, t + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + 0.35); o.connect(g).connect(ears.destination); o.start(t); o.stop(t + 0.4); });
    } catch (e) { /* no sound here */ }
  };
  var show = function () { sound.setAttribute('aria-pressed', on); };
  sound.addEventListener('click', function () { on = !on; keep('nch-sound', on ? '1' : '0'); show(); ring(); });
  show(); count(+body.dataset.new);
  setInterval(function () {
    fetch('./?p=ping').then(function (r) { return r.ok && /json/.test(r.headers.get('content-type')) ? r.json() : null; }).then(function (r) {
      if (!r) return;
      var seen = +body.dataset.new; body.dataset.new = r.new;
      count(r.new);
      var fresh = r.last > last, moved = r.log !== +body.dataset.log;
      if (!fresh && !moved) return;
      if (fresh) { last = r.last; ring(); }
      var a = document.activeElement, busy = document.hidden || (a && /INPUT|SELECT|TEXTAREA/.test(a.tagName)) || (sure && sure.open) || window.scrollY > 200 || $('.more[open]') || $('.appt :checked');
      if ($('[data-refresh]') && !busy) { location.reload(); return; }
      if (!fresh) return;
      var t = $('.toast.fresh') || document.createElement('a');
      t.className = 'toast fresh'; t.href = './?p=appts&v=' + (r.new > seen ? 'new' : 'last'); t.textContent = 'नई बुकिंग आई है। देखने के लिए यहाँ दबाएँ।'; t.setAttribute('role', 'status'); body.append(t);
    }).catch(function () { /* tried again in half a minute */ });
  }, +(body.dataset.every || 30000));
})();
