/* Noble Care Hospital: menu, theme, appointment form, doctor filter, gallery */
(function () {
  'use strict';
  var root = document.documentElement;
  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };

  // Old one-page links such as /#faq now have their own pages.
  var moved = { '#faq': 'faq.html', '#blog': 'blog.html', '#packages': 'health-packages.html', '#services': 'departments.html', '#about': 'contact.html' };
  if ($('.hero') && moved[location.hash]) location.replace(moved[location.hash]);

  // Light / dark, remembered
  var theme = $('.theme');
  theme.addEventListener('click', function () {
    var dark = root.dataset.theme !== 'dark';
    if (dark) root.dataset.theme = 'dark'; else delete root.dataset.theme;
    try { localStorage.setItem('nch-theme', dark ? 'dark' : ''); } catch (e) { /* private mode */ }
  });

  // Mobile menu
  var burger = $('.burger'), nav = $('#nav');
  var setMenu = function (open) { burger.setAttribute('aria-expanded', open); nav.classList.toggle('open', open); };
  burger.addEventListener('click', function () { setMenu(burger.getAttribute('aria-expanded') !== 'true'); });
  nav.addEventListener('click', function (e) { if (e.target.closest('a')) setMenu(false); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && nav.classList.contains('open')) { setMenu(false); burger.focus(); }
  });

  // Back to top
  var up = $('.totop');
  up.addEventListener('click', function () { window.scrollTo(0, 0); });
  window.addEventListener('scroll', function () { up.hidden = window.scrollY < 700; }, { passive: true });

  // Doctor filter
  var filters = $('.filters');
  if (filters) {
    filters.hidden = false;
    filters.addEventListener('click', function (e) {
      var b = e.target.closest('button');
      if (!b) return;
      $$('button', filters).forEach(function (x) { x.setAttribute('aria-pressed', x === b); });
      $$('.doc').forEach(function (c) { c.hidden = !!b.dataset.f && c.dataset.dept !== b.dataset.f; });
    });
  }

  // Gallery: open the photo in a dialog
  var pics = $('.pics');
  if (pics && window.HTMLDialogElement) {
    var box = document.createElement('dialog');
    box.className = 'photo';
    box.innerHTML = '<img alt=""><form method="dialog"><button aria-label="Close">×</button></form>';
    document.body.appendChild(box);
    pics.addEventListener('click', function (e) {
      var a = e.target.closest('a');
      if (!a) return;
      e.preventDefault();
      $('img', box).src = a.href;
      $('img', box).alt = a.textContent.trim();
      box.showModal();
    });
    box.addEventListener('click', function (e) { if (e.target === box) box.close(); });
  }

  // Appointment form: checks the details, then opens WhatsApp with them typed in
  var form = $('.form');
  if (!form) return;
  var f = form.elements, en = root.lang.indexOf('en') === 0;
  var today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
  f.date.min = today;

  var mobile = function () {
    // Accept Devanagari digits, spaces, +91 or a leading 0
    var d = f.phone.value.replace(/[०-९]/g, function (c) { return c.charCodeAt(0) - 0x966; }).replace(/\D/g, '');
    if (d.length === 12 && d.indexOf('91') === 0) d = d.slice(2);
    if (d.length === 11 && d[0] === '0') d = d.slice(1);
    return /^[6-9]\d{9}$/.test(d) ? d : '';
  };
  var ok = {
    name: function () { return f.name.value.trim().length > 1; },
    phone: function () { return !!mobile(); },
    date: function () { return !f.date.value ? !f.date.validity.badInput : f.date.value >= today; }
  };
  var check = function (k) {
    var el = f[k], good = ok[k](), id = el.id + '-e', msg = document.getElementById(id);
    if (good) { if (msg) msg.remove(); el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby'); return true; }
    if (!msg) { msg = document.createElement('p'); msg.id = id; msg.className = 'err'; el.after(msg); }
    msg.textContent = el.dataset.err;
    el.setAttribute('aria-invalid', 'true');
    el.setAttribute('aria-describedby', id);
    return false;
  };
  // Clear an error while typing, not on blur: a message vanishing on blur moves the button from under the tap
  ['name', 'phone', 'date'].forEach(function (k) {
    f[k].addEventListener('input', function () { if (f[k].hasAttribute('aria-invalid')) check(k); });
  });
  // Choosing a doctor also sets the department; changing department clears a mismatched doctor
  f.doctor.addEventListener('change', function () {
    var d = f.doctor.selectedOptions[0].dataset.dept;
    if (d) f.dept.value = d;
  });
  f.dept.addEventListener('change', function () {
    var d = f.doctor.selectedOptions[0].dataset.dept;
    if (d && d !== f.dept.value) f.doctor.selectedIndex = 0;
  });

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var bad = ['name', 'phone', 'date'].filter(function (k) { return !check(k); });
    if (bad.length) { f[bad[0]].focus(); return; }
    var lines = [en ? 'Appointment request, Noble Care Hospital' : 'अपॉइंटमेंट का अनुरोध, Noble Care Hospital'];
    var put = function (hi, eng, v) { if (v) lines.push((en ? eng : hi) + ': ' + v); };
    put('मरीज़ का नाम', 'Patient', f.name.value.trim());
    put('मोबाइल', 'Mobile', mobile());
    put('विभाग', 'Department', f.dept.value);
    put('डॉक्टर', 'Doctor', f.doctor.value);
    put('तारीख़', 'Date', f.date.value && f.date.value.split('-').reverse().join('-'));
    put('तकलीफ़', 'Problem', f.note.value.trim());
    var url = 'https://wa.me/' + form.dataset.wa + '?text=' + encodeURIComponent(lines.join('\n'));
    var s = $('.status', form), a = document.createElement('a');
    a.href = url; a.textContent = s.dataset.link;
    s.textContent = s.dataset.ok + ' ';
    s.appendChild(a);
    window.open(url, '_blank', 'noopener');
  });
})();
