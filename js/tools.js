/* Noble Care Hospital: the health tools. Nothing typed here leaves the phone. */
(function () {
  'use strict';
  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };
  var en = document.documentElement.lang.indexOf('en') === 0;
  var T = function (hi, eng) { return en ? eng : hi; };
  var NS = 'http://www.w3.org/2000/svg';
  var h = function (tag, attrs, kids) {
    var el = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { el.setAttribute(k, attrs[k]); });
    [].concat(kids == null ? [] : kids).forEach(function (c) { if (c) el.append(c); });
    return el;
  };
  var g = function (tag, attrs, text) {
    var el = document.createElementNS(NS, tag);
    Object.keys(attrs).forEach(function (k) { el.setAttribute(k, attrs[k]); });
    if (text != null) el.textContent = text;
    return el;
  };
  var ICON = { ok: 'M20 6 9 17l-5-5', mid: 'M12 8v5M12 16.5v.1M12 3a9 9 0 1 0 0 18a9 9 0 0 0 0-18z', bad: 'M12 9v4M12 17v.1M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z' };
  var ico = function (d) { var s = g('svg', { class: 'i', viewBox: '0 0 24 24', 'aria-hidden': 'true' }); s.append(g('path', { d: d })); return s; };

  // ---- phone memory ----
  var load = function (k, none) { try { return JSON.parse(localStorage.getItem('nch-' + k)) || none; } catch (e) { return none; } };
  var save = function (k, v) { try { localStorage.setItem('nch-' + k, JSON.stringify(v)); } catch (e) { /* private mode */ } };
  var wipe = function (k, done) {
    var b = $('[data-wipe]');
    if (b) b.addEventListener('click', function () {
      if (!confirm(T('इस फ़ोन से यह सारी जानकारी मिटा दें?', 'Delete all of this from this phone?'))) return;
      try { localStorage.removeItem('nch-' + k); } catch (e) { /* private mode */ }
      done();
    });
  };

  // ---- dates ----
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var iso = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
  var day = function (v) { var p = v.split('-'); return new Date(p[0], p[1] - 1, p[2], 12); }; // noon: clock changes cannot move the day
  var plus = function (d, n) { var x = new Date(d); x.setDate(x.getDate() + n); return x; };
  var months = function (d, n) { var x = new Date(d), w = x.getDate(); x.setDate(1); x.setMonth(x.getMonth() + n); x.setDate(Math.min(w, new Date(x.getFullYear(), x.getMonth() + 1, 0).getDate())); return x; };
  var now = function () { return day(iso(new Date())); };
  var gap = function (a, b) { return Math.round((b - a) / 864e5); };
  var say = function (d, short) { return d.toLocaleDateString(T('hi-IN-u-nu-latn', 'en-IN'), short ? { day: 'numeric', month: 'short' } : { day: 'numeric', month: 'long', year: 'numeric' }); };
  var week = function (d) { return d.toLocaleDateString(T('hi-IN', 'en-IN'), { weekday: 'long' }); };
  var limit = function (id, from, to) { var i = $('#' + id); if (from) i.min = iso(from); if (to) i.max = iso(to); };

  // ---- the answer box: ok, mid (see a doctor) or bad (come now) ----
  var CALL = $('.bar-em').getAttribute('href'), PHONE = $('.bar-em b').textContent, BOOK = $('.site .book').getAttribute('href');
  var box = function (how, title, lines, btn) {
    var kids = [h('p', { class: 'vt' }, title)].concat([].concat(lines || []).map(function (l) { return typeof l === 'string' ? h('p', {}, l) : l; }));
    if (btn === undefined) btn = how === 'ok' ? '' : how;
    if (btn === 'bad') kids.push(h('p', { class: 'cta noprint' }, [h('a', { class: 'btn red', href: CALL }, h('span', {}, [T('अभी कॉल करें: ', 'Call now: '), h('span', { class: 'nb' }, PHONE)])), h('a', { class: 'btn line', href: 'tel:108' }, '108')]));
    if (btn === 'mid') kids.push(h('p', { class: 'cta noprint' }, [h('a', { class: 'btn main sm', href: BOOK }, T('अपॉइंटमेंट लें', 'Book appointment')), h('a', { class: 'btn line sm', href: CALL }, T('कॉल करें', 'Call'))]));
    return h('div', { class: 'verdict ' + how }, [ico(ICON[how]), h('div', {}, kids)]);
  };
  var big = function (s) { return h('p', { class: 'price' }, s); };
  var hint = function (s) { return h('p', { class: 'hint' }, s); };
  var put = function (res, kids) { res.replaceChildren.apply(res, [].concat(kids).filter(Boolean)); res.scrollIntoView({ block: 'nearest' }); };
  var val = function (f, n) { var e = f.elements[n]; return e ? e.value : ''; };
  var has = function (f, n) { return !!$('[name="' + n + '"]:checked', f); };
  var metre = function (f) { return (+val(f, 'ft') * 12 + +val(f, 'in')) * 0.0254; };
  var r50 = function (n) { return Math.round(n / 50) * 50; };

  // ---- sound ----
  var audio = null;
  var beep = function (hz, ms) {
    try {
      audio = audio || new (window.AudioContext || window.webkitAudioContext)(); if (audio.state === 'suspended') audio.resume();
      var o = audio.createOscillator(), v = audio.createGain(), t = audio.currentTime;
      o.frequency.value = hz; o.type = 'square'; v.gain.setValueAtTime(0.25, t); v.gain.exponentialRampToValueAtTime(0.001, t + ms / 1000);
      o.connect(v); v.connect(audio.destination); o.start(t); o.stop(t + ms / 1000);
    } catch (e) { /* no sound: the count on the screen still works */ }
  };
  var lock = null, awake = function (on) { // keep the screen on while a timer runs
    try { if (on && navigator.wakeLock) navigator.wakeLock.request('screen').then(function (l) { lock = l; }, function () {}); else if (lock) { lock.release(); lock = null; } } catch (e) { /* not supported */ }
  };

  // ---- a small line chart ----
  // rows: [{name, cls, pts:[[x,y]…]}], opts: {x:[from,to], y:[from,to], xt:[[x,label]…], yt:[…], band:[lower pts, upper pts], unit, label}
  var chart = function (rows, o) {
    var W = Math.max(300, Math.min(640, document.documentElement.clientWidth - 86)), H = W < 480 ? 250 : 300, L = 42, R = o.right || 86, U = 16, D = 34; // drawn at its real size, so the letters stay readable
    var X = function (v) { return L + (v - o.x[0]) / ((o.x[1] - o.x[0]) || 1) * (W - L - R); }, Y = function (v) { return H - D - (v - o.y[0]) / (o.y[1] - o.y[0]) * (H - U - D); };
    var line = function (p) { return p.map(function (a, i) { return (i ? 'L' : 'M') + X(a[0]).toFixed(1) + ' ' + Y(a[1]).toFixed(1); }).join(''); };
    var s = g('svg', { class: 'chart', viewBox: '0 0 ' + W + ' ' + H, role: 'img', 'aria-label': o.label });
    if (o.band) s.append(g('path', { class: 'area', d: line(o.band[1]) + line(o.band[0].slice().reverse()).replace('M', 'L') + 'Z' }));
    o.yt.forEach(function (v) { s.append(g('path', { class: 'grid', d: 'M' + L + ' ' + Y(v) + 'H' + (W - R) }), g('text', { x: L - 8, y: Y(v) + 5, 'text-anchor': 'end' }, v)); });
    o.xt.forEach(function (t) { s.append(g('text', { x: X(t[0]), y: H - 10, 'text-anchor': 'middle' }, t[1])); });
    var ends = [];
    rows.forEach(function (r) {
      if (!r.pts.length) return;
      if (r.pts.length > 1) s.append(g('path', { class: 'ln ' + r.cls, d: line(r.pts) }));
      if (r.dots) r.pts.forEach(function (p) { var c = g('circle', { class: 'dot ' + r.cls, cx: X(p[0]), cy: Y(p[1]), r: 5 }); c.append(g('title', {}, r.name + ': ' + p[1] + ' ' + o.unit + (p[2] ? ', ' + p[2] : ''))); s.append(c); });
      ends.push([Y(r.pts[r.pts.length - 1][1]) + 5, r.name, X(r.pts[r.pts.length - 1][0]) + 11]);
    });
    ends.sort(function (a, b) { return a[0] - b[0]; }).forEach(function (e, i) { if (i && e[0] - ends[i - 1][0] < 18) e[0] = ends[i - 1][0] + 18; s.append(g('text', { class: 'end', x: e[2], y: e[0] }, e[1])); });
    return s;
  };
  var steps = function (lo, hi, n) { // round axis marks around the values
    var raw = (hi - lo) / n || 1, m = Math.pow(10, Math.floor(Math.log10(raw))), st = [1, 2, 5, 10].map(function (k) { return k * m; }).filter(function (k) { return k >= raw; })[0], o = [];
    for (var v = Math.floor(lo / st) * st; v < hi + st; v += st) o.push(+v.toFixed(2));
    return o;
  };

  var RUN = {
    // ---- mother and child ----
    vaccines: function (f, res, set) {
      limit('dob', months(now(), -204), now());
      return function () {
        var d = day(val(f, 'dob')), t = now(), next = false, who = val(f, 'who').trim();
        put(res, [h('h2', {}, who ? T(who + ' के टीके', "Vaccines for " + who) : T('टीकों का कैलेंडर', 'Vaccine calendar')), hint(T('जन्म: ', 'Born: ') + say(d)),
          h('ol', { class: 'plan ticklist' }, set.map(function (r) {
            var on = r[0] === 'w' ? plus(d, r[1] * 7) : months(d, r[1] * (r[0] === 'y' ? 12 : 1)), past = on < t, tag = '';
            if (past) tag = T('तारीख़ निकल चुकी है। कार्ड में देख लें कि लगा है या नहीं।', 'This date has passed. Check the card to see if it was given.');
            else if (!next) { next = true; tag = T('अगला टीका', 'Next vaccine'); }
            return h('li', past ? { class: 'past' } : tag ? { class: 'next' } : {}, [h('i', { class: 'sq', 'aria-hidden': 'true' }), h('b', {}, say(on) + (tag && !past ? ' · ' + tag : '')), h('span', {}, r[2]), h('small', {}, r[3]), past ? h('small', {}, tag) : null]);
          })), printBtn()]);
      };
    },
    weeks: function (f, res, set) {
      var range = function () { var due = val(f, 'how') === 'due'; limit('day', due ? plus(now(), -14) : plus(now(), -294), due ? plus(now(), 280) : now()); $('[for=day]').textContent = due ? T('प्रसव की तारीख़', 'Due date') : T('आख़िरी माहवारी का पहला दिन', 'First day of the last period'); };
      f.addEventListener('change', range); range();
      return function () {
        var a = day(val(f, 'day')); if (val(f, 'how') === 'due') a = plus(a, -280);
        var w = Math.floor(gap(a, now()) / 7), d = gap(a, now()) % 7;
        var show = function (k) {
          var r = set.weeks.filter(function (x) { return k >= x[0] && k <= x[1]; })[0];
          var plan = set.plan.filter(function (x) { return k >= x[0] && k <= x[1]; }).map(function (x) { return x[2]; });
          var step = function (n, label) { var b = h('button', { type: 'button', class: 'btn line sm' }, label); if (k + n < 4 || k + n > 42) b.disabled = true; b.addEventListener('click', function () { show(k + n); }); return b; };
          put(res, [big(k === w ? T('आज ' + w + ' हफ़्ते और ' + d + ' दिन', w + ' weeks and ' + d + ' days today') : T('हफ़्ता ' + k, 'Week ' + k)), hint(T('प्रसव की संभावित तारीख़: ', 'Expected due date: ') + say(plus(a, 280))),
            k < 4 ? h('p', {}, T('अभी बहुत शुरुआत है। गर्भ की जाँच करा लें और फ़ोलिक एसिड के लिए डॉक्टर से मिलें।', 'It is very early. Take a pregnancy test and ask a doctor about folic acid.')) : r ? h('dl', { class: 'facts-l' }, [[T('बच्चा कितना बड़ा', 'Size of the baby'), r[2]], [T('क्या बन रहा है', 'What is developing'), r[3]], [T('आप क्या करें', 'What you can do'), r[4]]].concat(plan.length ? [[T('जाँच', 'Check-up'), plan.join(' ')]] : []).map(function (x) { return h('div', {}, [h('dt', {}, x[0]), h('dd', {}, x[1])]); })) : box('mid', T('तारीख़ निकल चुकी है', 'The due date has passed'), T('आज ही डॉक्टर से मिलें।', 'See your doctor today.')),
            k >= 4 ? h('p', { class: 'cta' }, [step(-1, T('पिछला हफ़्ता', 'Previous week')), step(1, T('अगला हफ़्ता', 'Next week'))]) : null]);
        };
        show(w);
      };
    },
    fertile: function (f, res) {
      limit('lmp2', plus(now(), -90), now());
      return function () {
        var c = +val(f, 'cycle'), p = day(val(f, 'lmp2')), rows = [], odd = c < 21 || c > 35;
        while (plus(p, c) < now()) p = plus(p, c);
        for (var i = 0; i < 3; i++) { var n = plus(p, c * (i + 1)), o = plus(n, -14); rows.push(h('li', {}, [h('b', {}, T('गर्भ की संभावना: ', 'Fertile days: ') + say(plus(o, -5), 1) + T(' से ', ' to ') + say(plus(o, 1), 1)), h('span', {}, T('अगली माहवारी लगभग ', 'Next period around ') + say(n))])); }
        put(res, [odd ? box('mid', T('माहवारी का अंतर सामान्य से अलग है', 'Your cycle is outside the usual range'), T('21 दिन से कम या 35 दिन से ज़्यादा का अंतर बार-बार हो तो महिला रोग डॉक्टर को दिखाएँ। नीचे का अंदाज़ा कम भरोसेमंद है।', 'If periods often come under 21 or over 35 days apart, see a gynaecologist. The estimate below is less reliable.')) : null, h('ol', { class: 'plan' }, rows)]);
      };
    },
    kicks: function (el) {
      var KEY = 'kicks', s = load(KEY, { now: [], old: [] }), n = $('.big-n b', el), when = $('.when-n', el), res = $('.result', el), old = $('.old', el);
      var mins = function (ms) { var m = Math.max(1, Math.round(ms / 6e4)); return m < 60 ? T(m + ' मिनट', m + ' min') : T(Math.floor(m / 60) + ' घंटे ' + m % 60 + ' मिनट', Math.floor(m / 60) + ' h ' + m % 60 + ' min'); };
      var at = function (t) { return new Date(t).toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' }); };
      var draw = function () {
        var k = s.now, first = k[0], done = k.length >= 10, late = first && !done && Date.now() - first > 72e5;
        n.textContent = k.length; when.textContent = first ? T('शुरू: ', 'Started: ') + at(first) + ' · ' + mins((done ? k[9] : Date.now()) - first) : T('पहली हलचल पर बटन दबाएँ।', 'Tap the button at the first movement.');
        res.replaceChildren.apply(res, done ? [box('ok', T('10 हलचल हुईं, ' + mins(k[9] - first) + ' में', '10 movements in ' + mins(k[9] - first)), T('अगर यह रोज़ से बहुत ज़्यादा समय है, या हलचल कमज़ोर लगे, तो फिर भी आज ही दिखाएँ।', 'If this took much longer than usual, or the movements feel weak, still come today.'))]
          : late ? [box('bad', T('2 घंटे में 10 हलचल नहीं हुईं', 'Fewer than 10 movements in 2 hours'), T('इंतज़ार न करें। अभी कॉल करके अस्पताल आएँ।', 'Do not wait. Call now and come to the hospital.'))] : []);
        old.replaceChildren.apply(old, s.old.length ? [h('h2', {}, T('पिछली गिनतियाँ', 'Earlier counts')), h('ul', { class: 'plan' }, s.old.map(function (o) { return h('li', {}, [h('b', {}, say(new Date(o[0])) + ', ' + at(o[0])), h('span', {}, T(o[1] + ' हलचल, ' + mins(o[2]) + ' में', o[1] + ' movements in ' + mins(o[2])))]); }))] : []);
      };
      var keep = function () { save(KEY, s); draw(); };
      $('.tap', el).addEventListener('click', function () { if (s.now.length < 10) s.now.push(Date.now()); if (navigator.vibrate) navigator.vibrate(30); keep(); });
      $('[data-undo]', el).addEventListener('click', function () { s.now.pop(); keep(); });
      $('[data-new]', el).addEventListener('click', function () { var k = s.now; if (k.length > 1) s.old = [[k[0], k.length, k[k.length - 1] - k[0]]].concat(s.old).slice(0, 7); s.now = []; keep(); });
      wipe(KEY, function () { s = { now: [], old: [] }; draw(); });
      draw(); setInterval(draw, 20000);
    },
    growth: function (f, res, set) {
      limit('dob', plus(months(now(), -60), 1), now());
      return function () {
        var b = day(val(f, 'dob')), m = Math.min(60, gap(b, now()) / 30.4375), sex = val(f, 'sex'), child = T('आपका बच्चा', 'Your child');
        var at = function (t) { var i = Math.min(59, Math.floor(m)), q = m - i; return t[i].map(function (v, k) { return v + (t[i + 1][k] - v) * q; }); };
        var z = function (v, p) { return Math.abs(p[0]) < 1e-6 ? Math.log(v / p[1]) / p[2] : (Math.pow(v / p[1], p[0]) - 1) / (p[0] * p[2]); };
        var inv = function (s, p) { return Math.abs(p[0]) < 1e-6 ? p[1] * Math.exp(p[2] * s) : p[1] * Math.pow(1 + p[0] * p[2] * s, 1 / p[0]); };
        var part = function (key, v, unit, name) {
          var t = set[key + sex], p = at(t), s = z(v, p), rng = inv(-2, p).toFixed(1) + T(' से ', ' to ') + inv(2, p).toFixed(1) + ' ' + unit, end = m < 22 ? 24 : 60, xs = [];
          for (var i = 0; i <= end; i++) xs.push(i);
          var curve = function (k) { return xs.map(function (i) { return [i, inv(k, t[i])]; }); }, lo = curve(-2), hi = curve(2), yt = steps(Math.min(lo[0][1], v), Math.max(hi[end][1], v), 5);
          if (s < -6 || s > 6) return box('mid', T(name + ' की नाप सही नहीं लग रही', 'The ' + name + ' does not look right'), T('नाप और जन्म की तारीख़ एक बार फिर देख लें।', 'Please check the measurement and the date of birth.'), '');
          var w = key === 'w', how = s < -3 ? 'bad' : s < -2 || (w && s > 2) ? 'mid' : 'ok';
          var line = s < -3 ? T(name + ' उम्र के हिसाब से बहुत कम है। जल्दी डॉक्टर को दिखाएँ।', 'The ' + name + ' is very low for this age. See a doctor soon.') : s < -2 ? T(name + ' उम्र के हिसाब से कम है। डॉक्टर को दिखाएँ।', 'The ' + name + ' is low for this age. See a doctor.') : w && s > 2 ? T('वज़न उम्र के हिसाब से ज़्यादा है। लंबाई के साथ मिलाकर डॉक्टर बताएँगे।', 'The weight is high for this age. A doctor will judge it together with the height.') : T(name + ' इस उम्र की सामान्य सीमा में है।', 'The ' + name + ' is in the usual range for this age.');
          return [box(how, line, T('इस उम्र में आम तौर पर: ', 'Usual at this age: ') + rng, how === 'ok' ? '' : 'mid'),
            chart([{ name: T('औसत', 'Average'), cls: 'soft', pts: curve(0) }, { name: child, cls: 'ink', dots: 1, pts: [[m, v]] }], { x: [0, end], y: [yt[0], yt[yt.length - 1]], yt: yt, xt: (end === 24 ? [0, 6, 12, 18, 24] : [0, 12, 24, 36, 48, 60]).map(function (i) { return [i, i]; }), band: [lo, hi], unit: unit, right: 92, label: line + ' ' + T('सामान्य सीमा: ', 'Usual range: ') + rng }), hint(T('नीचे उम्र महीनों में, बाईं ओर ' + unit + '। रंगीन पट्टी सामान्य सीमा है।', 'Age in months along the bottom, ' + unit + ' on the left. The shaded band is the usual range.'))];
        };
        var o = [big(T('उम्र: ', 'Age: ') + (m < 1 ? T(gap(b, now()) + ' दिन', gap(b, now()) + ' days') : T(Math.floor(m) + ' महीने', Math.floor(m) + ' months')))].concat(part('w', +val(f, 'kg'), T('किलो', 'kg'), T('वज़न', 'weight')));
        if (val(f, 'cm')) o = o.concat(part('l', +val(f, 'cm'), T('सेमी', 'cm'), T('लंबाई', 'height')));
        put(res, o);
      };
    },

    // ---- blood pressure and sugar ----
    bp: function (f, res) {
      return function () {
        var s = +val(f, 'sys'), d = +val(f, 'dia'), top = s + '/' + d;
        if (d >= s) return put(res, box('mid', T('नंबर उलटे लग रहे हैं', 'The numbers look swapped'), T('पहले खाने में बड़ा (ऊपर का) नंबर लिखें।', 'Write the bigger (upper) number first.'), ''));
        if (has(f, 'sign')) return put(res, box('bad', T('अभी अस्पताल आएँ', 'Come to the hospital now'), T('ये लक्षण BP के किसी भी नंबर के साथ गंभीर हो सकते हैं। OPD का इंतज़ार न करें।', 'These signs can be serious whatever the BP number is. Do not wait for the OPD.')));
        if (has(f, 'preg') && (s >= 140 || d >= 90)) return put(res, s >= 160 || d >= 110 ? box('bad', T(top + ': गर्भावस्था में यह ख़तरनाक है', top + ': this is dangerous in pregnancy'), T('अभी कॉल करके अस्पताल आएँ, तकलीफ़ न हो तब भी।', 'Call now and come, even if you feel fine.')) : box('bad', T(top + ': गर्भावस्था में BP बढ़ा हुआ है', top + ': high for pregnancy'), T('आज ही डॉक्टर को दिखाएँ। सिरदर्द, धुंधला दिखना, पेट के ऊपर दर्द या सूजन हो तो तुरंत आएँ।', 'See a doctor today. Come at once for headache, blurred vision, upper belly pain or swelling.')));
        put(res, s >= 180 || d >= 110 ? box('bad', T(top + ': BP बहुत बढ़ा हुआ है', top + ': very high'), [T('5 मिनट शांत बैठकर दोबारा नापें। फिर भी इतना ही हो तो आज ही डॉक्टर को दिखाएँ।', 'Sit quietly for 5 minutes and measure again. If it is still this high, see a doctor today.'), T('सीने में दर्द, साँस की तकलीफ़, तेज़ सिरदर्द या कमज़ोरी हो तो तुरंत अस्पताल आएँ।', 'Come at once for chest pain, trouble breathing, bad headache or weakness.')])
          : s >= 140 || d >= 90 ? box('mid', T(top + ': BP बढ़ा हुआ है', top + ': high'), T('कुछ दिन सुबह-शाम नापकर लिखें और इसी हफ़्ते डॉक्टर को दिखाएँ। नमक कम करें।', 'Measure morning and evening for a few days, write it down and see a doctor this week. Cut down on salt.'))
          : s >= 130 || d >= 85 ? box('mid', T(top + ': थोड़ा ऊपर है', top + ': a little high'), T('नमक, तंबाकू और वज़न घटाएँ, रोज़ आधा घंटा चलें। महीने भर में फिर नापें।', 'Cut salt, tobacco and extra weight, and walk half an hour daily. Measure again within a month.'), '')
          : s < 90 || d < 60 ? box('mid', T(top + ': BP कम है', top + ': low'), T('कई लोगों में यह सामान्य होता है। चक्कर, कमज़ोरी या बेहोशी लगे तो लेट जाएँ, पानी पिएँ और डॉक्टर को दिखाएँ।', 'This is normal for some people. If you feel dizzy, weak or faint, lie down, drink water and see a doctor.'))
          : box('ok', T(top + ': BP सामान्य है', top + ': normal'), T('साल में कम से कम एक बार जँचवाते रहें। दवा चल रही हो तो उसे बंद न करें।', 'Check it at least once a year. If you take BP medicine, do not stop it.')));
      };
    },
    sugar: function (f, res) {
      var i = $('#val'), type = $('#type');
      var range = function () { var a = type.value === 'a1c'; i.min = a ? 3 : 10; i.max = a ? 20 : 900; i.placeholder = a ? '5.6' : '100'; };
      f.addEventListener('change', range); window.addEventListener('pageshow', range); range(); // pageshow: the browser may bring back an earlier choice
      return function () {
        var v = +val(f, 'val'), k = val(f, 'type'), dm = val(f, 'known') === '1', a = k === 'a1c', top = v + (a ? '%' : ' mg/dL'), preg = has(f, 'preg'), old = T('यह लक्ष्य आम लोगों के लिए है। आपका लक्ष्य आपके डॉक्टर तय करते हैं।', 'This is a general target. Your own target is set by your doctor.');
        if (!a && v < 70) return put(res, box('bad', T(top + ': शुगर बहुत कम है', top + ': too low'), [T('होश में हों तो अभी 3 चम्मच चीनी या ग्लूकोज़ पानी में घोलकर दें। 15 मिनट बाद फिर नापें, कम हो तो दोबारा दें। ठीक होने पर खाना खिलाएँ।', 'If awake, give 3 teaspoons of sugar or glucose in water now. Measure again after 15 minutes and repeat if still low. Then give food.'), T('बेहोश हों या निगल न पाएँ तो मुँह में कुछ न दें, तुरंत अस्पताल लाएँ।', 'If unconscious or unable to swallow, give nothing by mouth and come to the hospital at once.')]));
        if (has(f, 'sign')) return put(res, box('bad', T('अभी अस्पताल आएँ', 'Come to the hospital now'), T('शुगर के मरीज़ में ये लक्षण गंभीर हो सकते हैं। पानी पिलाते रहें, अगर होश में हों।', 'These signs can be serious in diabetes. Keep giving water if the person is awake.')));
        if (!a && v >= 300) return put(res, box('bad', T(top + ': शुगर बहुत ज़्यादा है', top + ': very high'), T('आज ही डॉक्टर को दिखाएँ। पानी पीते रहें। उल्टी, तेज़ साँस या सुस्ती हो तो तुरंत आएँ।', 'See a doctor today and keep drinking water. Come at once for vomiting, fast breathing or drowsiness.')));
        if (preg) {
          if (a) return put(res, box('mid', T('गर्भावस्था में HbA1c काफ़ी नहीं है', 'HbA1c is not enough in pregnancy'), T('खाली पेट और खाने के 2 घंटे बाद की शुगर जँचवाएँ और डॉक्टर को दिखाएँ।', 'Have your fasting and 2-hour sugar tested and see your doctor.')));
          return put(res, v >= (k === 'fast' ? 95 : k === 'after' ? 120 : 140) ? box('mid', T(top + ': गर्भावस्था के लिए ज़्यादा है', top + ': high for pregnancy'), T('गर्भ में शुगर की सीमा कम होती है। इसी हफ़्ते, जल्दी से जल्दी, डॉक्टर को दिखाएँ।', 'The limits are lower in pregnancy. See your doctor as soon as you can this week.')) : box('ok', T(top + ': गर्भावस्था के लिए ठीक है', top + ': fine for pregnancy'), T('24 से 28 हफ़्ते के बीच शुगर की जाँच फिर भी ज़रूर कराएँ।', 'Still have the sugar test between 24 and 28 weeks.')));
        }
        if (dm) {
          var goal = { fast: [80, 130], after: [0, 180], any: [0, 180], a1c: [0, 7] }[k];
          return put(res, v > goal[1] || (a && v === 7) ? box('mid', T(top + ': लक्ष्य से ऊपर है', top + ': above target'), [T('आम लक्ष्य: ', 'Usual target: ') + { fast: '80-130 mg/dL', after: T('180 mg/dL से कम', 'below 180 mg/dL'), any: T('180 mg/dL से कम', 'below 180 mg/dL'), a1c: T('7% से कम', 'below 7%') }[k], T('खाना, दवा का समय और पैदल चलना देखें। बार-बार ऊपर रहे तो डॉक्टर को दिखाएँ।', 'Look at food, medicine times and walking. If it often stays high, see your doctor.'), old])
            : box('ok', T(top + ': लक्ष्य के अंदर है', top + ': within target'), [T('दवा और खानपान ऐसे ही जारी रखें।', 'Continue your medicine and diet.'), old]));
        }
        var lim = { fast: [100, 126], after: [140, 200], any: [140, 200], a1c: [5.7, 6.5] }[k];
        put(res, v >= lim[1] ? box('mid', T(top + ': शुगर की बीमारी हो सकती है', top + ': diabetes is possible'), T('इसी हफ़्ते डॉक्टर को दिखाएँ। पक्का करने के लिए लैब में दोबारा जाँच होती है।', 'See a doctor this week. A second lab test is done to confirm it.'))
          : v >= lim[0] ? box('mid', k === 'any' ? T(top + ': खाली पेट की जाँच करा लें', top + ': get a fasting test') : T(top + ': शुगर की शुरुआत हो सकती है (प्रीडायबिटीज़)', top + ': early raised sugar (prediabetes) is possible'), T('वज़न घटाने, रोज़ चलने और मीठा कम करने से यह अक्सर ठीक हो जाता है। डॉक्टर से मिलकर जाँच का समय तय करें।', 'Losing weight, walking daily and cutting sweets often bring it back. Ask a doctor when to test again.'))
          : box('ok', T(top + ': सामान्य है', top + ': normal'), T('30 साल से ऊपर हों, वज़न ज़्यादा हो या परिवार में शुगर हो तो साल में एक बार जाँच कराएँ।', 'If you are over 30, overweight or have diabetes in the family, test once a year.')));
      };
    },
    diary: function (f, res) {
      var KEY = 'diary', all = load(KEY, []), out = $('#diary'); limit('d1', months(now(), -24), now()); $('#d1').value = iso(new Date());
      var draw = function () {
        all.sort(function (a, b) { return a.d < b.d ? 1 : a.d > b.d ? -1 : b.t - a.t; });
        if (!all.length) { out.replaceChildren(hint(T('अभी कोई रीडिंग नहीं लिखी है। पहली रीडिंग ऊपर लिखें।', 'No readings yet. Add the first one above.'))); return; }
        var line = all.slice(0, 60).reverse(), kids = [], x0 = day(line[0].d), xs = function (r) { return gap(x0, day(r.d)); }, x1 = Math.max(1, xs(line[line.length - 1]));
        var one = function (title, unit, rows) {
          var pts = [].concat.apply([], rows.map(function (r) { return r.pts; })); if (pts.length < 2) return;
          var ys = pts.map(function (p) { return p[1]; }), yt = steps(Math.min.apply(0, ys) - 5, Math.max.apply(0, ys) + 5, 4);
          kids.push(h('h2', {}, title), chart(rows, { x: [0, x1], y: [yt[0], yt[yt.length - 1]], yt: yt, xt: [[0, say(x0, 1)], [x1, say(plus(x0, x1), 1)]], unit: unit, right: 92, label: title + T('। पूरे आँकड़े नीचे की तालिका में हैं।', '. All values are in the table below.') }));
        };
        var row = function (k) { return line.filter(function (r) { return r[k]; }).map(function (r) { return [xs(r), r[k], say(day(r.d), 1)]; }); };
        one('BP (mmHg)', 'mmHg', [{ name: T('ऊपर का', 'Upper'), cls: 'c1', dots: 1, pts: row('s') }, { name: T('नीचे का', 'Lower'), cls: 'c2', dots: 1, pts: row('l') }]);
        one(T('शुगर (mg/dL)', 'Sugar (mg/dL)'), 'mg/dL', [{ name: T('खाली पेट', 'Fasting'), cls: 'c1', dots: 1, pts: row('f') }, { name: T('खाने के बाद', 'After food'), cls: 'c2', dots: 1, pts: row('p') }]);
        var tb = h('tbody', {}, all.map(function (r) {
          var x = h('button', { type: 'button', class: 'del', 'aria-label': T('हटाएँ, ', 'Remove, ') + say(day(r.d)) }, ico('M18 6 6 18M6 6l12 12')); x.addEventListener('click', function () { all.splice(all.indexOf(r), 1); save(KEY, all); draw(); });
          return h('tr', {}, [h('td', {}, say(day(r.d), 1)), h('td', {}, r.s ? r.s + '/' + r.l : ''), h('td', {}, r.f ? String(r.f) : ''), h('td', {}, r.p ? String(r.p) : ''), h('td', { class: 'noprint' }, x)]);
        }));
        kids.push(h('div', { class: 'scroll', tabindex: '0', role: 'group', 'aria-label': T('रीडिंग की तालिका', 'Table of readings') }, h('table', { class: 'grid-t' }, [h('thead', {}, h('tr', {}, [T('तारीख़', 'Date'), 'BP', T('शुगर, खाली पेट', 'Sugar, fasting'), T('शुगर, खाने के बाद', 'Sugar, after food')].map(function (t) { return h('th', { scope: 'col' }, t); }).concat(h('td', { class: 'noprint' })))), tb])));
        out.replaceChildren.apply(out, kids);
      };
      wipe(KEY, function () { all = []; draw(); }); draw();
      return function () {
        var s = +val(f, 's1'), l = +val(f, 's2'), v = +val(f, 'g1'), r = { d: val(f, 'd1'), t: Date.now() };
        if (!v && !(s && l)) return put(res, box('mid', T('रीडिंग लिखें', 'Enter a reading'), T('BP के दोनों नंबर या शुगर की रीडिंग भरें।', 'Fill in both BP numbers or a sugar reading.'), ''));
        if ((s || l) && !(s > l && l)) return put(res, box('mid', T('BP के नंबर फिर से देखें', 'Check the BP numbers'), T('ऊपर का नंबर बड़ा होता है, और दोनों भरने होते हैं।', 'The upper number is the bigger one, and both are needed.'), ''));
        if (s) { r.s = s; r.l = l; } if (v) r[val(f, 'g2')] = v;
        all.push(r); all = all.slice(-400); save(KEY, all); draw(); ['s1', 's2', 'g1'].forEach(function (k) { $('#' + k).value = ''; }); put(res, h('p', { class: 'status' }, T('लिख लिया।', 'Saved.')));
      };
    },
    risk: function (f, res) {
      return function () {
        var a = +val(f, 'age'), w = +val(f, 'waist') * 2.54, m = val(f, 'sex') === 'm' ? 90 : 80, s = (a < 35 ? 0 : a < 50 ? 20 : 30) + (w < m ? 0 : w < m + 10 ? 10 : 20) + +val(f, 'move') + +val(f, 'fam');
        var top = T('स्कोर ' + s + ' / 100', 'Score ' + s + ' / 100');
        put(res, [big(top), s >= 60 ? box('mid', T('ख़तरा ज़्यादा है', 'High risk'), T('इसी महीने खाली पेट और खाने के बाद की शुगर की जाँच कराएँ। स्कोर ज़्यादा होने का मतलब बीमारी होना नहीं है।', 'Have a fasting and after-food sugar test this month. A high score does not mean you have diabetes.')) : s >= 30 ? box('mid', T('ख़तरा मध्यम है', 'Medium risk'), T('साल में एक बार शुगर की जाँच कराएँ। रोज़ आधा घंटा चलने और कमर घटाने से स्कोर कम होता है।', 'Test your sugar once a year. Walking half an hour daily and a smaller waist lower the score.'), '') : box('ok', T('ख़तरा कम है', 'Low risk'), T('ऐसे ही चलते-फिरते रहें। बहुत प्यास लगे, बार-बार पेशाब आए या वज़न घटे तो फिर भी जाँच कराएँ।', 'Stay active. Still get tested if you are very thirsty, pass urine often or lose weight.'))]);
      };
    },

    // ---- weight and food ----
    calories: function (f, res) {
      return function () {
        var cm = metre(f) * 100, k = +val(f, 'kg'), b = k / Math.pow(cm / 100, 2), n = r50((10 * k + 6.25 * cm - 5 * +val(f, 'age') + (val(f, 'sex') === 'm' ? 5 : -161)) * +val(f, 'act'));
        var fl = val(f, 'sex') === 'm' ? 1500 : 1200;
        put(res, [big(T('लगभग ' + n + ' कैलोरी रोज़', 'About ' + n + ' calories a day')), h('p', {}, T('इतने में वज़न वैसा ही रहता है।', 'This keeps your weight the same.')),
          b >= 23 ? h('p', {}, T('धीरे-धीरे वज़न घटाने के लिए लगभग ' + Math.max(fl, n - 500) + ' से ' + Math.max(fl, n - 300) + ' कैलोरी लें। इससे कम बिना डॉक्टर की सलाह न लें।', 'To lose weight slowly, aim for about ' + Math.max(fl, n - 500) + ' to ' + Math.max(fl, n - 300) + '. Do not go lower without a doctor.').replace(new RegExp(fl + T(' से ', ' to ') + fl), String(fl)))
            : b < 18.5 ? h('p', {}, T('आपका वज़न कम है। कैलोरी घटाएँ नहीं, दाल, दूध, मूँगफली और फल बढ़ाएँ और डॉक्टर से मिलें।', 'You are underweight. Do not cut calories. Add pulses, milk, peanuts and fruit, and see a doctor.')) : h('p', {}, T('आपका वज़न ठीक है, घटाने की ज़रूरत नहीं है।', 'Your weight is healthy. There is no need to lose any.'))]);
      };
    },
    waist: function (f, res) {
      return function () {
        var r = Math.round(+val(f, 'waist') * 2.54 / metre(f)) / 100, half = Math.floor(metre(f) / 0.0254) / 2;
        put(res, [big(T('अनुपात ', 'Ratio ') + r.toFixed(2)), r >= 0.6 ? box('mid', T('पेट की चर्बी का ख़तरा ज़्यादा है', 'High risk from belly fat'), T('शुगर, BP और कोलेस्ट्रॉल की जाँच कराएँ और डॉक्टर से मिलें।', 'Test your sugar, BP and cholesterol and see a doctor.')) : r >= 0.5 ? box('mid', T('ख़तरा बढ़ा हुआ है', 'Raised risk'), T('रोज़ चलें, मीठा और तला कम करें। साल में एक बार शुगर और BP जँचवाएँ।', 'Walk daily and cut sweets and fried food. Check your sugar and BP once a year.'), '') : r >= 0.4 ? box('ok', T('कमर ठीक है', 'Your waist is fine')) : box('ok', T('कमर पतली है', 'Your waist is slim'), T('BMI भी देख लें। वज़न कम हो तो डॉक्टर से मिलें।', 'Check your BMI too. See a doctor if your weight is low.')), hint(T('आसान नियम: कमर लंबाई के आधे से कम रहे। आपके लिए ' + half + ' इंच से कम।', 'Easy rule: keep your waist below half your height. For you, below ' + half + ' inches.'))]);
      };
    },
    water: function (f, res) {
      return function () {
        if (has(f, 'ill')) return put(res, box('mid', T('आपके लिए मात्रा डॉक्टर तय करेंगे', 'Your doctor should set the amount'), T('इन बीमारियों में ज़्यादा पानी नुक़सान कर सकता है। जितना डॉक्टर ने बताया है उतना ही पिएँ।', 'Too much water can harm you in these conditions. Drink only as much as your doctor advised.')));
        var k = Math.min(+val(f, 'kg'), 90), more = 0.5 * (+val(f, 'heat') + +val(f, 'work')), lo = Math.round((k * 0.03 + more) * 2) / 2, hi = Math.min(4.5, Math.max(lo + 0.5, Math.round((k * 0.035 + more * 2) * 2) / 2));
        put(res, [big(T(lo + ' से ' + hi + ' लीटर रोज़', lo + ' to ' + hi + ' litres a day')), h('p', {}, T('यानी लगभग ' + lo * 4 + ' से ' + hi * 4 + ' गिलास (एक गिलास 250 मिली)।', 'That is about ' + lo * 4 + ' to ' + hi * 4 + ' glasses of 250 ml.')), h('p', {}, T('दिन भर में थोड़ा-थोड़ा करके पिएँ, एक साथ बहुत सारा नहीं।', 'Drink a little through the day, not a lot at once.')), +val(f, 'heat') || +val(f, 'work') ? h('p', {}, T('पसीना बहुत आए तो बीच में नमक-चीनी का घोल, छाछ या नींबू पानी भी लें।', 'If you sweat a lot, also have ORS, buttermilk or lemon water with salt.')) : null]);
      };
    },

    // ---- bones ----
    knee: function (f, res) {
      var N = ['walk', 'stairs', 'rise', 'squat', 'night', 'stiff'];
      return function () {
        var s = N.reduce(function (a, n) { return a + +val(f, n); }, 0), bad = N.filter(function (n) { return +val(f, n) >= 2; }).map(function (n) { return $('[name=' + n + ']', f).closest('fieldset').querySelector('legend').textContent; });
        var sum = [h('p', {}, T('घुटना: ', 'Knee: ') + $('[name=side]:checked', f).nextElementSibling.textContent)].concat(bad.length ? [h('p', {}, T('ज़्यादा परेशानी: ', 'Most trouble with: ') + bad.join(', '))] : []);
        put(res, [big(T('अंक ' + s + ' / 18', 'Points ' + s + ' / 18')), has(f, 'red') ? box('bad', T('आज ही डॉक्टर को दिखाएँ', 'See a doctor today'), [T('ये लक्षण चोट, अंदर की टूट-फूट या जोड़ के इन्फ़ेक्शन के हो सकते हैं। पैर पर ज़ोर न डालें।', 'These can be signs of an injury or an infected joint. Keep weight off the leg.')].concat(sum))
          : s >= 7 ? box('mid', T('हड्डी के डॉक्टर को दिखाएँ', 'See a bone and joint doctor'), [T('दर्द रोज़ के काम रोक रहा है। पुराने X-Ray और पर्चे साथ लाएँ।', 'The pain is limiting daily life. Bring old X-rays and prescriptions.')].concat(sum))
          : s >= 3 ? box('mid', T('हल्की से मध्यम परेशानी', 'Mild to moderate trouble'), [T('जाँघ की कसरत करें, वज़न घटाएँ और ज़मीन पर बैठना कम करें। दो हफ़्ते में आराम न मिले तो दिखाएँ।', 'Do thigh exercises, lose extra weight and sit on the floor less. See a doctor if it is no better in two weeks.')].concat(sum)) : box('ok', T('अभी परेशानी बहुत कम है', 'Very little trouble now'), [T('रोज़ चलते रहें और वज़न सही रखें।', 'Keep walking daily and keep a healthy weight.')].concat(sum)), printBtn()]);
      };
    },
    moves: function (el) {
      $$('[data-part]', el).forEach(function (b) { b.addEventListener('click', function () { stop(); $$('[data-part]', el).forEach(function (o) { var on = o === b; o.setAttribute('aria-pressed', on); $('#' + o.dataset.part).hidden = !on; }); }); });
      var clock = null, cur = null;
      var stop = function (msg) { clearInterval(clock); clock = null; awake(false); if (cur) { cur.textContent = T('टाइमर चलाएँ', 'Start timer'); cur.nextElementSibling.textContent = msg || ''; cur = null; } };
      $$('[data-sec]', el).forEach(function (b) {
        b.addEventListener('click', function () {
          var mine = cur === b; stop(); if (mine) return;
          cur = b; b.textContent = T('रोकें', 'Stop'); awake(true); beep(600, 60);
          var hold = +b.dataset.sec, reps = +b.dataset.reps, rep = 1, left = 3, phase = 'ready', out = b.nextElementSibling;
          var tell = function () { out.textContent = phase === 'ready' ? T('तैयार हो जाएँ: ', 'Get ready: ') + left : phase === 'hold' ? T(rep + ' / ' + reps + ' · रुकें: ' + left, rep + ' / ' + reps + ' · Hold: ' + left) : T(rep + ' / ' + reps + ' · ढीला छोड़ें: ' + left, rep + ' / ' + reps + ' · Relax: ' + left); };
          tell(); clock = setInterval(function () {
            left--; if (left > 0) return tell();
            if (phase === 'hold') { if (rep === reps) { beep(880, 400); return stop(T('हो गया, बहुत बढ़िया।', 'Done. Well done.')); } phase = 'rest'; left = 3; beep(500, 120); } else { if (phase === 'rest') rep++; phase = 'hold'; left = hold; beep(880, 120); }
            tell();
          }, 1000);
        });
      });
    },
    falls: function (f, res, set) {
      return function () {
        var on = $$('[name=q]:checked', f), doc = on.some(function (c) { return set[c.value][1]; });
        if (!on.length) return put(res, box('ok', T('अच्छी बात है, कोई बड़ी कमी नहीं मिली', 'Good, no major problem found'), T('6 महीने में एक बार फिर देख लें।', 'Go through the list again in 6 months.')));
        put(res, [big(T(on.length + ' बातें ठीक करनी हैं', on.length + (on.length > 1 ? ' things' : ' thing') + ' to fix')), h('ol', { class: 'plan ticklist' }, on.map(function (c) { return h('li', {}, [h('i', { class: 'sq', 'aria-hidden': 'true' }), h('b', {}, c.nextElementSibling.textContent), h('span', {}, set[c.value][0])]); })), doc ? box('mid', T('डॉक्टर को एक बार दिखाएँ', 'Please see a doctor once'), T('ऊपर की कुछ बातें सेहत से जुड़ी हैं। उनकी वजह पता करना ज़रूरी है।', 'Some of these are about health, and the cause should be found.')) : null]);
      };
    },

    // ---- emergency ----
    stroke: function (f, res) {
      f.addEventListener('change', function () { if (['face', 'arm', 'talk', 'eye'].some(function (n) { return val(f, n) === '1'; })) yes(); });
      var yes = function () {
        put(res, box('bad', T('लकवा हो सकता है। एक मिनट भी न रुकें।', 'This may be a stroke. Do not lose a minute.'), [T('अभी कॉल करें। समय नोट करें: लक्षण कब शुरू हुए। अभी ' + new Date().toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' }) + ' बजे हैं।', 'Call now. Note when the signs began. It is ' + new Date().toLocaleTimeString('en-IN', { hour: 'numeric', minute: '2-digit' }) + ' now.'), T('पहले साढ़े चार घंटे बहुत अहम हैं। अस्पताल फ़ोन पर बताएगा कि यहाँ लाएँ या सीधे बड़े केंद्र ले जाएँ।', 'The first four and a half hours matter most. The hospital will tell you on the phone whether to come here or go to a bigger centre.'), T('कुछ खाने-पीने को न दें, कोई दवा भी नहीं। लक्षण ठीक हो जाएँ तब भी दिखाएँ।', 'Give no food, drink or medicine. Go even if the signs go away.')]));
      };
      return function () {
        if (['face', 'arm', 'talk', 'eye'].some(function (n) { return val(f, n) === '1'; })) return yes();
        put(res, box('mid', T('इन सवालों में लकवे के लक्षण नहीं दिखे', 'These questions do not show signs of a stroke'), T('फिर भी अचानक कमज़ोरी, सुन्नपन, बहुत तेज़ सिरदर्द या बेहोशी हो तो तुरंत अस्पताल आएँ। शक हो तो कॉल करके पूछें।', 'Still, come at once for sudden weakness, numbness, a very bad headache or fainting. If in doubt, call and ask.')));
      };
    },
    beat: function (el) {
      var b = $('.tap', el), n = $('b', el), say = $('.when-n', el), t = null, c = 0, from = 0, next = 0, GAP = 60000 / 110;
      var tick = function () {
        c++; n.textContent = c; el.classList.toggle('on', c % 2); beep(c % 30 === 0 ? 1200 : 880, 70);
        var s = Math.floor((Date.now() - from) / 1000); if (c % 10 === 0) say.textContent = Math.floor(s / 60) + ':' + pad(s % 60) + (s > 110 && s % 120 > 110 ? T(' · अब आदमी बदलें', ' · Change over now') : '');
        next += GAP; t = setTimeout(tick, Math.max(0, next - performance.now())); // from the start time, so the beat does not drift
      };
      b.addEventListener('click', function () {
        if (t) { clearTimeout(t); t = null; awake(false); el.classList.remove('on'); b.textContent = T('ताल फिर शुरू करें', 'Start again'); return; }
        c = 0; from = Date.now(); next = performance.now(); b.textContent = T('रोकें', 'Stop'); say.textContent = T('एक मिनट में 110 बार', '110 per minute'); awake(true); tick();
      });
    },
    card: function (f) {
      var KEY = 'card', N = ['nm', 'ag', 'bg', 'al', 'il', 'md', 'p1', 'n1'], s = load(KEY, {}), out = $('#idcard');
      var LAB = { al: T('एलर्जी', 'Allergies'), il: T('बीमारी', 'Conditions'), md: T('दवाएँ', 'Medicines') };
      var draw = function () {
        var none = T('नहीं लिखा', 'Not given');
        out.replaceChildren(h('p', { class: 'id-top' }, T('इमरजेंसी कार्ड', 'Emergency card')), h('div', { class: 'id-main' }, [h('p', {}, [h('b', {}, s.nm || T('नाम', 'Name')), s.ag ? T(', ' + s.ag + ' साल', ', ' + s.ag + ' years') : null]), h('p', { class: 'id-bg' }, s.bg || '?')]),
          h('dl', {}, ['al', 'il', 'md'].map(function (k) { return h('div', {}, [h('dt', {}, LAB[k]), h('dd', {}, s[k] || none)]); })), h('p', { class: 'id-call' }, [T('घर: ', 'Family: '), h('b', {}, s.p1 || none), s.n1 ? ' (' + s.n1 + ')' : null]), h('p', { class: 'id-foot' }, out.dataset.foot));
      };
      var fillIn = function () { N.forEach(function (k) { f.elements[k].value = s[k] || ''; }); draw(); };
      f.addEventListener('input', function () { N.forEach(function (k) { s[k] = f.elements[k].value.trim(); }); save(KEY, s); draw(); });
      wipe(KEY, function () { s = {}; fillIn(); }); fillIn();
      return function () {};
    },

    // ---- before the visit ----
    where: function (el) {
      var out = $('.found', el);
      $$('[data-to]', el).forEach(function (b) {
        b.setAttribute('aria-pressed', 'false');
        b.addEventListener('click', function () {
          $$('[data-to]', el).forEach(function (o) { o.setAttribute('aria-pressed', o === b); });
          $$('[data-for]', out).forEach(function (v) { v.hidden = v.dataset.for !== b.dataset.to; });
          out.scrollIntoView({ block: 'center' });
        });
      });
    },
    papers: function (el) {
      var res = el.nextElementSibling, sch = $('#sch');
      // Every line of the lists becomes a box to tick
      $$('.papers li, .card > .ticks li').forEach(function (li) { var l = h('label', { class: 'tickbox' }, [h('input', { type: 'checkbox' }), h('span', {}, $('span', li).textContent)]); li.replaceChildren(l); });
      var draw = function () {
        $$('[data-scheme]', el).forEach(function (d) { d.hidden = d.dataset.scheme !== sch.value; });
        var all = $$('.papers [data-scheme]:not([hidden]) input, .card > .ticks input'), n = all.filter(function (i) { return i.checked; }).length;
        res.replaceChildren(h('p', { class: 'status noprint' }, n === all.length ? T('सारे काग़ज़ तैयार हैं।', 'All papers are ready.') : T(all.length + ' में से ' + n + ' काग़ज़ तैयार', n + ' of ' + all.length + ' papers ready')));
      };
      el.closest('.card').addEventListener('change', draw); draw();
    },
    ask: function (f) {
      var KEY = 'ask', N = ['nm', 'pb', 'sn', 'md', 'al', 'own'], s = load(KEY, { q: [] }), out = $('#sheet');
      var draw = function () {
        var rows = N.slice(0, 5).filter(function (k) { return s[k]; }).map(function (k) { return h('div', {}, [h('dt', {}, $('label[for=' + k + ']').firstChild.textContent), h('dd', { class: 'pre' }, s[k])]); });
        var qs = s.q.concat(s.own ? [s.own] : []);
        out.replaceChildren.apply(out, rows.length || qs.length ? [h('h2', {}, T('डॉक्टर के लिए पर्चा', 'Sheet for the doctor')), h('p', { class: 'hint' }, say(new Date()) + ', ' + week(new Date())), h('dl', { class: 'facts-l' }, rows), qs.length ? h('h3', {}, T('मेरे सवाल', 'My questions')) : null, h('ol', { class: 'blank' }, qs.map(function (q) { return h('li', {}, q); }))].filter(Boolean) : [hint(T('ऊपर भरते ही पर्चा यहाँ बनता जाएगा।', 'The sheet appears here as you type.'))]);
      };
      var fillIn = function () { N.forEach(function (k) { f.elements[k].value = s[k] || ''; }); $$('[name=q]', f).forEach(function (c) { c.checked = s.q.indexOf(c.value) >= 0; }); draw(); };
      f.addEventListener('input', function () { N.forEach(function (k) { s[k] = f.elements[k].value.trim(); }); s.q = $$('[name=q]:checked', f).map(function (c) { return c.value; }); save(KEY, s); draw(); });
      wipe(KEY, function () { s = { q: [] }; fillIn(); }); fillIn();
      return function () {};
    },

    // ---- medicines and reports ----
    meds: function (f, res) {
      var KEY = 'meds', s = load(KEY, { nm: '', list: [] }), out = $('#sheet'), AT = [T('सुबह', 'Morning'), T('दोपहर', 'Afternoon'), T('शाम', 'Evening'), T('रात', 'Night')];
      var draw = function () {
        if (!s.list.length) { out.replaceChildren(hint(T('अभी कोई दवा नहीं जुड़ी है।', 'No medicines added yet.'))); return; }
        out.replaceChildren(h('h2', {}, s.nm ? T(s.nm + ' की दवाएँ', 'Medicines for ' + s.nm) : T('दवा का चार्ट', 'Medicine chart')), h('p', { class: 'hint' }, T('तारीख़: ', 'Date: ') + say(new Date())),
          h('div', { class: 'scroll', tabindex: '0', role: 'group', 'aria-label': T('दवा का चार्ट', 'Medicine chart') }, h('table', { class: 'grid-t meds' }, [h('thead', {}, h('tr', {}, [T('दवा', 'Medicine')].concat(AT).map(function (t) { return h('th', { scope: 'col' }, t); }).concat(h('td', { class: 'noprint' })))), h('tbody', {}, s.list.map(function (m, i) {
            var x = h('button', { type: 'button', class: 'del', 'aria-label': T('हटाएँ: ', 'Remove: ') + m.n }, ico('M18 6 6 18M6 6l12 12')); x.addEventListener('click', function () { s.list.splice(i, 1); save(KEY, s); draw(); });
            return h('tr', {}, [h('th', { scope: 'row' }, [m.n, h('small', {}, [m.q, m.f === 'b' ? T('खाने से पहले', 'before food') : m.f === 'a' ? T('खाने के बाद', 'after food') : ''].filter(Boolean).join(', '))])].concat(AT.map(function (t, k) { var on = m.at.indexOf(k) >= 0; return h('td', on ? { class: 'yes' } : {}, on ? [ico(ICON.ok), h('span', { class: 'sr' }, T('लेनी है', 'Take'))] : ''); })).concat(h('td', { class: 'noprint' }, x)));
          }))])));
      };
      $('#dn').required = true;
      $('#nm').value = s.nm; $('#nm').addEventListener('input', function () { s.nm = this.value.trim(); save(KEY, s); draw(); });
      wipe(KEY, function () { s = { nm: '', list: [] }; $('#nm').value = ''; draw(); }); draw();
      return function () {
        var at = $$('[name=at]:checked', f).map(function (c) { return +c.value; });
        if (!at.length) return put(res, box('mid', T('कब लेनी है, यह चुनें', 'Choose when to take it'), '', ''));
        s.list.push({ n: val(f, 'dn').trim(), q: val(f, 'dq').trim(), at: at, f: val(f, 'food') }); save(KEY, s); draw();
        $('#dn').value = $('#dq').value = ''; $$('[name=at]', f).forEach(function (c) { c.checked = false; }); put(res, h('p', { class: 'status' }, T('दवा जुड़ गई। अगली दवा लिखें या नीचे से छापें।', 'Added. Enter the next medicine or print below.'))); $('#dn').focus();
      };
    },
    words: function (el) {
      var w = $('#w'), all = $$('[data-w]', el), out = $('[role=status]', el);
      w.addEventListener('input', function () {
        var q = w.value.trim().toLowerCase(), n = 0;
        all.forEach(function (a) { a.hidden = !!q && a.dataset.w.indexOf(q) < 0; if (!a.hidden) n++; });
        out.textContent = !q ? '' : n ? T(n + ' शब्द मिले', n + ' found') : T('यह शब्द यहाँ नहीं है। रिपोर्ट डॉक्टर को दिखाएँ।', 'This word is not here. Show the report to a doctor.');
      });
    },
    blood: function (f, res) {
      var ALL = ['O-', 'O+', 'A-', 'A+', 'B-', 'B+', 'AB-', 'AB+'];
      var ok = function (from, to) { return (from[from.length - 1] === '-' || to[to.length - 1] === '+') && from.slice(0, -1).replace('O', '').split('').every(function (c) { return to.indexOf(c) >= 0; }); };
      return function () {
        var v = val(f, 'g'), row = function (t, l) { return h('div', {}, [h('h2', {}, t), h('p', { class: 'bgs' }, l.map(function (x) { return h('b', {}, x); }))]); };
        put(res, [big(v), row(T('इनसे ख़ून ले सकते हैं', 'Can receive from'), ALL.filter(function (x) { return ok(x, v); })), row(T('इन्हें ख़ून दे सकते हैं', 'Can give to'), ALL.filter(function (x) { return ok(v, x); }))]);
      };
    }
  };
  var printBtn = function () { var b = h('button', { type: 'button', class: 'btn line sm noprint' }, T('छापें', 'Print')); b.addEventListener('click', function () { window.print(); }); return b; };

  $$('[data-tool]').forEach(function (el) {
    var res = el.matches('form') ? el.nextElementSibling : null, go = RUN[el.dataset.tool](el, res, el.dataset.set ? JSON.parse(el.dataset.set) : null);
    if (go) el.addEventListener('submit', function (e) { e.preventDefault(); go(); });
  });
})();
