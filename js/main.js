/* Noble Care Hospital: menu, display choices, search, calculators, live hospital details, booking */
(function () {
  'use strict';
  var root = document.documentElement;
  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };

  var en = root.lang.indexOf('en') === 0, L = en ? 1 : 0;
  var T = function (hi, eng) { return en ? eng : hi; };
  var site = new URL('..', document.currentScript.src), api = new URL('api/', site).href;
  var store = function (k, v) { try { localStorage.setItem(k, v); } catch (e) { /* private mode */ } };
  var CALL = ($('.bar-em b') || {}).textContent || ''; // the hospital's phone, as this page shows it
  // Builds an element; text always goes in as text, never as HTML
  var h = function (tag, attrs, kids) {
    var el = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { el.setAttribute(k, attrs[k]); });
    [].concat(kids == null ? [] : kids).forEach(function (c) { el.append(c); });
    return el;
  };
  var ico = function (d) {
    var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg'), p = document.createElementNS('http://www.w3.org/2000/svg', 'path');
    s.setAttribute('class', 'i'); s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('aria-hidden', 'true'); p.setAttribute('d', d); s.append(p);
    return s;
  };
  var CHECK = 'M20 6 9 17l-5-5', STAR = 'm12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8-6.2-3.2L5.8 21 7 14.2l-5-4.9 6.9-1z';
  var ticks = function (rows) { return h('ul', { class: 'ticks' }, rows.map(function (r) { return h('li', {}, [ico(CHECK), h('span', {}, r)]); })); };
  var dmy = function (d) { return d.split('-').reverse().join('-'); };
  var iso = function (d) { return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
  var today = iso(new Date());
  var digits = function (v) {
    // Accept Devanagari digits, spaces, +91 or a leading 0
    var d = v.replace(/[०-९]/g, function (c) { return c.charCodeAt(0) - 0x966; }).replace(/\D/g, '');
    if (d.length === 12 && d.indexOf('91') === 0) d = d.slice(2);
    if (d.length === 11 && d[0] === '0') d = d.slice(1);
    return /^[6-9]\d{9}$/.test(d) ? d : '';
  };

  // Old one-page links such as /#faq now have their own pages.
  var moved = { '#faq': 'faq.html', '#blog': 'blog.html', '#packages': 'health-packages.html', '#services': 'departments.html', '#about': 'contact.html' };
  if ($('.hero') && moved[location.hash]) location.replace(moved[location.hash]);

  // Light / dark, remembered
  $$('.theme').forEach(function (b) {
    b.addEventListener('click', function () {
      var dark = root.dataset.theme !== 'dark';
      if (dark) root.dataset.theme = 'dark'; else delete root.dataset.theme;
      store('nch-theme', dark ? 'dark' : '');
    });
  });

  // Larger text, remembered
  var bigger = $('.bigger');
  bigger.setAttribute('aria-pressed', !!root.dataset.big);
  bigger.addEventListener('click', function () {
    var on = !root.dataset.big;
    if (on) root.dataset.big = '1'; else delete root.dataset.big;
    bigger.setAttribute('aria-pressed', on);
    store('nch-big', on ? '1' : '');
  });

  $$('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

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
  // A doctor can sit in more than one department: data-dept="general-medicine haematology"
  var sits = function (el, dep) { return (el.dataset.dept || '').split(' ').indexOf(dep) >= 0; };
  var filters = $('.filters');
  if (filters) {
    filters.hidden = false;
    filters.addEventListener('click', function (e) {
      var b = e.target.closest('button');
      if (!b) return;
      $$('button', filters).forEach(function (x) { x.setAttribute('aria-pressed', x === b); });
      $$('.doc').forEach(function (c) { c.hidden = !!b.dataset.f && !sits(c, b.dataset.f); });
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

  // Search page
  var found = $('#found');
  if (found) {
    // Ignore nukta, chandrabindu and case, so पथरी, पथ्‌री and PATHRI spellings meet
    var norm = function (x) { return x.normalize('NFD').toLowerCase().replace(/\u093c/g, '').replace(/\u0901/g, '\u0902').replace(/[^\u0900-\u0965a-z0-9]+/g, ' ').trim(); };
    var index = JSON.parse(found.dataset.index).map(function (r) { return { r: r, k: ' ' + norm(r[0] + ' ' + r[1] + ' ' + r[3]) }; });
    var box2 = $('#q'), skip = / (ka|ki|ke|ko|me|mein|hai|का|की|के|को|में|है|the|a|of|in|for)(?= )/g;
    var run = function () {
      var words = (' ' + norm(box2.value) + ' ').replace(skip, '').trim().split(' ').filter(Boolean);
      var hits = !words.length ? [] : index.map(function (x) {
        var n = 0;
        words.forEach(function (w) { if (x.k.indexOf(' ' + w) > -1) n += 2; else if (w.length > 3 && x.k.indexOf(' ' + w.slice(0, -1)) > -1) n += 1; });
        return { x: x, n: n };
      }).filter(function (m) { return m.n >= words.length; }).sort(function (a, b) { return b.n - a.n; }).slice(0, 24);
      found.replaceChildren.apply(found, hits.map(function (m) {
        var r = m.x.r;
        return h('li', {}, h('a', { class: 'dept', href: r[2] }, h('span', {}, [h('b', {}, r[0]), h('small', {}, r[1])])));
      }));
      $('.count').textContent = !words.length ? '' : hits.length ? T(hits.length + ' नतीजे', hits.length + (hits.length === 1 ? ' result' : ' results')) : T('कुछ नहीं मिला। दूसरा शब्द लिखें या ' + CALL + ' पर पूछें।', 'Nothing found. Try another word or call ' + CALL + '.');
    };
    box2.value = new URLSearchParams(location.search).get('q') || '';
    box2.addEventListener('input', run);
    $('.find').addEventListener('submit', function (e) { e.preventDefault(); run(); });
    run();
  }

  // Calculators: nothing leaves the phone
  var longDate = function (d) { return d.toLocaleDateString(T('hi-IN-u-nu-latn', 'en-IN'), { day: 'numeric', month: 'long', year: 'numeric' }); };
  var plus = function (d, n) { var x = new Date(d); x.setDate(x.getDate() + n); return x; };
  $$('[data-calc]').forEach(function (c) {
    var res = $('.result', c.parentNode);
    if (c.dataset.calc === 'due') { $('#lmp').max = today; $('#lmp').min = iso(plus(new Date(), -294)); }
    c.addEventListener('submit', function (e) {
      e.preventDefault();
      if (c.dataset.calc === 'due') {
        var v = $('#lmp').value.split('-'), a = new Date(v[0], v[1] - 1, v[2]), w = Math.floor((Date.now() - a) / 864e5);
        res.replaceChildren(h('p', { class: 'price' }, longDate(plus(a, 280))), h('p', {}, T('आज ' + Math.floor(w / 7) + ' हफ़्ते और ' + (w % 7) + ' दिन की गर्भावस्था है।', 'Today is ' + Math.floor(w / 7) + ' weeks and ' + (w % 7) + ' days of pregnancy.')),
          h('ol', { class: 'plan' }, JSON.parse(c.dataset.plan).map(function (r) {
            return h('li', w > r[1] * 7 + 6 ? { class: 'past' } : {}, [h('b', {}, longDate(plus(a, r[0] * 7)) + T(' से ', ' to ') + longDate(plus(a, r[1] * 7 + 6))), h('span', {}, r[2])]);
          })));
        return;
      }
      var m = ($('#ft').value * 12 + +$('#in').value) * 0.0254, b = $('#kg').value / (m * m), lo = Math.ceil(18.5 * m * m), hi = Math.floor(22.9 * m * m);
      // Cut-offs used for Indian adults
      var say = b < 18.5 ? T('वज़न कम है। खानपान और हीमोग्लोबिन के बारे में डॉक्टर से पूछें।', 'Underweight. Ask a doctor about your diet and haemoglobin.') : b < 23 ? T('वज़न ठीक है। इसे बनाए रखें।', 'Healthy weight. Keep it up.') : b < 25 ? T('वज़न थोड़ा ज़्यादा है। रोज़ चलें और खाने की मात्रा देखें।', 'Slightly overweight. Walk daily and watch your portions.') : T('वज़न ज़्यादा है। BP, शुगर और कोलेस्ट्रॉल की जाँच के बारे में डॉक्टर से पूछें।', 'Overweight. Ask a doctor about checking BP, sugar and cholesterol.');
      res.replaceChildren(h('p', { class: 'price' }, 'BMI ' + b.toFixed(1)), h('p', {}, say), h('p', { class: 'hint' }, T('आपकी लंबाई के लिए सही वज़न: ' + lo + ' से ' + hi + ' किलो', 'Healthy weight for your height: ' + lo + ' to ' + hi + ' kg')));
    });
  });

  // ---- Details the hospital enters in its panel. Without them the page stays as built. ----
  var post = function (file, data) { return fetch(api + file, { method: 'POST', body: new URLSearchParams(data) }).then(function (r) { return r.json(); }); };
  var DAY = [['रवि', 'Sun'], ['सोम', 'Mon'], ['मंगल', 'Tue'], ['बुध', 'Wed'], ['गुरु', 'Thu'], ['शुक्र', 'Fri'], ['शनि', 'Sat']];
  var clock = function (t) {
    var H = +t.slice(0, 2), x = (H % 12 || 12) + (t.slice(3) === '00' ? '' : ':' + t.slice(3));
    return en ? x + (H < 12 ? ' am' : ' pm') : (H < 12 ? 'सुबह ' : H < 16 ? 'दोपहर ' : H < 20 ? 'शाम ' : 'रात ') + x;
  };
  var span = function (s) { return clock(s[0]) + T(' से ', ' to ') + clock(s[1]); };
  // {1:[[10:00,14:00]],2:[...]} becomes "सोम से शनि: सुबह 10 से दोपहर 2"
  var week = function (w) {
    var runs = [];
    [1, 2, 3, 4, 5, 6, 0].forEach(function (d) {
      if (!w[d]) { runs.push(null); return; }
      var txt = w[d].map(span).join(', '), last = runs[runs.length - 1];
      if (last && last.txt === txt) last.to = d; else runs.push({ from: d, to: d, txt: txt });
    });
    return runs.filter(Boolean).map(function (r) { return DAY[r.from][L] + (r.to === r.from ? '' : T(' से ', ' to ') + DAY[r.to][L]) + ': ' + r.txt; });
  };
  var MON = [['जनवरी', 'January'], ['फ़रवरी', 'February'], ['मार्च', 'March'], ['अप्रैल', 'April'], ['मई', 'May'], ['जून', 'June'], ['जुलाई', 'July'], ['अगस्त', 'August'], ['सितंबर', 'September'], ['अक्टूबर', 'October'], ['नवंबर', 'November'], ['दिसंबर', 'December']];
  var dayName = function (d) { return +d.slice(8) + ' ' + MON[+d.slice(5, 7) - 1][L]; };
  // [first day, last day] becomes "आज छुट्टी पर हैं, 30 दिसंबर तक"
  // With the weekday, for the notice on the home page: "Sunday, 3 January"
  var WEEKDAY = [['रविवार', 'Sunday'], ['सोमवार', 'Monday'], ['मंगलवार', 'Tuesday'], ['बुधवार', 'Wednesday'], ['गुरुवार', 'Thursday'], ['शुक्रवार', 'Friday'], ['शनिवार', 'Saturday']];
  var fullDay = function (d) { return WEEKDAY[new Date(d + 'T12:00:00').getDay()][L] + ', ' + dayName(d); };
  var leaveFull = function (l, now) {
    if (l[0] <= now) return T('आज ' + fullDay(now) + ' को छुट्टी पर हैं', 'On leave today, ' + fullDay(now)) + (l[1] > now ? ' (' + T(fullDay(l[1]) + ' तक', 'until ' + fullDay(l[1])) + ')' : '');
    if (l[0] === l[1]) return T(fullDay(l[0]) + ' को छुट्टी पर रहेंगे', 'On leave on ' + fullDay(l[0]));
    return T(fullDay(l[0]) + ' से ' + fullDay(l[1]) + ' तक छुट्टी पर रहेंगे', 'On leave from ' + fullDay(l[0]) + ' to ' + fullDay(l[1]));
  };
  var leave = function (l, now) {
    if (l[0] <= now) return T('आज छुट्टी पर हैं', 'On leave today') + (l[1] > now ? T(', ' + dayName(l[1]) + ' तक', ', until ' + dayName(l[1])) : '');
    if (l[0] === l[1]) return T(dayName(l[0]) + ' को छुट्टी पर रहेंगे', 'On leave on ' + dayName(l[0]));
    return T(dayName(l[0]) + ' से ' + dayName(l[1]) + ' तक छुट्टी पर रहेंगे', 'On leave from ' + dayName(l[0]) + ' to ' + dayName(l[1]));
  };
  var photo = function (f) { return api + 'photo.php?f=' + encodeURIComponent(f); };
  var put = function (name, fn) { $$('[data-live="' + name + '"]').forEach(fn); };
  var frame = function (arch, f, alt) { arch.replaceChildren(h('img', { src: photo(f), alt: alt, width: 800, height: 1000 })); };

  var show = function (d) {
    if (d.opd[L]) put('opd', function (el) { el.textContent = 'OPD: ' + d.opd[L]; });
    var facts = [d.established && [T(d.established + ' से', 'Since ' + d.established), T('सीकर की सेवा में', 'Serving Sikar')], d.beds && [d.beds, T('बेड', 'Beds')], d.surgeries && [d.surgeries, T('सर्जरी', 'Surgeries')], d.rating && [d.rating + ' / 5', T('Google रेटिंग', 'Google rating') + (d.ratingCount ? ', ' + d.ratingCount + T(' रिव्यू', ' reviews') : '')]].filter(Boolean);
    if (facts.length) put('facts', function (el) { el.replaceChildren.apply(el, facts.map(function (f) { return h('li', {}, [h('b', {}, f[0]), h('span', {}, f[1])]); })); el.hidden = false; });
    if (d.photos.hero) put('hero', function (el) { var c = $('figcaption', el); if (c) c.remove(); frame($('.arch', el), d.photos.hero, T('Noble Care Hospital, सीकर की इमारत', 'Noble Care Hospital building, Sikar')); });
    if (d.photos.gallery.length) put('gallery', function (el) {
      var g = $('.pics', el);
      d.photos.gallery.forEach(function (x) { g.append(h('a', { href: photo(x.file) }, [h('img', { src: photo(x.file), alt: '', width: 800, height: 600, loading: 'lazy' }), h('span', {}, x.cap[L])])); });
      el.hidden = false;
    });
    if (d.schemes.length) {
      var names = d.schemes.map(function (s) { return s.name[L]; }).join(', ');
      var cards = function (full) { return h('div', { class: 'cards' }, d.schemes.map(function (s) { return h('article', { class: 'card' }, [h('h3', {}, h('a', { href: 'schemes/' + s.slug + '.html' }, s.name[L])), h('p', {}, s.full[L]), full ? h('p', {}, s.who[L]) : '', ticks((full ? s.docs : s.docs.slice(0, 3)).map(function (x) { return x[L]; }))]); })); };
      put('scheme-names', function (el) { el.textContent = names; });
      put('schemes', function (el) { el.replaceChildren(cards(false)); });
      put('schemes-page', function (el) { var c = $('.cards', el); c.replaceWith(cards(true)); el.hidden = false; });
    }
    var of = function (t) { return d.items.filter(function (i) { return i.type === t; }); };
    var reviews = of('review'), packs = of('package'), news = d.items.filter(function (i) { return /notice|camp|job/.test(i.type); }), jobs = of('job'), told = news.filter(function (i) { return i.type !== 'job'; });
    if (reviews.length) put('reviews', function (el) {
      el.replaceChildren(h('div', { class: 'cards' }, reviews.map(function (r) { return h('blockquote', { class: 'card' }, [h('p', { class: 'stars', role: 'img', 'aria-label': r.extra + '/5' }, Array.from({ length: +r.extra }, function () { return ico(STAR); })), h('p', {}, r.body[0]), h('footer', {}, r.title[L])]); })));
    });
    if (d.reviewUrl) put('review-url', function (el) { el.href = d.reviewUrl; });
    if (packs.length) put('packages', function (el) {
      var c = $('.cards', el);
      packs.forEach(function (k) { c.append(h('article', { class: 'card' }, [h('h3', {}, k.title[L]), h('p', { class: 'price' }, k.extra), ticks(k.body[L].split('\n').filter(function (x) { return x.trim(); }))])); });
      el.hidden = false;
    });
    if (news.length) {
      put('news', function (el) { $('span', el).textContent = news[0].title[L] + (news[0].extra ? ', ' + news[0].extra : ''); if (news[0].type === 'job') { el.href = 'careers.html#job-' + news[0].id; $('span', el).prepend(T('नौकरी: ', 'Job: ')); } el.hidden = false; });
    }
    if (told.length) {
      put('no-items', function (el) { el.hidden = true; });
      var kind = { notice: T('सूचना', 'Notice'), camp: T('हेल्थ कैंप', 'Health camp') };
      put('items', function (el) { told.forEach(function (n) { el.append(h('article', { class: 'card' }, [h('p', { class: 'spec' }, kind[n.type]), h('h2', {}, n.title[L]), n.extra ? h('p', {}, h('b', {}, n.extra)) : '', h('p', { class: 'pre' }, n.body[L])])); }); });
    }
    if (jobs.length) {
      put('no-jobs', function (el) { el.hidden = true; });
      put('jobs', function (el) {
        jobs.forEach(function (j) {
          var facts = [j.qual[L] && T('योग्यता: ', 'Qualification: ') + j.qual[L], j.need[L] && T('अनुभव: ', 'Experience: ') + j.need[L], j.posts && T('पद: ', 'Posts: ') + j.posts, j.extra && T('वेतन: ', 'Pay: ') + j.extra, j.last && T('आख़िरी तारीख़: ', 'Last date: ') + fullDay(j.last)].filter(Boolean);
          el.append(h('article', { class: 'card', id: 'job-' + j.id }, [j.kind[L] ? h('p', { class: 'spec' }, j.kind[L]) : '', h('h3', {}, j.title[L]), facts.length ? ticks(facts) : '', j.body[L] ? h('p', { class: 'pre' }, j.body[L]) : '', h('a', { class: 'btn main', href: 'job-apply.html?post=' + j.id, 'aria-label': j.title[L] + ': ' + T('आवेदन करें', 'Apply') }, T('आवेदन करें', 'Apply'))]));
        });
        var to = /^#job-\d+$/.test(location.hash) && $(location.hash); if (to) to.scrollIntoView();
      });
      var want = $('.apply [name=post]'), asked = new URLSearchParams(location.search).get('post');
      if (want) { jobs.slice().reverse().forEach(function (j) { want.prepend(h('option', { value: j.id }, j.title[L])); }); want.value = jobs.some(function (j) { return String(j.id) === asked; }) ? asked : ''; }
    }
    // Admission page
    var rooms = of('room').reverse(), lines = function (x) { return x.split('\n').filter(function (v) { return v.trim(); }); };
    if (rooms.length) put('rooms', function (el) { rooms.forEach(function (k) { $('.cards', el).append(h('article', { class: 'card' }, [h('h3', {}, k.title[L]), k.extra ? h('p', { class: 'price' }, k.extra) : '', k.body[L] ? ticks(lines(k.body[L])) : ''])); }); el.hidden = false; });
    if (d.visit[L]) put('visit', function (el) { $('span span', el).textContent = d.visit[L]; el.hidden = false; });
    if (d.stay[L]) put('stay', function (el) { el.append(ticks(lines(d.stay[L]))); el.hidden = false; });

    // Home page: who has OPD today, by the clock in India. Doctors on leave are named above it.
    put('today', function (el) {
      var ul = $('.onduty', el), all = $$('[data-now]', el);
      var draw = function () {
        var now = new Date(Date.now() + 198e5).toISOString(), date = now.slice(0, 10), at = now.slice(11, 16), dow = new Date(date + 'T12:00:00Z').getUTCDay(), known = 0, here = [];
        all.forEach(function (li) {
          var x = d.doctors[li.dataset.now] || { week: {}, leaves: [] }, on = x.week[dow] || [], has = Object.keys(x.week).length;
          var off = x.leaves.some(function (l) { return l[0] <= date && date <= l[1]; }), cur = on.filter(function (s) { return s[0] <= at && at < s[1]; })[0], next = on.filter(function (s) { return s[0] > at; });
          if (has) known++;
          li.hidden = off || !on.length;
          if (li.hidden) return;
          li.dataset.st = cur ? 0 : next.length ? 1 : 2;
          $('.st', li).textContent = cur ? T('OPD का समय चल रहा है, ' + clock(cur[1]) + ' तक', 'OPD hours now, until ' + clock(cur[1])) : next.length ? T('आज ', 'Today ') + next.map(span).join(', ') : T('आज का समय पूरा हो गया', 'Hours are over for today');
          here.push(li);
        });
        here.sort(function (a, b) { return a.dataset.st - b.dataset.st; }).forEach(function (li, i) { if (ul.children[i] !== li) ul.insertBefore(li, ul.children[i]); });
        $('[data-day]', el).textContent = fullDay(date);
        $('[data-rest]', el).hidden = known === all.length;
        $('[data-none]', el).hidden = !!here.length;
        el.hidden = !here.length && known < all.length; // nothing certain to say
      };
      draw(); setInterval(draw, 60000);
    });
    if (d.message[L]) put('message', function (el) { $('blockquote', el).textContent = d.message[L]; $('.spec', el).textContent = d.messageBy[L]; el.hidden = false; });

    // Home page: who is away today or within a week
    var week1 = iso(plus(new Date(d.today + 'T12:00:00'), 7));
    put('leaves', function (el) {
      var first = function (li) { return ((d.doctors[li.dataset.away] || {}).leaves || [])[0]; };
      $$('[data-away]', el).filter(function (li) { return first(li) && first(li)[0] <= week1; }).sort(function (a, b) { return first(a)[0] < first(b)[0] ? -1 : first(a)[0] > first(b)[0] ? 1 : 0; }).forEach(function (li) {
        li.append(h('span', {}, leaveFull(first(li), d.today))); li.hidden = false; el.hidden = false; el.append(li);
      });
    });
    // Appointment form: say it as soon as the doctor is chosen, before a date is picked
    var pick = $('.form [name=doctor]');
    if (pick) {
      var away = h('div', { role: 'status' });
      var tellAway = function () { away.replaceChildren.apply(away, ((d.doctors[pick.value] || {}).leaves || []).map(function (l) { return h('p', { class: 'off' }, leave(l, d.today)); })); };
      pick.after(away); pick.addEventListener('change', tellAway); pick.form.elements.dept.addEventListener('change', function () { setTimeout(tellAway); }); tellAway();
    }

    Object.keys(d.doctors).forEach(function (slug) {
      var x = d.doctors[slug], times = week(x.week);
      var off = x.leaves.map(function (l) { return h('p', { class: 'off' }, leave(l, d.today)); });
      $$('[data-doc="' + slug + '"]').forEach(function (c) {
        if (x.degree) { $('.deg', c).textContent = x.degree; $('.deg', c).hidden = false; }
        if (times.length) $('.when span', c).replaceChildren.apply($('.when span', c), times.map(function (r) { return h('span', { class: 'ln' }, r); }));
        off.slice(0, 2).forEach(function (o) { $('.when', c).before(o.cloneNode(true)); });
        if (x.photo) frame($('.arch', c), x.photo, '');
      });
      var p = $('[data-profile="' + slug + '"]');
      if (!p) return;
      var row = $('.opd-row', p), add = function (n, v) { if (v) row.before(h('div', {}, [h('dt', {}, n), h('dd', {}, v)])); };
      add(T('डिग्री', 'Qualification'), x.degree); add(T('अनुभव', 'Experience'), x.exp[L]); add(T('रजिस्ट्रेशन नंबर', 'Registration no.'), x.reg);
      if (times.length) $('dd', row).replaceChildren.apply($('dd', row), times.map(function (r) { return h('span', { class: 'ln' }, r); }));
      off.forEach(function (o) { $('.rows', p).before(o); });
      if (x.photo) { $('.profile-pic', p).classList.remove('none'); frame($('.arch', p), x.photo, $('h1', p).textContent); }
    });
  };

  var live = null;
  fetch(api + 'site.php').then(function (r) { return r.json(); }).then(function (d) {
    if (!d.live) return;
    live = d;
    show(d);
    if (d.booking) openBooking();
    var page = location.pathname.slice(site.pathname.length).replace(/(^|\/)$/, '$1index.html');
    var hit = function (e) { navigator.sendBeacon(api + 'hit.php', new URLSearchParams({ e: e, p: page })); };
    hit('view');
    document.addEventListener('click', function (e) {
      var a = e.target.closest('a[href]');
      if (a) { if (a.protocol === 'tel:') hit('call'); else if (a.host === 'wa.me') hit('wa'); else if (/maps\/dir/.test(a.href)) hit('map'); }
    });
  }).catch(function () { /* no server side here: the page works as built */ });

  // Booking status page
  var STATE = { new: ['अस्पताल को मिल गया है, पक्का होना बाकी है', 'Received, waiting for confirmation'], confirmed: ['पक्का है', 'Confirmed'], done: ['पूरा हुआ', 'Completed'], noshow: ['इस समय आप नहीं आए', 'Missed'], cancelled: ['रद्द हो गया है', 'Cancelled'] };
  var ERR = { busy: ['बहुत बार कोशिश हुई। थोड़ी देर बाद करें या ' + CALL + ' पर कॉल करें।', 'Too many tries. Please wait a while or call ' + CALL + '.'], many: ['इस नंबर से आज कई बुकिंग हो चुकी हैं। ' + CALL + ' पर कॉल करें।', 'Several bookings were made with this number today. Please call ' + CALL + '.'], none: ['इस नंबर से कोई अपॉइंटमेंट नहीं मिला। बुकिंग नंबर और मोबाइल दोबारा देखें।', 'No appointment found. Check the booking number and mobile number.'], fail: ['अभी जवाब नहीं मिला। ' + CALL + ' पर कॉल करें।', 'No reply just now. Please call ' + CALL + '.'] };
  var tell = function (k) { return (ERR[k] || ERR.fail)[L]; };
  var chk = $('.check');
  if (chk) {
    chk.elements.ref.value = (location.hash.match(/^#(NCH?-\w{3,7})$/) || [])[1] || '';
    chk.addEventListener('submit', function (e) {
      e.preventDefault();
      var out = $('.result'), m = digits(chk.elements.phone.value);
      if (!chk.elements.ref.value.trim() || !m) { out.replaceChildren(h('p', { class: 'err' }, T('बुकिंग नंबर और 10 अंकों का मोबाइल नंबर लिखें।', 'Enter the booking number and a 10-digit mobile number.'))); return; }
      post('status.php', { ref: chk.elements.ref.value, phone: m }).then(function (r) {
        if (r.error) { out.replaceChildren(h('p', { class: 'err' }, tell(r.error))); return; }
        var info = [r.doctor && r.doctor[L], r.dept && r.dept[L], r.date && dmy(r.date), r.slot && clock(r.slot)].filter(Boolean).join(', ');
        out.replaceChildren(h('p', { class: 'price' }, STATE[r.status][L]), h('p', {}, info), h('p', {}, r.ref));
        if (r.status === 'confirmed' && !r.slot) out.append(h('p', {}, T('डॉक्टर के बैठने का समय आने से पहले ' + CALL + ' पर पूछ लें।', 'Please call ' + CALL + ' before you come to ask the doctor\'s hours.')));
        if (r.status === 'confirmed' && live && live.payUrl) out.append(h('a', { class: 'btn main', href: live.payUrl, target: '_blank', rel: 'noopener' }, T('ऑनलाइन भुगतान करें', 'Pay online')));
      }).catch(function () { out.replaceChildren(h('p', { class: 'err' }, tell('fail'))); });
    });
  }

  // Shows or clears the message under a field
  var mark = function (el, good, id, text) {
    var msg = document.getElementById(id);
    if (good) { if (msg) msg.remove(); el.removeAttribute('aria-invalid'); el.removeAttribute('aria-describedby'); return true; }
    if (!msg) { msg = h('p', { id: id, class: 'err' }); (el.closest('label') || el).after(msg); }
    msg.textContent = text;
    el.setAttribute('aria-invalid', 'true');
    el.setAttribute('aria-describedby', id);
    return false;
  };

  // A form that goes to the hospital panel. fine: checks by field. done: what to show when it has arrived.
  // said: words for other answers of the server. other: what to do when it could not be sent.
  var sender = function (form, file, fine, done, said, other) {
    var j = form.elements, say = $('.status', form), b = $('button[type=submit]', form);
    var look = function (k) { return mark(j[k], fine[k](), j[k].name + '-e', j[k].dataset.err); };
    Object.keys(fine).forEach(function (k) { var pick = j[k].type === 'file'; j[k].addEventListener(pick ? 'change' : 'input', function () { if (pick || j[k].hasAttribute('aria-invalid')) look(k); }); });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var bad = Object.keys(fine).filter(function (k) { return !look(k); });
      if (bad.length) { j[bad[0]].focus(); return; }
      var data = new FormData(form); data.set('phone', digits(j.phone.value)); data.set('lang', en ? 'en' : 'hi');
      if (j.cv && !j.cv.files.length) data.delete('cv');
      b.disabled = true; say.textContent = T('भेजा जा रहा है…', 'Sending…');
      var fail = function () { b.disabled = false; say.replaceChildren.apply(say, other()); };
      fetch(api + file, { method: 'POST', body: data }).then(function (r) { return r.json(); }).then(function (r) {
        if (r.ok) { var box = h('div', { class: 'form done', tabindex: '-1' }, done()); form.replaceWith(box); box.focus(); return; }
        if (fine[r.error]) { b.disabled = false; say.textContent = ''; mark(j[r.error], false, j[r.error].name + '-e', j[r.error].dataset.err); j[r.error].focus(); return; }
        if (said[r.error] || r.error === 'busy') { b.disabled = false; say.textContent = said[r.error] || tell('busy'); return; }
        fail();
      }).catch(fail);
    });
  };

  // Job application, with an optional CV
  var job = $('.apply');
  if (job) {
    var j = job.elements, chosen = function (el) { return el.selectedOptions[0].textContent; };
    sender(job, 'apply.php', {
      name: function () { return j.name.value.trim().length > 1; },
      phone: function () { return !!digits(j.phone.value); },
      qual: function () { return !!j.qual.value.trim(); },
      cv: function () { var x = j.cv.files[0]; return !x || (x.size <= 5242880 && (/^(application\/pdf|image\/(jpeg|png|webp))$/.test(x.type) || /\.pdf$/i.test(x.name))); },
      consent: function () { return j.consent.checked; }
    }, function () {
      return [h('h2', {}, T('आवेदन अस्पताल पहुँच गया', 'Your application has reached the hospital')), h('p', {}, T('पद: ', 'Post: ') + chosen(j.post)), h('p', {}, T('बात आगे बढ़ने पर अस्पताल आपके मोबाइल ' + digits(j.phone.value) + ' पर फ़ोन करेगा।', 'If your application moves ahead, the hospital will call you on ' + digits(j.phone.value) + '.')), h('a', { class: 'btn line', href: 'careers.html' }, T('बाकी पद देखें', 'See other openings'))];
    }, { closed: T('यह पद अब बंद हो गया है। दूसरा पद या "कोई भी सही पद" चुनें।', 'This opening has closed. Choose another post or "Any suitable post".') }, function () {
      var text = [T('नौकरी के लिए आवेदन, Noble Care Hospital', 'Job application, Noble Care Hospital'), T('पद: ', 'Post: ') + chosen(j.post), T('नाम: ', 'Name: ') + j.name.value.trim(), T('मोबाइल: ', 'Mobile: ') + digits(j.phone.value), T('योग्यता: ', 'Qualification: ') + j.qual.value.trim(), T('अनुभव: ', 'Experience: ') + chosen(j.exp)].join('\n');
      return [T('अभी भेजा नहीं जा सका। ', 'Could not send just now. '), h('a', { href: 'https://wa.me/' + job.dataset.wa + '?text=' + encodeURIComponent(text) }, T('WhatsApp पर भेजें', 'Send on WhatsApp'))];
    });
  }

  // Complaints and suggestions; the name and number may be left out
  var voice = $('.voice');
  if (voice) {
    var v = voice.elements;
    sender(voice, 'feedback.php', {
      note: function () { return v.note.value.trim().length > 4; },
      phone: function () { return !v.phone.value.trim() || !!digits(v.phone.value); },
      consent: function () { return v.consent.checked; }
    }, function () {
      var m = digits(v.phone.value);
      return [h('h2', {}, T('आपकी बात अस्पताल तक पहुँच गई', 'Your message has reached the hospital')), h('p', {}, T('इसे अस्पताल का प्रबंधन पढ़ेगा।', 'The hospital management will read it.') + (m ? T(' ज़रूरत होने पर आपसे ' + m + ' पर बात की जाएगी।', ' If needed, they will contact you on ' + m + '.') : '')), h('a', { class: 'btn line', href: 'index.html' }, T('होम पेज', 'Home page'))];
    }, {}, function () { return [T('अभी भेजा नहीं जा सका। आपका लिखा हुआ यहीं है, थोड़ी देर बाद फिर भेजें या ' + CALL + ' पर कॉल करें।', 'Could not send just now. Your message is still here. Try again in a while or call ' + CALL + '.')]; });
  }

  // Appointment form: goes to the hospital panel when booking is on, otherwise opens WhatsApp with the details typed in
  var form = $('.form:not(.apply):not(.voice)'), openBooking = function () {};
  if (!form) return;
  var f = form.elements, slotBox = $('.slot', form), online = false, day = '';
  f.date.min = today;
  f.date.max = iso(plus(new Date(), 60));

  var NODAY = { leave: ['इस दिन डॉक्टर छुट्टी पर हैं। दूसरी तारीख़ चुनें।', 'The doctor is on leave that day. Choose another date.'], off: ['इस दिन डॉक्टर की OPD नहीं है। दूसरी तारीख़ चुनें।', 'The doctor has no OPD that day. Choose another date.'], full: ['इस दिन की सभी जगहें भर गई हैं। दूसरी तारीख़ चुनें।', 'That day is full. Choose another date.'] };
  var ok = {
    name: function () { return f.name.value.trim().length > 1; },
    phone: function () { return !!digits(f.phone.value); },
    date: function () { return !f.date.value ? !f.date.validity.badInput : f.date.value >= today && f.date.value <= f.date.max && !NODAY[day]; },
    consent: function () { return !online || f.consent.checked; }
  };
  var check = function (k) {
    var el = f[k];
    return mark(el, ok[k](), (el.id || 'f' + k) + '-e', k === 'date' && f.date.value && NODAY[day] ? NODAY[day][L] : el.dataset.err);
  };
  var ALL = ['name', 'phone', 'date', 'consent'];
  // Clear an error while typing, not on blur: a message vanishing on blur moves the button from under the tap
  ALL.forEach(function (k) { f[k].addEventListener('input', function () { if (f[k].hasAttribute('aria-invalid')) check(k); }); });

  // Free times for the chosen doctor and day
  var asked = 0, times = function () {
    day = ''; slotBox.hidden = true; f.slot.replaceChildren();
    if (!online || !f.doctor.value || !f.date.value || f.date.value < today) return Promise.resolve();
    var n = ++asked;
    return fetch(api + 'slots.php?doctor=' + encodeURIComponent(f.doctor.value) + '&date=' + f.date.value).then(function (r) { return r.json(); }).then(function (r) {
      if (n !== asked) return;
      day = r.state === 'open' && !r.slots.length ? 'full' : r.state;
      if (NODAY[day]) { check('date'); return; }
      if (f.date.hasAttribute('aria-invalid')) check('date');
      if (day !== 'open') return;
      f.slot.append.apply(f.slot, r.slots.map(function (s) { return h('option', { value: s }, clock(s)); }));
      slotBox.hidden = false;
    }).catch(function () { day = ''; });
  };

  // A chosen department leaves only its own doctors in the list. Options are taken out, not hidden: iPhones show hidden ones.
  var everyone = $$('option', f.doctor);
  var ours = function () {
    var dep = f.dept.value, was = f.doctor.value;
    f.doctor.replaceChildren.apply(f.doctor, everyone.filter(function (o) { return !o.value || !dep || sits(o, dep); }));
    f.doctor.value = was;
    if (f.doctor.selectedIndex < 0) f.doctor.selectedIndex = 0;
    return f.doctor.value !== was;
  };
  f.dept.addEventListener('change', function () { if (ours()) times(); });
  // Choosing a doctor first fills in the department and keeps the full list, so another doctor is still one tap away
  f.doctor.addEventListener('change', function () { var o = f.doctor.selectedOptions[0]; if (o.dataset.dept && !sits(o, f.dept.value)) f.dept.value = o.dataset.dept.split(' ')[0]; times(); });
  window.addEventListener('pageshow', ours);
  ours();
  f.date.addEventListener('change', times);

  openBooking = function () {
    online = true;
    $('.agree', form).hidden = false;
    $('.vid', form).hidden = !live.video;
    $('button span', form).textContent = T('अपॉइंटमेंट भेजें', 'Send request');
    $('button .i', form).remove();
    $('.how', form).textContent = live.autoOk ? T('डॉक्टर और तारीख़ चुनकर भेजने पर अपॉइंटमेंट तुरंत पक्का हो जाता है।', 'Choose a doctor and a date, and your appointment is confirmed at once.') : T('जानकारी सीधे अस्पताल पहुँचेगी। अस्पताल से पुष्टि आने पर ही अपॉइंटमेंट पक्का मानें।', 'Your details go straight to the hospital. The appointment is confirmed only when the hospital replies.');
    times();
  };

  // Without a booking number this is the request itself; with one it only tells the hospital about a saved booking
  var viaWhatsApp = function (r) {
    var lines = [r ? T('नमस्ते, मैंने वेबसाइट से अपॉइंटमेंट लिया है।', 'Hello, I have booked an appointment on the website.') : T('अपॉइंटमेंट का अनुरोध, Noble Care Hospital', 'Appointment request, Noble Care Hospital')];
    var line = function (hi, eng, v) { if (v) lines.push(T(hi, eng) + ': ' + v); };
    if (r) line('बुकिंग नंबर', 'Booking number', r.ref);
    line('मरीज़ का नाम', 'Patient', f.name.value.trim());
    line('मोबाइल', 'Mobile', digits(f.phone.value));
    line('विभाग', 'Department', f.dept.selectedOptions[0].textContent);
    line('डॉक्टर', 'Doctor', f.doctor.value && f.doctor.selectedOptions[0].textContent);
    line('तारीख़', 'Date', f.date.value && dmy(f.date.value));
    if (r) line('समय', 'Time', r.slot && clock(r.slot)); else line('तकलीफ़', 'Problem', f.note.value.trim());
    return 'https://wa.me/' + form.dataset.wa + '?text=' + encodeURIComponent(lines.join('\n'));
  };
  var status = $('.status', form);

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var bad = ALL.filter(function (k) { return !check(k); });
    if (bad.length) { f[bad[0]].focus(); return; }
    if (!online) {
      var url = viaWhatsApp();
      status.replaceChildren(status.dataset.ok + ' ', h('a', { href: url }, status.dataset.link));
      window.open(url, '_blank', 'noopener');
      return;
    }
    var b = $('button[type=submit]', form);
    b.disabled = true;
    status.textContent = T('भेजा जा रहा है…', 'Sending…');
    post('book.php', { name: f.name.value.trim(), phone: digits(f.phone.value), dept: f.dept.value, doctor: f.doctor.value, date: f.date.value, slot: f.slot.value, mode: f.mode.value, note: f.note.value.trim(), consent: '1', website: f.website.value, lang: en ? 'en' : 'hi' }).then(function (r) {
      b.disabled = false;
      if (r.ref) {
        var ok = r.status === 'confirmed';
        var done = h('div', { class: 'form done', tabindex: '-1' }, [h('h3', {}, ok ? T('आपका अपॉइंटमेंट पक्का हो गया', 'Your appointment is confirmed') : T('अनुरोध अस्पताल पहुँच गया', 'Your request has reached the hospital')), h('p', {}, T('आपका बुकिंग नंबर:', 'Your booking number:')), h('p', { class: 'price' }, r.ref),
          ok ? h('p', {}, [f.doctor.selectedOptions[0].textContent, dmy(f.date.value), r.slot && clock(r.slot)].filter(Boolean).join(', ')) : '',
          ok && !r.slot ? h('p', {}, T('डॉक्टर के बैठने का समय आने से पहले ' + CALL + ' पर पूछ लें।', 'Please call ' + CALL + ' before you come to ask the doctor\'s hours.')) : '',
          h('p', {}, ok ? T('इसे लिख लें या स्क्रीनशॉट ले लें। न आ सकें तो ' + CALL + ' पर बता दें।', 'Write it down or take a screenshot. If you cannot come, tell us on ' + CALL + '.') : T('इसे लिख लें या स्क्रीनशॉट ले लें। अस्पताल फ़ोन या WhatsApp पर पुष्टि करेगा, तभी अपॉइंटमेंट पक्का मानें।', 'Write it down or take a screenshot. The hospital will confirm by phone or WhatsApp. Treat it as confirmed only then.')),
          h('p', {}, T('अस्पताल के WhatsApp पर भी बता दें: नीचे का बटन दबाएँ, फिर WhatsApp में "भेजें" दबाएँ।', 'Please also tell the hospital on WhatsApp: tap the button below, then press Send in WhatsApp.')),
          h('a', { class: 'btn main', href: viaWhatsApp(r), target: '_blank', rel: 'noopener' }, T('अस्पताल को WhatsApp करें', 'WhatsApp the hospital')),
          h('a', { class: 'btn line', href: new URL((en ? 'en/' : '') + 'my-appointment.html#' + r.ref, site).href }, T('स्थिति देखें', 'Check status'))]);
        form.replaceWith(done); done.focus();
        return;
      }
      if (r.error === 'slot' || NODAY[r.error]) {
        status.textContent = r.error === 'slot' ? T('यह समय अभी-अभी भर गया। दूसरा समय चुनें।', 'That time was just taken. Please choose another.') : '';
        times();
        return;
      }
      status.textContent = tell(r.error);
    }).catch(function () {
      b.disabled = false;
      status.replaceChildren(T('अभी भेजा नहीं जा सका। ', 'Could not send just now. '), h('a', { href: viaWhatsApp() }, T('WhatsApp पर भेजें', 'Send on WhatsApp')));
    });
  });
})();
