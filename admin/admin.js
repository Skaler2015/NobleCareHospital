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
    var f = e.target, q = f.dataset.confirm, by = e.submitter;
    if (!q || f.dataset.said) return;
    e.preventDefault();
    if (!sure || !sure.showModal) { if (window.confirm(q)) { f.dataset.said = '1'; f.submit(); } return; }
    $('p', sure).textContent = q; sure.classList.toggle('red', !!$('.red', f)); sure.showModal(); $('.no', sure).focus();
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
      var a = document.activeElement, busy = document.hidden || (a && /INPUT|SELECT|TEXTAREA/.test(a.tagName)) || (sure && sure.open) || window.scrollY > 200;
      if ($('[data-refresh]') && !busy) { location.reload(); return; }
      if (!fresh) return;
      var t = $('.toast.fresh') || document.createElement('a');
      t.className = 'toast fresh'; t.href = './?p=appts&v=' + (r.new > seen ? 'new' : 'last'); t.textContent = 'नई बुकिंग आई है। देखने के लिए यहाँ दबाएँ।'; t.setAttribute('role', 'status'); body.append(t);
    }).catch(function () { /* tried again in half a minute */ });
  }, +(body.dataset.every || 30000));
})();
