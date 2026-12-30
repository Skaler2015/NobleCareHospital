// वेबसाइट बनाने वाली स्क्रिप्ट: node _build/build.mjs [आउटपुट फ़ोल्डर]
// data.mjs + content.mjs से सारे HTML पेज बनाती है। HTML हाथ से न बदलें।
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import * as C from './content.mjs';
import * as M from './health.mjs';
import { toolGroups, tools, toolBody } from './tools.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.dirname(here);
const D = await import(process.env.NCH_DATA ? path.resolve(process.env.NCH_DATA) : './data.mjs');
const out = path.resolve(process.argv[2] || root);
const H = D.hospital;
const icons = JSON.parse(fs.readFileSync(path.join(here, 'icons.json'), 'utf8'));
const voiceWords = JSON.parse(fs.readFileSync(path.join(here, 'voice.json'), 'utf8')); // choices in the complaint form and in the panel
// Statcounter, the visitor counter of the hospital's own account. Its cookie is switched off, as the privacy page says.
// Not on pages where people look up a booking, search an illness, use a health tool, or send an application or a complaint.
const counter = `<!-- Statcounter -->
<script>var sc_project=13384102,sc_invisible=1,sc_security="a6ce9ae1",sc_client_storage="disabled";</script>
<script src="https://www.statcounter.com/counter/counter.js" async></script>
<noscript><div class="statcounter"><a title="Web Analytics Made Easy - Statcounter" href="https://statcounter.com/" target="_blank" rel="noopener"><img class="statcounter" src="https://c.statcounter.com/13384102/0/a6ce9ae1/1/" alt="Web Analytics Made Easy - Statcounter" referrerpolicy="no-referrer-when-downgrade"></a></div></noscript>
<!-- End of Statcounter -->
`;
const uncounted = ['search.html', 'my-appointment.html', 'job-apply.html', 'feedback.html'];
const jobWords = JSON.parse(fs.readFileSync(path.join(here, 'jobs.json'), 'utf8')); // choices in the job form and in the panel

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const icon = (n, cls = '') => `<svg class="i ${cls}" viewBox="0 0 24 24" aria-hidden="true">${icons[n] || n}</svg>`;
const has = (f) => fs.existsSync(path.join(out, f));
const ver = (f) => crypto.createHash('md5').update(fs.readFileSync(path.join(root, f))).digest('hex').slice(0, 8);
const assetVer = { css: ver('css/style.css'), js: ver('js/main.js'), toolCss: ver('css/tools.css'), toolJs: ver('js/tools.js') };
const schemes = C.schemes.filter((s) => D.activeSchemes.includes(s.slug));
const posts = [M.hernia, ...C.posts, ...M.morePosts];
// रोमन हिंदी में खोजने वालों के लिए
const deptWords = { orthopaedics: 'haddi haddi rog ortho bone jod', 'gynaecology-obstetrics': 'mahila stri rog prasuti delivery pregnancy garbh gynae', 'general-surgery': 'operation surgery pathri hernia bawasir', cardiology: 'dil hriday heart bp', 'general-medicine': 'bukhar fever sugar diabetes thyroid kamzori khansi pet physician medicine', haematology: 'khoon ki kami rakt rog blood anaemia anemia platelet hemoglobin thalassemia hematology', physiotherapy: 'physio kasrat lakwa', emergency: 'emergency accident durghatna', 'icu-operation-theatre': 'icu ot operation bharti', 'laboratory-xray': 'lab khoon janch test xray x-ray blood', pharmacy: 'dawa dawai medicine medical store pharmacy timing raat' };
const mapEmbed = `https://www.google.com/maps?q=${encodeURIComponent(H.mapQuery)}&output=embed`;
const mapDir = `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(H.mapQuery)}`;
const WA = `https://wa.me/${H.whatsappNumber}`;

for (const code of D.activeSchemes) if (!C.schemes.some((s) => s.slug === code)) throw new Error(`data.mjs: अनजान योजना कोड "${code}"`);

// ---- Shekhawati-style cusped arch: the shape every photo sits in -----------
const archPath = (() => {
  const bez = (t) => [2 * (1 - t) * t * 8 + t * t * 200, 16 + (1 - t) ** 2 * 190 + 2 * (1 - t) * t * 62];
  const left = [0, 0.27, 0.52, 0.77, 1].map(bez);
  const arc = (a, b) => { const r = (Math.hypot(b[0] - a[0], b[1] - a[1]) * 0.56).toFixed(1); return `A${r} ${r} 0 0 1 ${b[0].toFixed(1)} ${b[1].toFixed(1)}`; };
  const right = left.map(([x, y]) => [400 - x, y]).reverse();
  let d = `M0 500V206`;
  for (let i = 1; i < left.length - 1; i++) d += arc(left[i - 1], left[i]);
  d += `Q168 22 200 0Q232 22 ${right[1][0].toFixed(1)} ${right[1][1].toFixed(1)}`;
  for (let i = 2; i < right.length; i++) d += arc(right[i - 1], right[i]);
  return d + 'V500Z';
})();
const archDef = `<svg width="0" height="0" class="defs" aria-hidden="true"><clipPath id="arch" clipPathUnits="objectBoundingBox" transform="scale(.0025 .002)"><path d="${archPath}"/></clipPath></svg>`;

const scene = (() => {
  const win = (x, y) => `<path d="M${x} ${y + 34}v-20q0-12 11-16q11 4 11 16v20z" fill="#99D5CF"/><path d="M${x + 11} ${y}v34M${x} ${y + 17}h22" stroke="#fff" stroke-width="2"/>`;
  const rows = [196, 256].flatMap((y) => [62, 104, 274, 316].map((x) => win(x, y))).join('');
  return `<svg class="scene" viewBox="0 0 400 500" preserveAspectRatio="xMidYMax slice" aria-hidden="true">
<rect width="400" height="500" fill="#CFEDE8"/><circle cx="298" cy="112" r="38" fill="#F6DDAE"/>
<path d="M0 300q60-62 118-30t104-34 98 26 80-22v260H0z" fill="#A9DAD3"/>
<path d="M34 170h332v236H34z" fill="#fff"/><path d="M26 160h348v16H26z" fill="#0F766E"/>
<path d="M142 118h116v288H142z" fill="#F0FDFA"/><path d="M134 106h132v16H134z" fill="#0F766E"/>
<path d="M190 132h20v16h16v20h-16v16h-20v-16h-16v-20h16z" fill="#0F766E"/>
<rect x="150" y="200" width="100" height="24" rx="4" fill="#0F766E"/><text x="200" y="217" text-anchor="middle" font-size="13" font-weight="700" fill="#fff" font-family="Mukta,sans-serif">NOBLE CARE</text>
<path d="M162 406v-96q0-40 38-54q38 14 38 54v96z" fill="#0B5650"/><path d="M172 406v-92q0-32 28-44q28 12 28 44v92z" fill="#7CC7BF"/><path d="M200 270v136" stroke="#0B5650" stroke-width="4"/>
${rows}<path d="M34 316h108v8H34zM258 316h108v8H258z" fill="#D9F2EE"/>
<path d="M0 406h400v94H0z" fill="#E7D9BC"/><path d="M0 440h400v60H0z" fill="#5E7F7C"/><path d="M14 470h52m34 0h52m34 0h52m34 0h52m34 0h52" stroke="#fff" stroke-width="4" opacity=".7"/>
<path d="M22 406v-58" stroke="#7A5C3A" stroke-width="7"/><circle cx="20" cy="326" r="30" fill="#2F8F7F"/><circle cx="40" cy="342" r="20" fill="#3BA291"/></svg>`;
})();

// ---- UI strings ------------------------------------------------------------
const U = {
  tagline: ['सीकर', 'Sikar'], depts: ['विभाग', 'Departments'], docs: ['डॉक्टर', 'Doctors'], schemes: ['योजनाएँ', 'Schemes'],
  pack: ['हेल्थ पैकेज', 'Health packages'], blog: ['ब्लॉग', 'Blog'], faq: ['सवाल-जवाब', 'FAQ'], contact: ['संपर्क', 'Contact'], privacy: ['प्राइवेसी पॉलिसी', 'Privacy policy'],
  book: ['अपॉइंटमेंट लें', 'Book appointment'], bookShort: ['अपॉइंटमेंट', 'Appointment'], call: ['कॉल करें', 'Call'], wa: ['WhatsApp', 'WhatsApp'], home: ['होम', 'Home'],
  emergency: ['इमरजेंसी 24×7', 'Emergency 24×7'], skip: ['सीधे मुख्य जानकारी पर जाएँ', 'Skip to main content'], menu: ['मेन्यू', 'Menu'], theme: ['हल्का या गहरा रंग बदलें', 'Switch light or dark colours'],
  health: ['सेहत की जानकारी', 'Health advice'], admit: ['भर्ती की जानकारी', 'Admission'], voice: ['शिकायत और सुझाव', 'Complaints and feedback'], cond: ['बीमारियाँ', 'Conditions'], guide: ['इमरजेंसी में पहले क्या करें', 'First aid in an emergency'], tools: ['सेहत के टूल', 'Health tools'], search: ['खोजें', 'Search'], notices: ['सूचना और हेल्थ कैंप', 'Notices and health camps'], jobs: ['नौकरी', 'Careers'], apply: ['नौकरी के लिए आवेदन', 'Job application'], about: ['अस्पताल का परिचय', 'About the hospital'], mine: ['मेरा अपॉइंटमेंट', 'My appointment'], big: ['बड़े अक्षर', 'Larger text'],
  askOpd: ['OPD का समय फ़ोन पर पूछें', 'Call for OPD hours'],
};

// ---- templates for the panel ------------------------------------------------
// Each page is also written to api/tpl/ with marks where a doctor, a department or a contact
// detail goes. When the owner changes one in the panel, api/web.php fills those marks. The
// marks sit between two private-use characters, which no real text contains.
const O = '\uE000', E = '\uE001';
const tk = (s) => O + s + E;
const inDept = (d, slug) => d.dept === slug || d.also === slug; // a doctor can sit in two departments
const bare = (s) => s.slice(1, -1);
const pair = (v) => [tk(v + '.0'), tk(v + '.1')];
const isTk = (v) => typeof v === 'string' && v.startsWith(O);
const markDoc = (v) => ({ slug: tk(v + '.slug'), dept: tk(v + '.dept'), also: tk(v + '.also'), name: pair(v + '.name'), speciality: pair(v + '.speciality') });
const markTexts = (v) => ({ name: pair(v + '.name'), line: pair(v + '.line'), intro: pair(v + '.intro'), urgent: pair(v + '.urgent'), bring: pair(v + '.bring'), signs: { each: v + '.signs' }, article: pair(v + '.article'), kw: tk(v + '.kw') });
const markPost = (v) => ({ slug: tk(v + '.slug'), icon: tk('icon|' + v + '.icon'), dept: tk(v + '.dept'), tag: pair(v + '.tag'), title: pair(v + '.title'), desc: pair(v + '.desc'), body: { rich: v + '.body' } });
const markScheme = (v) => ({ slug: tk(v + '.slug'), name: pair(v + '.name'), full: pair(v + '.full'), who: pair(v + '.who'), docs: { each: v + '.docs' } });
const markDept = (v) => ({ slug: tk(v + '.slug'), icon: tk('icon|' + v + '.icon'), emergency: tk(v + '.emergency'), ...markTexts(v) });
// Two answers depend on what is filled in data.mjs
const special = {
  '{opd}': H.opd ? [`OPD का समय ${H.opd[0]} है। डॉक्टर के हिसाब से समय बदल सकता है, इसलिए आने से पहले {tel} पर पूछ लें।`, `OPD hours are ${H.opd[1]}. Hours can differ by doctor, so check on {tel} before you come.`]
    : ['हर डॉक्टर का समय अलग हो सकता है। आज कौन-से डॉक्टर कब मिलेंगे, यह {tel} पर पूछ लें। इमरजेंसी 24 घंटे चालू है।', 'Hours can differ for each doctor. Call {tel} to ask who is available and when. The emergency department is open 24 hours.'],
  '{schemes}': schemes.length ? [`अभी मान्य: ${schemes.map((s) => s.name[0]).join(', ')}। अपने इलाज के लिए मान्यता {tel} पर पक्की कर लें।`, `Currently accepted: ${schemes.map((s) => s.name[1]).join(', ')}. Confirm cover for your treatment on {tel}.`]
    : ['मान्य योजनाएँ समय-समय पर बदलती हैं। अपनी योजना का नाम {tel} या WhatsApp {wa} पर बताएँ, अस्पताल मान्यता की पुष्टि करेगा।', 'Accepted schemes change from time to time. Tell us the name of your scheme on {tel} or WhatsApp {wa} and the hospital will confirm.'],
};
const faqs = C.faqs.map((g) => ({ ...g, items: g.items.map(([q, a]) => [q, special[a] || a]) }));
const code = (s) => crypto.createHash('md5').update(s).digest('hex').slice(0, 8);
// An article as the panel shows it: "# " starts a heading, "- " a list line, everything else is a paragraph
const asText = (body, l) => body.map(([k, v, alt, cap]) => (k === 'h' ? '# ' + v[l] : k === 'p' ? v[l] : k === 'img' ? `![${alt[l]}](${v[l]} "${cap[l]}")` : v.map((i) => '- ' + i[l]).join('\n'))).join('\n\n');
// A picture inside an article. The same in web_picture() in api/web.php
const picSize = (f) => { const b = fs.readFileSync(path.join(root, 'images/blog', f)); if (f.endsWith('.png')) return [b.readUInt32BE(16), b.readUInt32BE(20)]; for (let i = 2; ; i += 2 + b.readUInt16BE(i + 2)) if ([0xc0, 0xc1, 0xc2].includes(b[i + 1])) return [b.readUInt16BE(i + 7), b.readUInt16BE(i + 5)]; };
const picture = (f, alt, cap) => { const [w, h] = picSize(f); return `<figure><img src="/images/blog/${f}" alt="${esc(alt)}" width="${w}" height="${h}" loading="lazy"><figcaption>${esc(cap)}</figcaption></figure>`; };
// Contact details are written out in many sentences, so they are found by their value
const contactMarks = [['+91-1572-271272', 'h.intl'], [H.phoneLink.slice(4), 'h.tel'], [H.phone, 'h.phone'], [H.whatsappNumber, 'h.wan'], [H.whatsapp, 'h.wa'], [H.email, 'h.email'], [H.place[0], 'h.place.0'], [H.place[1], 'h.place.1'], [encodeURIComponent(H.place[1]), 'u|h.place.1']];
const markContacts = (s, how = '') => contactMarks.reduce((x, [a, b]) => x.replaceAll(a, tk(how && !b.includes('|') ? how + '|' + b : b)), s);
const markFilter = (s, how) => s.replace(/\uE000(?!each |if |end|[a-zA-Z]+\|)/g, O + how + '|');

function site(l, tpl = false) {
  const t = (p) => (Array.isArray(p) ? p[l] : p);
  const T = (h, e) => (l ? e : h);
  const base = l ? 'en/' : '';
  const pages = [];
  const rel = (from, to) => { const r = path.posix.relative(path.posix.dirname(from), to); return r || path.posix.basename(to); };
  const canon = (p) => `${H.site}/${p.replace(/(^|\/)index\.html$/, '$1')}`;
  const tel = `<a href="${H.phoneLink}" class="nb">${H.phone}</a>`;
  const waL = `<a href="${WA}" class="nb">${H.whatsapp}</a>`;
  const names = (key) => {
    if (tpl) return tk(`names.${key}.${l}`);
    const n = key.startsWith('docs:') ? D.doctors.filter((d) => inDept(d, key.slice(5))).map((d) => t(d.name)) : departments.filter((d) => !!d.facility === (key === 'depts:facility')).map((d) => t(d.name));
    return n.length ? n.join(', ') : T('नाम फ़ोन पर पूछें', 'please ask by phone');
  };
  const lists = (s) => s.replace(/\{((?:docs|depts):[a-z-]+)\}/g, (_, k) => (tpl ? names(k) : esc(names(k))));
  const fill = (s) => (s.includes(O) ? s.replaceAll(O, O + 'fill|') : lists(esc(s).replaceAll('{tel}', tel).replaceAll('{wa}', waL).replaceAll('{place}', t(H.place)).replaceAll('{mail}', `<a href="mailto:${H.email}">${H.email}</a>`)));
  const plain = (s) => s.replaceAll('{place}', t(H.place)).replaceAll('{tel}', H.phone).replaceAll('{wa}', H.whatsapp).replaceAll('{mail}', H.email).replace(/\{((?:docs|depts):[a-z-]+)\}/g, (_, k) => names(k));
  const waText = (msg) => `${WA}?text=${encodeURIComponent(msg)}`;
  const departments = tpl ? C.departments.map((d) => ({ ...d, ...markTexts('dept.' + d.slug) })) : C.departments.map((d) => ({ ...d, kw: deptWords[d.slug] || '' }));
  const dept = (slug) => (isTk(slug) ? markDept(bare(slug).replace(/dept$/, 'x')) : departments.find((d) => d.slug === slug));
  const deptPages = tpl ? [...departments, markDept('px')] : departments;
  const doctorPages = tpl ? [markDoc('pd')] : D.doctors;
  // Loops and conditions: worked out here for the plain pages, left as marks in the templates
  const wrap = (cond, html) => tk('if ' + cond) + html + tk('end');
  const eachDoc = (fn, dep) => (tpl ? tk('each d docs' + (dep ? ':' + (isTk(dep) ? '@' + bare(dep) : dep) : '')) + fn(markDoc('d')) + tk('end') : D.doctors.filter((d) => !dep || inDept(d, dep)).map(fn).join(''));
  const eachDept = (kind, fn) => (tpl ? tk('each x depts:' + kind) + fn(markDept('x')) + tk('end') : departments.filter((d) => kind === 'all' || (kind === 'clinical' ? D.doctors.some((x) => inDept(x, d.slug)) : !!d.facility === (kind === 'facility'))).map(fn).join(''));
  const ifDocs = (dep, html) => (tpl ? wrap('docs:' + (isTk(dep) ? '@' + bare(dep) : dep), html) : D.doctors.some((d) => inDept(d, dep)) ? html : '');
  const eachPost = (fn) => (tpl ? tk('each b posts:' + l) + fn(markPost('b')) + tk('end') : posts.map(fn).join(''));
  const eachScheme = (fn) => (tpl ? tk('each z schemes') + fn(markScheme('z')) + tk('end') : C.schemes.map(fn).join(''));
  const eachFaq = (head, fn) => (tpl ? tk('each g faqs:' + l) + head(pair('g.title')) + tk('each i g.items') + fn(pair('i.q'), pair('i.a')) + tk('end') + tk('end') : faqs.map((g) => head(g.title) + g.items.map(([q, a]) => fn(q, a)).join('')).join(''));
  const ifShow = (part, html) => (tpl ? wrap('show.' + part, html) : html); // parts the owner can hide
  const ifTool = (x, html) => (tpl ? wrap('tool.' + x.slug, html) : x.doc ? '' : html); // health tools are switched on one by one
  const ifSet = (v, html) => (v && v.each ? wrap(v.each, html) : isTk(v) ? wrap(bare(v), html) : v && v.length !== 0 ? html : '');
  const same = (a, b, html) => (isTk(a) ? wrap(bare(a) + '=' + (isTk(b) ? '@' + bare(b) : b), html) : a === b ? html : '');
  const n = (p) => esc(t(p));

  // ---- shared pieces ----
  const head = (n, sub, lvl = 2) => `<div class="head"><h${lvl}>${esc(n)}</h${lvl}>${sub ? `<p>${esc(sub)}</p>` : ''}</div>`;
  const nav = (p) => [['departments.html', U.depts], ['doctors.html', U.docs], ['schemes.html', U.schemes, 'schemes'], ['health-packages.html', U.pack, 'packages'], ['health.html', ['सेहत', 'Health']], ['faq.html', U.faq, 'faq'], ['contact.html', U.contact]]
    .map(([f, n, part]) => { const cur = p === base + f || p.startsWith(base + f.replace('.html', '/')) || (f === 'health.html' && /^(conditions\/|blog|tools|emergency-guide)/.test(p.slice(base.length))); const a = `<a href="${rel(p, base + f)}"${cur ? ' aria-current="page"' : ''}>${t(n)}</a>`; return part ? ifShow(part, a) : a; }).join('');
  const logo = (p) => `<a class="logo" href="${rel(p, base + 'index.html')}"><svg viewBox="0 0 44 44" aria-hidden="true"><rect width="44" height="44" rx="12" fill="#0F766E"/><path d="M18 9h8v9h9v8h-9v9h-8v-9H9v-8h9z" fill="#fff"/></svg><span>Noble Care <b>Hospital</b></span></a>`;
  const arch = (img, alt, fallback, eager) => `<div class="arch">${img ? `<img src="${img}" alt="${esc(alt)}" width="800" height="1000" ${eager ? 'fetchpriority="high"' : 'loading="lazy"'}>` : fallback}</div>`;
  const docImg = (p, d) => has(`images/doctors/${d.slug}.jpg`) ? rel(p, `images/doctors/${d.slug}.jpg`) : null;
  const docArch = (p, d) => arch(docImg(p, d), t(d.name), `<span class="mono" aria-hidden="true">${icon(dept(d.dept).icon)}</span>`);

  const deptsOf = (d) => d.dept + ifSet(d.also, ' ' + d.also);
  const doctorCard = (p, d, lvl = 3) => `<article class="doc" data-dept="${deptsOf(d)}" data-doc="${d.slug}">
<a class="doc-photo" href="${rel(p, `${base}doctors/${d.slug}.html`)}" tabindex="-1" aria-hidden="true">${docArch(p, d)}</a>
<div><h${lvl}><a href="${rel(p, `${base}doctors/${d.slug}.html`)}">${n(d.name)}</a></h${lvl}><p class="spec">${n(d.speciality)}</p>
<p class="deg"${d.degree ? '' : ' hidden'}>${esc(d.degree || '')}</p><p class="when">${icon('clock')}<span>${d.opd ? t(d.opd) : t(U.askOpd)}</span></p>
<a class="btn line sm" href="${rel(p, `${base}doctors/${d.slug}.html`)}#appointment" aria-label="${n(d.name)}: ${t(U.book)}">${t(U.book)}</a></div></article>`;

  const deptRow = (p, d) => `<li><a class="dept${ifSet(d.emergency, ' em')}" href="${rel(p, `${base}departments/${d.slug}.html`)}">${icon(d.icon, 'big')}<span><b>${n(d.name)}</b><small>${n(d.line)}</small></span>${icon('arrow', 'go')}</a></li>`;

  const form = (p, { dep = '', doc = '' } = {}) => {
    const id = 'f';
    const opts = eachDept('clinical', (d) => `<option value="${d.slug}"${same(d.slug, dep, ' selected')}>${n(d.name)}</option>`);
    const docs = eachDoc((d) => `<option value="${d.slug}" data-dept="${deptsOf(d)}"${same(d.slug, doc, ' selected')}>${n(d.name)}</option>`);
    return `<form class="form" data-wa="${H.whatsappNumber}" action="${WA}" novalidate>
<div class="f"><label for="${id}n">${T('मरीज़ का नाम', "Patient's name")}</label><input id="${id}n" name="name" autocomplete="name" required maxlength="80" data-err="${T('मरीज़ का नाम लिखें', "Enter the patient's name")}"></div>
<div class="f"><label for="${id}m">${T('मोबाइल नंबर', 'Mobile number')}</label><input id="${id}m" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" required maxlength="16" data-err="${T('10 अंकों का मोबाइल नंबर लिखें', 'Enter a 10-digit mobile number')}"></div>
<div class="f"><label for="${id}d">${t(U.depts) === 'विभाग' ? 'विभाग' : 'Department'}</label><select id="${id}d" name="dept">
<option value="">${T('पता नहीं, सलाह चाहिए', 'Not sure, please advise')}</option>${opts}</select></div>
<div class="f"><label for="${id}r">${T('डॉक्टर', 'Doctor')} <i>${T('(ज़रूरी नहीं)', '(optional)')}</i></label><select id="${id}r" name="doctor"><option value="">${T('कोई भी', 'Any doctor')}</option>${docs}</select></div>
<div class="f"><label for="${id}t">${T('किस तारीख़ को', 'Preferred date')} <i>${T('(ज़रूरी नहीं)', '(optional)')}</i></label><input id="${id}t" name="date" type="date" data-err="${T('आज या आगे की तारीख़ चुनें', 'Choose today or a later date')}"></div>
<div class="f slot" hidden><label for="${id}s">${T('समय', 'Time')}</label><select id="${id}s" name="slot"></select><p class="hint" role="status"></p></div>
<div class="f vid" hidden><label for="${id}v">${T('कैसे मिलना है', 'How to consult')}</label><select id="${id}v" name="mode"><option value="">${T('अस्पताल आकर', 'At the hospital')}</option><option value="video">${T('वीडियो पर (लिंक WhatsApp पर आएगा)', 'By video (link sent on WhatsApp)')}</option></select></div>
<div class="f"><label for="${id}x">${T('तकलीफ़ या सवाल', 'Problem or question')} <i>${T('(ज़रूरी नहीं)', '(optional)')}</i></label><textarea id="${id}x" name="note" rows="2" maxlength="400"></textarea></div>
<p class="trap" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></p>
<div class="agree" hidden><label><input type="checkbox" name="consent" value="1" data-err="${T('आगे बढ़ने के लिए सहमति दें', 'Please agree to continue')}"> <span>${T(`अपॉइंटमेंट के लिए यह जानकारी अस्पताल रखे और डॉक्टर को भेजे, मैं सहमत हूँ। <a href="${rel(p, base + 'privacy.html')}">प्राइवेसी पॉलिसी</a>`, `I agree that the hospital may keep these details and send them to the doctor for my appointment. <a href="${rel(p, base + 'privacy.html')}">Privacy policy</a>`)}</span></label></div>
<button class="btn main" type="submit">${icon('whatsapp')}<span>${T('WhatsApp पर भेजें', 'Send on WhatsApp')}</span></button>
<p class="hint how">${T('आपका WhatsApp खुलेगा, वहाँ "भेजें" दबाएँ। अस्पताल का जवाब आने पर ही अपॉइंटमेंट पक्का मानें।', 'WhatsApp will open. Press Send there. Your appointment is confirmed only when the hospital replies.')}</p>
<p class="status" role="status" data-ok="${T('WhatsApp खुल रहा है। न खुले तो', 'Opening WhatsApp. If it does not open,')}" data-link="${T('यहाँ दबाएँ', 'tap here')}"></p>
<noscript><p class="hint">${T(`फ़ॉर्म के लिए JavaScript चाहिए। कृपया ${H.phone} पर कॉल करें।`, `The form needs JavaScript. Please call ${H.phone}.`)}</p></noscript></form>`;
  };
  const booking = (p, o = {}) => `<section class="band" id="appointment"><div class="wrap split"><div class="split-text"><h2>${o.title || T('अपॉइंटमेंट लें', 'Book an appointment')}</h2>
<p>${T('फ़ॉर्म भरें या सीधे बात करें। बुज़ुर्गों के लिए घर का कोई भी सदस्य फ़ॉर्म भर सकता है।', 'Fill in the form or talk to us directly. Anyone in the family can fill it in for an elder.')}</p>
<div class="ways"><a href="${H.phoneLink}">${icon('phone')}<span><small>${t(U.call)}</small><b>${H.phone}</b></span></a><a href="${WA}">${icon('whatsapp')}<span><small>WhatsApp</small><b>${H.whatsapp}</b></span></a></div>
<p class="note em">${icon('alert')}<span>${T('इमरजेंसी में फ़ॉर्म न भरें, सीधे कॉल करें।', 'In an emergency do not use the form. Call us.')}</span></p></div>${form(p, o)}</div></section>`;
  const contactBlock = (p, lvl = 2) => `<section class="wrap sec" id="contact">${head(T('अस्पताल कैसे पहुँचें', 'How to reach us'), '', lvl)}
<div class="reach"><div class="map"><iframe title="${T('Google Maps पर Noble Care Hospital', 'Noble Care Hospital on Google Maps')}" src="${esc(mapEmbed)}" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe></div>
<dl><div><dt>${icon('pin')}${T('पता', 'Address')}</dt><dd>${H.name}<br>${t(H.address)}<br><a class="btn line sm" href="${esc(mapDir)}" target="_blank" rel="noopener">${icon('nav')}${T('रास्ता देखें', 'Get directions')}</a></dd></div>
<div><dt>${icon('phone')}${T('फ़ोन', 'Phone')}</dt><dd>${tel}</dd></div><div><dt>${icon('whatsapp')}WhatsApp</dt><dd>${waL}</dd></div>
<div><dt>${icon('mail')}${T('ईमेल', 'Email')}</dt><dd><a href="mailto:${H.email}">${H.email}</a></dd></div>
<div><dt>${icon('clock')}${T('समय', 'Hours')}</dt><dd>${T('इमरजेंसी: 24×7', 'Emergency: 24×7')}<br>${T('फ़ार्मेसी', 'Pharmacy')}: ${n(dept('pharmacy').line)}<br><span data-live="opd">OPD: ${H.opd ? t(H.opd) : T('फ़ोन पर पूछें', 'please call')}</span></dd></div></dl></div></section>`;
  const tick = (i) => `<li>${icon('check')}<span>${fill(t(i))}</span></li>`;
  const list = (items) => `<ul class="ticks">${items.each ? tk('each s ' + items.each) + tick(pair('s')) + tk('end') : items.map(tick).join('')}</ul>`;
  const rich = (body) => body.rich ? tk(`rich|${body.rich}.${l}`) : body.map(([k, v, alt, cap]) => k === 'img' ? picture(t(v), t(alt), t(cap)) : k === 'h' ? `<h2>${fill(t(v))}</h2>` : k === 'p' ? `<p>${fill(t(v))}</p>` : `<ul>${v.map((i) => `<li>${fill(t(i))}</li>`).join('')}</ul>`).join('\n');
  const searchBox = (p, q = false) => `<form class="find" action="${rel(p, base + 'search.html')}" role="search"><label class="sr" for="q">${T('तकलीफ़, डॉक्टर या विभाग खोजें', 'Search a problem, doctor or department')}</label><input id="q" name="q" type="search" autocomplete="off" placeholder="${T('जैसे घुटने का दर्द, ghutna, पथरी', 'For example knee pain, stone, BP')}"><button class="btn main">${icon('search')}<span>${t(U.search)}</span></button></form>`;
  const linkRow = (p, f, ic, a, b) => `<li><a class="dept" href="${rel(p, base + f)}">${icon(ic, 'big')}<span><b>${t(a)}</b><small>${t(b)}</small></span>${icon('arrow', 'go')}</a></li>`;
  const crumbs = (p, trail) => `<nav class="crumbs" aria-label="${T('आप यहाँ हैं', 'Breadcrumb')}"><a href="${rel(p, base + 'index.html')}">${t(U.home)}</a>${trail.map(([n, f]) => `<span aria-hidden="true">/</span>${f ? `<a href="${rel(p, base + f)}">${esc(n)}</a>` : `<span>${esc(n)}</span>`}`).join('')}</nav>`;
  const crumbLd = (trail, p) => ({ '@type': 'BreadcrumbList', itemListElement: [[t(U.home), 'index.html'], ...trail].map(([n, f], i) => ({ '@type': 'ListItem', position: i + 1, name: n, item: canon(f ? base + f : p) })) });
  const pageTop = (p, trail, title, sub, extra = '') => `<div class="top"><div class="wrap">${crumbs(p, trail)}<h1>${esc(title)}</h1>${sub ? `<p class="lead">${esc(sub)}</p>` : ''}${extra}</div></div>`;
  const cta3 = (p, here) => `<div class="cta"><a class="btn main" href="${here ? '' : rel(p, base + 'index.html')}#appointment">${icon('calendar')}${t(U.book)}</a><a class="btn line" href="${H.phoneLink}">${icon('phone')}${t(U.call)}</a><a class="btn line" href="${WA}">${icon('whatsapp')}WhatsApp</a></div>`;

  const add = (file, o) => {
    const p = base + file, alt = l ? file : 'en/' + file, hasForm = o.body.includes('id="appointment"');
    const bookHref = (hasForm ? '' : rel(p, base + 'index.html')) + '#appointment';
    const ldText = o.ld ? JSON.stringify({ '@context': 'https://schema.org', '@graph': o.ld }).replace(/</g, '\\u003c').replace('"@@questions"', () => o.questions) : '';
    const inEn = `<link rel="alternate" hreflang="en" href="${canon('en/' + file)}">\n`;
    const ld = o.ld ? `<script type="application/ld+json">${tpl ? markFilter(markContacts(ldText, 'j'), 'j') : ldText}</script>` : '';
    if (!o.noindex) pages.push(p);
    const html = `<!DOCTYPE html>
<html lang="${T('hi', 'en-IN')}">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${esc(o.title)}</title>
<meta name="description" content="${esc(o.desc)}">
${o.noindex ? '<meta name="robots" content="noindex">\n' : ''}<link rel="canonical" href="${canon(p)}">
<link rel="alternate" hreflang="hi" href="${canon(file)}">
${o.onlyIf ? wrap(o.onlyIf, inEn) : inEn}<link rel="alternate" hreflang="x-default" href="${canon(file)}">
<meta property="og:type" content="${o.article ? 'article' : 'website'}"><meta property="og:site_name" content="${H.name}"><meta property="og:locale" content="${T('hi_IN', 'en_IN')}">
<meta property="og:title" content="${esc(o.title)}"><meta property="og:description" content="${esc(o.desc)}"><meta property="og:url" content="${canon(p)}"><meta property="og:image" content="${H.site}/images/og.png?v=${ver('images/og.png')}"><meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#0F766E">
<link rel="icon" href="${rel(p, 'images/favicon.svg')}" type="image/svg+xml"><link rel="apple-touch-icon" href="${rel(p, 'images/apple-touch-icon.png')}"><link rel="manifest" href="${rel(p, 'manifest.webmanifest')}">
<link rel="preload" href="${rel(p, T('fonts/mukta-devanagari-700-normal.woff2', 'fonts/mukta-latin-700-normal.woff2'))}" as="font" type="font/woff2" crossorigin>
<script>try{if(localStorage.getItem('nch-theme')==='dark')document.documentElement.dataset.theme='dark';if(localStorage.getItem('nch-big'))document.documentElement.dataset.big='1'}catch(e){}</script>
<link rel="stylesheet" href="${rel(p, 'css/style.css')}?v=${assetVer.css}">${o.tool ? `\n<link rel="stylesheet" href="${rel(p, 'css/tools.css')}?v=${assetVer.toolCss}">` : ''}
${ld}
</head>
<body>
<a class="skip" href="#main">${t(U.skip)}</a>${archDef}
<aside class="bar" aria-label="${T('इमरजेंसी और भाषा', 'Emergency and language')}"><div class="wrap"><a class="bar-em" href="${H.phoneLink}">${icon('phone')}<span>${t(U.emergency)}</span> <b>${H.phone}</b></a>
<span class="bar-opd">${icon('clock')}<span data-live="opd">${H.opd ? `OPD: ${t(H.opd)}` : t(U.askOpd)}</span></span>
<span class="bar-end"><a class="tool w" href="${rel(p, base + 'search.html')}" aria-label="${t(U.search)}">${icon('search')}</a><button type="button" class="tool bigger" aria-label="${t(U.big)}" aria-pressed="false">${icon('big')}</button><button type="button" class="tool theme w" aria-label="${t(U.theme)}">${icon('moon', 'm')}${icon('sun', 's')}</button><a class="lang" href="${rel(p, alt)}" hreflang="${T('en', 'hi')}" lang="${T('en', 'hi')}">${T('English', 'हिंदी')}</a></span></div></aside>
<header class="site"><div class="wrap">${logo(p)}<button type="button" class="burger" aria-label="${t(U.menu)}" aria-expanded="false" aria-controls="nav">${icon('menu', 'o')}${icon('close', 'c')}<span>${t(U.menu)}</span></button>
<nav id="nav" aria-label="${T('मुख्य मेन्यू', 'Main menu')}">${nav(p)}<a class="m" href="${rel(p, base + 'search.html')}">${t(U.search)}</a><a class="m" href="${rel(p, base + 'my-appointment.html')}">${t(U.mine)}</a>${ifShow('admission', `<a class="m" href="${rel(p, base + 'admission.html')}">${t(U.admit)}</a>`)}${ifShow('jobs', `<a class="m" href="${rel(p, base + 'careers.html')}">${t(U.jobs)}</a>`)}${ifShow('feedback', `<a class="m" href="${rel(p, base + 'feedback.html')}">${t(U.voice)}</a>`)}<button type="button" class="m theme">${icon('moon', 'm-i')}${t(U.theme)}</button></nav><a class="btn main sm book" href="${bookHref}">${t(U.book)}</a></div></header>
<main id="main">
${o.body}
</main>
<footer><div class="wrap foot"><div>${logo(p)}<p>${t(H.address)}</p><p>${tel}<br>WhatsApp ${waL}<br><a href="mailto:${H.email}">${H.email}</a></p></div>
<div><h2>${t(U.depts)}</h2>${eachDept('all', (d) => `<a href="${rel(p, `${base}departments/${d.slug}.html`)}">${n(d.name)}</a>`)}</div>
<div><h2>${t(U.docs)}</h2>${eachDoc((d) => `<a href="${rel(p, `${base}doctors/${d.slug}.html`)}">${n(d.name)}</a>`)}</div>
<div><h2>${T('और जानकारी', 'More')}</h2>${[['about.html', U.about, 'about'], ['admission.html', U.admit, 'admission'], ['schemes.html', U.schemes, 'schemes'], ['health-packages.html', U.pack, 'packages'], ['health.html', U.health], ['emergency-guide.html', U.guide], ['notices.html', U.notices, 'notices'], ['careers.html', U.jobs, 'jobs'], ['my-appointment.html', U.mine], ['faq.html', U.faq, 'faq'], ['feedback.html', U.voice, 'feedback'], ['contact.html', U.contact], ['privacy.html', U.privacy]].map(([f, n, part]) => { const a = `<a href="${rel(p, base + f)}">${t(n)}</a>`; return part ? ifShow(part, a) : a; }).join('')}</div></div>
<div class="wrap legal"><p>© ${new Date().getFullYear()} ${H.name}, ${T('सीकर', 'Sikar')}</p><p>${T('यह जानकारी सामान्य समझ के लिए है, डॉक्टर की सलाह की जगह नहीं।', "Information here is general and does not replace a doctor's advice.")}</p></div></footer>
<nav class="dock" aria-label="${T('तुरंत संपर्क', 'Quick contact')}"><a href="${H.phoneLink}">${icon('phone')}${T('कॉल', 'Call')}</a><a href="${WA}">${icon('whatsapp')}WhatsApp</a><a class="on" href="${bookHref}">${icon('calendar')}${t(U.bookShort)}</a></nav>
<nav class="fabs" aria-label="${T('WhatsApp और ऊपर जाएँ', 'WhatsApp and back to top')}"><a href="${WA}" aria-label="${T('WhatsApp पर लिखें', 'Message on WhatsApp')}">${icon('whatsapp')}</a><button type="button" class="totop" aria-label="${T('ऊपर जाएँ', 'Back to top')}" hidden>${icon('up')}</button></nav>
<script src="${rel(p, 'js/main.js')}?v=${assetVer.js}" defer></script>${o.tool ? `\n<script src="${rel(p, 'js/tools.js')}?v=${assetVer.toolJs}" defer></script>` : ''}
${o.tool || uncounted.includes(file) ? '' : counter}</body>
</html>
`;
    const f = tpl ? path.join(out, 'api/tpl', p.replace(/\uE000[^\uE001]*\uE001/g, '_')) : path.join(out, p);
    fs.mkdirSync(path.dirname(f), { recursive: true }); fs.writeFileSync(f, tpl ? markContacts(html) : html);
  };

  const hospitalLd = { '@type': 'Hospital', '@id': `${H.site}/#hospital`, name: H.name, url: canon(base + 'index.html'), telephone: '+91-1572-271272', email: H.email, image: `${H.site}/images/og.png?v=${ver('images/og.png')}`, hasMap: mapDir,
    address: { '@type': 'PostalAddress', streetAddress: 'Bus Depot Tiraha', addressLocality: 'Sikar', addressRegion: 'Rajasthan', addressCountry: 'IN' },
    contactPoint: { '@type': 'ContactPoint', contactType: 'emergency', telephone: '+91-1572-271272', hoursAvailable: { '@type': 'OpeningHoursSpecification', dayOfWeek: ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], opens: '00:00', closes: '23:59' } },
    ...(H.established ? { foundingDate: String(H.established) } : {}) };

  // ---- home ----
  {
    const p = base + 'index.html';
    const facts = [H.established && [T(`${H.established} से`, `Since ${H.established}`), T('सीकर की सेवा में', 'Serving Sikar')], H.beds && [H.beds, T('बेड', 'Beds')], H.surgeries && [H.surgeries, T('सर्जरी', 'Surgeries')], H.googleRating && [`${H.googleRating} / 5`, T(`Google रेटिंग${H.googleReviews ? `, ${H.googleReviews} रिव्यू` : ''}`, `Google rating${H.googleReviews ? `, ${H.googleReviews} reviews` : ''}`)]].filter(Boolean);
    const heroImg = has('images/hero.jpg') ? rel(p, 'images/hero.jpg') + '?v=' + ver('images/hero.jpg') : null;
    const schemeSection = schemes.length ? `<div class="cards">${schemes.map((s) => `<article class="card"><h3><a href="${rel(p, `${base}schemes/${s.slug}.html`)}">${t(s.name)}</a></h3><p>${t(s.full)}</p>${list(s.docs.slice(0, 3))}</article>`).join('')}</div>`
      : `<div class="ask"><div><h3>${T('आने से पहले ये काग़ज़ साथ रखें', 'Keep these papers ready')}</h3>${list(C.commonDocs)}</div><div class="ask-box">${icon('shield', 'big')}<p>${T('अपनी योजना या बीमा का नाम भेजें। अस्पताल बताएगा कि वह अभी मान्य है या नहीं।', 'Send us the name of your scheme or insurance. The hospital will tell you whether it is accepted now.')}</p><a class="btn main" href="${waText(T('नमस्ते, मुझे जानना है कि यह योजना Noble Care Hospital में मान्य है या नहीं: ', 'Hello, please tell me if this scheme is accepted at Noble Care Hospital: '))}">${icon('whatsapp')}${T('योजना की मान्यता पूछें', 'Ask about your scheme')}</a><a class="btn line" href="${H.phoneLink}">${icon('phone')}${H.phone}</a></div></div>`;
    const pics = D.gallery.filter((g) => has('images/gallery/' + g.file));
    add('index.html', {
      title: T('Noble Care Hospital, सीकर | 24×7 इमरजेंसी, हड्डी, स्त्री, हृदय रोग और सर्जरी', 'Noble Care Hospital, Sikar | 24×7 Emergency, Orthopaedics, Gynaecology, Cardiology'),
      desc: T(`बस डिपो तिराहा, सीकर। हड्डी रोग, स्त्री एवं प्रसूति रोग, जनरल मेडिसिन, जनरल सर्जरी, हृदय रोग, रक्त रोग और फ़िज़ियोथेरेपी। 24×7 इमरजेंसी। फ़ोन ${H.phone}`, `Bus Depot Tiraha, Sikar. Orthopaedics, gynaecology, general medicine, general surgery, cardiology, haematology and physiotherapy. 24×7 emergency. Phone ${H.phone}`),
      ld: [hospitalLd, { '@type': 'WebSite', name: H.name, url: H.site + '/', inLanguage: ['hi', 'en'] }],
      body: `<section class="hero" id="top"><div class="wrap"><div class="hero-text"><p class="place">${icon('pin')}${t(H.address)}</p>
<h1>${T('सीकर में आपके परिवार का भरोसेमंद अस्पताल', "Your family's trusted hospital in Sikar")}</h1>
<p class="lead">${T('हड्डी रोग, स्त्री एवं प्रसूति रोग, जनरल मेडिसिन, जनरल सर्जरी, हृदय रोग, रक्त रोग और फ़िज़ियोथेरेपी, सब एक ही जगह।', 'Orthopaedics, obstetrics and gynaecology, general medicine, general surgery, cardiology, haematology and physiotherapy, all in one place.')}</p>
<div class="cta"><a class="btn main" href="#appointment">${icon('calendar')}${t(U.book)}</a><a class="btn line" href="${H.phoneLink}">${icon('phone')}${t(U.call)}</a><a class="btn line" href="${WA}">${icon('whatsapp')}WhatsApp</a></div>
<ul class="away" data-live="leaves" hidden>${eachDoc((d) => `<li data-away="${d.slug}" hidden><a href="doctors/${d.slug}.html">${n(d.name)}</a> (${n(dept(d.dept).name)}${ifSet(d.also, d.also && ', ' + n((tpl ? markDept(bare(d.slug).slice(0, -4) + 'y') : dept(d.also)).name))})</li>`)}</ul></div>
<figure class="hero-pic" data-live="hero">${arch(heroImg, t(D.heroAlt), scene, true)}${heroImg ? '' : `<figcaption>${T('प्रतीकात्मक चित्र', 'Illustration')}</figcaption>`}</figure></div></section>
<div class="wrap"><ul class="trust"><li>${icon('siren', 'big')}<span><b>${T('24×7 इमरजेंसी', '24×7 emergency')}</b><small>${T('इमरजेंसी की दवा भी दिन-रात', 'Emergency medicines too, day and night')}</small></span></li><li>${icon('bed', 'big')}<span><b>${T('ICU और ऑपरेशन थिएटर', 'ICU and operation theatre')}</b><small>${T('लैब और डिजिटल X-Ray भी यहीं', 'Lab and digital X-ray on site')}</small></span></li>${ifShow('schemes', `<li>${icon('shield', 'big')}<span><b>${T('कैशलेस योजनाएँ', 'Cashless schemes')}</b><small><a href="#schemes" data-live="scheme-names">${schemes.length ? schemes.map((s) => t(s.name)).join(', ') : T('अपनी योजना की मान्यता पूछें', 'Ask if yours is accepted')}</a></small></span></li>`)}</ul>
<ul class="facts" data-live="facts"${facts.length ? '' : ' hidden'}>${facts.map(([a, b]) => `<li><b>${a}</b><span>${b}</span></li>`).join('')}</ul>
${ifShow('notices', `<a class="news" data-live="news" href="notices.html" hidden>${icon('bell')}<span></span>${icon('arrow')}</a>`)}</div>
${ifShow('today', `<section class="wrap sec" id="today" data-live="today" hidden><div class="head"><h2>${T('आज के OPD डॉक्टर', 'Doctors in OPD today')}</h2><p data-day></p></div><ul class="onduty">${eachDoc((d) => `<li data-now="${d.slug}" hidden><span><b><a href="doctors/${d.slug}.html">${n(d.name)}</a></b><small>${n(d.speciality)}</small></span><span class="st"></span><a class="btn line sm" href="doctors/${d.slug}.html#appointment" aria-label="${n(d.name)}: ${t(U.book)}">${t(U.book)}</a></li>`)}</ul><p class="lead" data-none hidden>${T('आज किसी डॉक्टर की OPD नहीं है। इमरजेंसी 24×7 चालू है।', 'No doctor has OPD today. The emergency department is open 24×7.')}</p><p class="hint"><span data-rest hidden>${T('बाकी डॉक्टरों का समय फ़ोन पर पूछें।', 'Please call for the hours of the other doctors.')} </span>${T(`यह डॉक्टरों के तय समय से दिखता है। आने से पहले ${tel} पर पूछ लें।`, `This follows the doctors' usual hours. Please call ${tel} before you come.`)}</p></section>
`)}<section class="wrap sec" id="departments">${head(T('आपको किस तकलीफ़ के लिए दिखाना है?', 'What do you need help with?'), T('विभाग चुनें और जानें कि कब दिखाना चाहिए और साथ क्या लाना है।', 'Choose a department to see when to visit and what to bring.'))}${searchBox(p)}<ul class="depts">${eachDept('all', (d) => deptRow(p, d))}</ul>
<p class="more"><a href="emergency-guide.html">${icon('alert')}${t(U.guide)}</a><a href="health.html#conditions">${icon('steth')}${T('बीमारियों की जानकारी', 'About common conditions')}</a>${ifShow('tools', `<a href="tools.html">${icon('calc')}${T('सेहत के टूल', 'Health tools')}</a>`)}</p></section>
<section class="band" id="doctors"><div class="wrap">${head(T('हमारे डॉक्टर', 'Our doctors'))}<div class="docs">${eachDoc((d) => doctorCard(p, d))}</div></div></section>
${ifShow('schemes', `<section class="wrap sec" id="schemes">${head(T('सरकारी योजनाएँ और बीमा', 'Government schemes and insurance'), schemes.length ? T('अपनी योजना चुनें और ज़रूरी दस्तावेज़ देखें।', 'Choose your scheme to see the documents you need.') : '')}<div data-live="schemes">${schemeSection}</div></section>
`)}${ifShow('pictures', `<section class="band" id="gallery"><div class="wrap">${ifShow('gallery', `<div data-live="gallery"${pics.length ? '' : ' hidden'}>${head(T('अस्पताल की तस्वीरें', 'Inside the hospital'))}<div class="pics">${pics.map((g) => `<a href="${rel(p, 'images/gallery/' + g.file)}"><img src="${rel(p, 'images/gallery/' + g.file)}" alt="" width="800" height="600" loading="lazy"><span>${t(g.caption)}</span></a>`).join('')}</div></div>
`)}${ifShow('reviews', `<div class="reviews" id="testimonials">${head(T('मरीज़ क्या कहते हैं', 'What patients say'))}<div data-live="reviews">${D.reviews.length ? `<div class="cards">${D.reviews.map((r) => `<blockquote class="card"><p class="stars" role="img" aria-label="${r.rating}/5">${icon('star').repeat(r.rating)}</p><p>${esc(r.text)}</p><footer>${esc(r.name)}${r.date ? `, ${esc(r.date)}` : ''}</footer></blockquote>`).join('')}</div>` : `<p class="lead">${T('मरीज़ों के रिव्यू सीधे Google पर पढ़ें, या अपने इलाज का अनुभव वहाँ लिखें।', 'Read patient reviews directly on Google, or share your own experience there.')}</p>`}</div><a class="btn line" data-live="review-url" href="${esc(H.googleUrl)}" target="_blank" rel="noopener">${icon('star')}${T('Google पर रिव्यू पढ़ें', 'Read reviews on Google')}</a></div>`)}</div></section>
`)}${booking(p).replace('class="band"', 'class="sec"')}
${contactBlock(p)}`,
    });
  }

  // ---- departments ----
  add('departments.html', { title: T('विभाग और सुविधाएँ | Noble Care Hospital, सीकर', 'Departments and Facilities | Noble Care Hospital, Sikar'), desc: T('हड्डी रोग, स्त्री रोग, जनरल मेडिसिन, सर्जरी, हृदय रोग, रक्त रोग, फ़िज़ियोथेरेपी, 24×7 इमरजेंसी, ICU, लैब, X-Ray और फ़ार्मेसी की जानकारी।', 'Orthopaedics, gynaecology, general medicine, surgery, cardiology, haematology, physiotherapy, 24×7 emergency, ICU, lab, X-ray and pharmacy.'),
    ld: [crumbLd([[t(U.depts), 'departments.html']])],
    body: `${pageTop(base + 'departments.html', [[t(U.depts)]], T('विभाग और सुविधाएँ', 'Departments and facilities'), T('अपनी तकलीफ़ के हिसाब से विभाग चुनें। समझ न आए तो कॉल करके पूछ लें।', 'Choose the department that matches your problem. If you are not sure, call and ask.'))}<section class="wrap sec"><ul class="depts">${eachDept('all', (d) => deptRow(base + 'departments.html', d))}</ul></section>` });
  for (const d of deptPages) {
    const file = `departments/${d.slug}.html`, p = base + file, urgent = d.emergency === true, trail = [[t(U.depts), 'departments.html'], [t(d.name)]];
    add(file, { title: T(`${t(d.name)}, सीकर | Noble Care Hospital`, `${t(d.name)} in Sikar | Noble Care Hospital`), desc: `${t(d.line)}. ${T('बस डिपो तिराहा, सीकर। फ़ोन', 'Bus Depot Tiraha, Sikar. Phone')} ${H.phone}`,
      ld: [crumbLd(trail, p), { '@type': 'MedicalWebPage', name: t(d.name), description: t(d.line), url: canon(p), publisher: { '@id': `${H.site}/#hospital` } }],
      body: `${pageTop(p, trail, t(d.name), t(d.intro), urgent ? `<div class="cta"><a class="btn red" href="${H.phoneLink}">${icon('phone')}${T('अभी कॉल करें', 'Call now')}: ${H.phone}</a><a class="btn line" href="${esc(mapDir)}" target="_blank" rel="noopener">${icon('nav')}${T('रास्ता देखें', 'Get directions')}</a></div>` : cta3(p, true))}
<section class="wrap sec two">${ifSet(d.signs, `<div><h2>${d.signsTitle ? t(d.signsTitle) : urgent ? T('इन हालात में तुरंत आएँ', 'Come at once for these') : T('कब दिखाना चाहिए', 'When to see a doctor')}</h2>${list(d.signs)}</div>`)}
<div><p class="note em">${icon('alert')}<span><b>${d.signsTitle ? T('ध्यान रखें', 'Important') : T('तुरंत मदद लें', 'Get help at once')}</b>${esc(t(d.urgent))}</span></p>${ifSet(d.bring[0], `<p class="note">${icon('file')}<span><b>${T('साथ क्या लाएँ', 'What to bring')}</b>${esc(t(d.bring))}</span></p>`)}</div></section>
${d.article ? wrap(bare(t(d.article)), `<section class="wrap prose more-text">${rich({ rich: bare(d.article[0]).slice(0, -2) })}</section>
`) : ''}${M.conditions.some((c) => c.dept === d.slug) ? `<section class="wrap sec tight">${head(T('इस विभाग की आम बीमारियाँ', 'Common conditions'))}<ul class="depts">${M.conditions.filter((c) => c.dept === d.slug).map((c) => linkRow(p, `conditions/${c.slug}.html`, d.icon, c.name, c.line)).join('')}</ul></section>` : ''}
${ifDocs(d.slug, `<section class="wrap sec tight">${head(T('इस विभाग के डॉक्टर', 'Doctors in this department'))}<div class="docs">${eachDoc((x) => doctorCard(p, x), d.slug)}</div></section>`)}
${urgent ? '' : booking(p, { dep: d.slug })}` });
  }

  // ---- doctors ----
  {
    const p = base + 'doctors.html';
    add('doctors.html', { title: T('डॉक्टर और OPD | Noble Care Hospital, सीकर', 'Doctors and OPD | Noble Care Hospital, Sikar'), desc: T('सीकर के Noble Care Hospital में हड्डी रोग, स्त्री रोग, जनरल मेडिसिन, सर्जरी, हृदय रोग, रक्त रोग और फ़िज़ियोथेरेपी के डॉक्टर। अपॉइंटमेंट लें।', 'Doctors for orthopaedics, gynaecology, general medicine, surgery, cardiology, haematology and physiotherapy at Noble Care Hospital, Sikar. Book an appointment.'),
      ld: [crumbLd([[t(U.docs), 'doctors.html']])],
      body: `${pageTop(p, [[t(U.docs)]], T('हमारे डॉक्टर', 'Our doctors'), T('आने से पहले फ़ोन पर पूछ लें कि डॉक्टर उस दिन उपलब्ध हैं या नहीं।', 'Please call before you come to check that the doctor is available that day.'))}
<section class="wrap sec"><div class="filters" role="group" aria-label="${T('विभाग से चुनें', 'Filter by department')}" hidden><button type="button" aria-pressed="true" data-f="">${T('सभी', 'All')}</button>${eachDept('clinical', (d) => `<button type="button" aria-pressed="false" data-f="${d.slug}">${n(d.name)}</button>`)}</div><div class="docs">${eachDoc((d) => doctorCard(p, d, 2))}</div></section>` });
  }
  for (const d of doctorPages) {
    const file = `doctors/${d.slug}.html`, p = base + file, dp = dept(d.dept), also = tpl ? markDept('pd.y') : dept(d.also), deptLink = (x) => `<a href="${rel(p, `${base}departments/${x.slug}.html`)}">${n(x.name)}</a>`, trail = [[t(U.docs), 'doctors.html'], [t(d.name)]];
    const rows = [[T('विभाग', 'Department'), deptLink(dp) + ifSet(d.also, also && ', ' + deptLink(also))], d.degree && [T('डिग्री', 'Qualification'), esc(d.degree)], d.experience && [T('अनुभव', 'Experience'), t(d.experience)], d.reg && [T('रजिस्ट्रेशन नंबर', 'Registration no.'), esc(d.reg)], [T('OPD के दिन और समय', 'OPD days and hours'), d.opd ? t(d.opd) : `${T('फ़ोन पर पूछें:', 'Please call:')} ${tel}`], [T('स्थान', 'Location'), t(H.address)]].filter(Boolean);
    const img = docImg(p, d);
    add(file, { title: T(`${t(d.name)}, ${t(d.speciality)}, सीकर | Noble Care Hospital`, `${t(d.name)}, ${t(d.speciality)}, Sikar | Noble Care Hospital`), desc: T(`${t(d.name)}, ${t(d.speciality)}, Noble Care Hospital, बस डिपो तिराहा, सीकर। अपॉइंटमेंट के लिए ${H.phone} पर कॉल करें।`, `${t(d.name)}, ${t(d.speciality)}, at Noble Care Hospital, Bus Depot Tiraha, Sikar. Call ${H.phone} for an appointment.`),
      ld: [crumbLd(trail, p), { '@type': 'Person', name: t(d.name), jobTitle: t(d.speciality), worksFor: { '@id': `${H.site}/#hospital`, '@type': 'Hospital', name: H.name }, url: canon(p), ...(img ? { image: `${H.site}/images/doctors/${d.slug}.jpg` } : {}) }],
      body: `<div class="top"><div class="wrap profile" data-profile="${d.slug}"><div class="profile-pic${img ? '' : ' none'}">${docArch(p, d)}</div><div>${crumbs(p, trail)}<h1>${n(d.name)}</h1><p class="lead">${n(d.speciality)}</p><dl class="rows">${rows.map(([a, b]) => `<div${a === T('OPD के दिन और समय', 'OPD days and hours') ? ' class="opd-row"' : ''}><dt>${a}</dt><dd>${b}</dd></div>`).join('')}</dl>${cta3(p, true)}</div></div></div>
<section class="wrap sec two">${ifSet(dp.signs, `<div><h2>${T('कब दिखाना चाहिए', 'When to see a doctor')}</h2>${list(dp.signs)}</div>`)}<div><p class="note em">${icon('alert')}<span><b>${T('तुरंत मदद लें', 'Get help at once')}</b>${esc(t(dp.urgent))}</span></p>${ifSet(dp.bring[0], `<p class="note">${icon('file')}<span><b>${T('साथ क्या लाएँ', 'What to bring')}</b>${esc(t(dp.bring))}</span></p>`)}</div></section>
${booking(p, { dep: d.dept, doc: d.slug, title: T(`${n(d.name)} से मिलने के लिए`, `Book with ${n(d.name)}`) })}` });
  }

  // ---- schemes ----
  {
    const p = base + 'schemes.html';
    add('schemes.html', { title: T('सरकारी योजनाएँ और कैशलेस बीमा | Noble Care Hospital, सीकर', 'Government Schemes and Cashless Insurance | Noble Care Hospital, Sikar'), desc: T('कैशलेस इलाज के लिए कौन-से दस्तावेज़ लाने हैं और अपनी योजना की मान्यता कैसे पूछें।', 'Which documents to bring for cashless treatment and how to check that your scheme is accepted.'),
      ld: [crumbLd([[t(U.schemes), 'schemes.html']])],
      body: `${pageTop(p, [[t(U.schemes)]], T('सरकारी योजनाएँ और बीमा', 'Government schemes and insurance'), T('आने से पहले योजना की मान्यता और काग़ज़ पक्के कर लें, ताकि काउंटर पर परेशानी न हो।', 'Confirm your scheme and papers before you come, so there is no trouble at the counter.'), `<div class="cta"><a class="btn main" href="${waText(T('नमस्ते, मुझे जानना है कि यह योजना Noble Care Hospital में मान्य है या नहीं: ', 'Hello, please tell me if this scheme is accepted at Noble Care Hospital: '))}">${icon('whatsapp')}${T('योजना की मान्यता पूछें', 'Ask about your scheme')}</a><a class="btn line" href="${H.phoneLink}">${icon('phone')}${H.phone}</a></div>`)}
<section class="wrap sec" data-live="schemes-page"${schemes.length ? '' : ' hidden'}>${head(T('अभी मान्य योजनाएँ', 'Schemes accepted now'))}<div class="cards">${schemes.map((s) => `<article class="card"><h3><a href="${rel(p, `${base}schemes/${s.slug}.html`)}">${t(s.name)}</a></h3><p>${t(s.full)}</p><p>${t(s.who)}</p></article>`).join('')}</div></section>
<section class="wrap sec two"><div><h2>${T('ये काग़ज़ साथ रखें', 'Papers to bring')}</h2>${list(C.commonDocs)}</div><div><h2>${T('कैशलेस इलाज कैसे होता है', 'How cashless treatment works')}</h2><ol class="steps"><li>${T('योजना का नाम बताकर मान्यता पूछें।', 'Tell us your scheme and ask if it is accepted.')}</li><li>${T('रिसेप्शन पर कार्ड और पहचान पत्र दिखाएँ।', 'Show your card and ID at reception.')}</li><li>${T('ज़रूरत होने पर योजना या बीमा कंपनी से मंज़ूरी ली जाती है।', 'Where needed, approval is taken from the scheme or insurer.')}</li><li>${T('छुट्टी के समय देख लें कि कौन-सा ख़र्च योजना में शामिल नहीं है।', 'At discharge, check which costs your scheme does not cover.')}</li></ol></div></section>` });
  }
  for (const s of tpl ? [markScheme('ps')] : schemes) {
    const file = `schemes/${s.slug}.html`, p = base + file, trail = [[t(U.schemes), 'schemes.html'], [t(s.name)]];
    add(file, { title: T(`${t(s.name)} से कैशलेस इलाज, सीकर | Noble Care Hospital`, `${t(s.name)} Cashless Treatment in Sikar | Noble Care Hospital`), desc: T(`${t(s.full)}: ज़रूरी दस्तावेज़ और प्रक्रिया। Noble Care Hospital, सीकर। फ़ोन ${H.phone}`, `${t(s.full)}: documents and process at Noble Care Hospital, Sikar. Phone ${H.phone}`),
      ld: [crumbLd(trail, p)],
      body: `${pageTop(p, trail, t(s.name), t(s.full), cta3(p, true))}<section class="wrap sec two"><div><h2>${T('ज़रूरी दस्तावेज़', 'Documents you need')}</h2>${list(s.docs)}</div><div><h2>${T('किसके लिए', 'Who it is for')}</h2><p>${n(s.who)}</p><p class="note">${icon('phone')}<span><b>${T('आने से पहले पक्का करें', 'Confirm before you come')}</b>${T(`नियम और दस्तावेज़ बदल सकते हैं। अपने इलाज की मान्यता ${tel} पर पूछ लें।`, `Rules and documents can change. Check cover for your treatment on ${tel}.`)}</span></p></div></section>${booking(p)}` });
  }

  // ---- packages ----
  {
    const p = base + 'health-packages.html';
    add('health-packages.html', { title: T('हेल्थ पैकेज और नियमित जाँच | Noble Care Hospital, सीकर', 'Health Packages and Check-ups | Noble Care Hospital, Sikar'), desc: T('किस उम्र में कौन-सी जाँच करानी चाहिए। मौजूदा हेल्थ पैकेज और क़ीमत फ़ोन पर पूछें।', 'Which tests to consider at each age. Call for current health packages and prices.'),
      ld: [crumbLd([[t(U.pack), 'health-packages.html']])],
      body: `${pageTop(p, [[t(U.pack)]], T('हेल्थ पैकेज और नियमित जाँच', 'Health packages and check-ups'), T('ब्लड प्रेशर और शुगर जैसी बीमारियाँ शुरू में पता नहीं चलतीं। समय पर जाँच से इलाज आसान होता है।', 'Conditions such as high blood pressure and diabetes often go unnoticed at first. Testing in time makes treatment easier.'), `<div class="cta"><a class="btn main" href="${H.phoneLink}">${icon('phone')}${T('पैकेज और क़ीमत पूछें', 'Ask about packages and prices')}</a><a class="btn line" href="${waText(T('नमस्ते, मुझे हेल्थ पैकेज और क़ीमत की जानकारी चाहिए।', 'Hello, I would like details and prices of health packages.'))}">${icon('whatsapp')}WhatsApp</a></div>`)}
<section class="wrap sec" data-live="packages"${D.packages.length ? '' : ' hidden'}>${head(T('हमारे पैकेज', 'Our packages'))}<div class="cards">${D.packages.map((k) => `<article class="card"><h3>${t(k.name)}</h3><p class="price">${esc(k.price)}</p>${list(k.tests)}</article>`).join('')}</div></section>
<section class="wrap sec">${head(T('किस उम्र में कौन-सी जाँच', 'Which tests at which age'), T('यह सामान्य सलाह है। आपको कौन-सी जाँच चाहिए, यह डॉक्टर तय करेंगे।', 'This is general advice. Your doctor will decide which tests you need.'))}<div class="cards four">${C.checkups.map((k) => `<article class="card"><h3>${t(k.who)}</h3>${list(k.items)}</article>`).join('')}</div></section>` });
  }

  // ---- blog ----
  const postCard = (p, b) => `<article class="card post">${icon(b.icon, 'big')}<p class="spec">${n(b.tag)}</p><h2><a href="${rel(p, `${base}blog/${b.slug}.html`)}">${n(b.title)}</a></h2><p>${n(b.desc)}</p></article>`;
  add('blog.html', { title: T('ब्लॉग: सेहत के लेख | Noble Care Hospital, सीकर', 'Health Blog | Noble Care Hospital, Sikar'), desc: T('दिल, डायबिटीज़, गर्भावस्था, बच्चे, लू, डेंगू और खानपान पर आसान हिंदी में लेख।', 'Simple articles on the heart, diabetes, pregnancy, children, heat stroke, dengue and food.'), ld: [crumbLd([[t(U.blog), 'blog.html']])],
    body: `${pageTop(base + 'blog.html', [[t(U.blog)]], T('सेहत के लेख', 'Health articles'), T('आसान भाषा में, पूरे परिवार के लिए।', 'In simple words, for the whole family.'))}<section class="wrap sec"><div class="cards">${eachPost((b) => postCard(base + 'blog.html', b))}</div></section>` });
  for (const b of tpl ? [markPost('pb')] : posts) {
    const file = `blog/${b.slug}.html`, p = base + file, trail = [[t(U.blog), 'blog.html'], [t(b.title)]], dp = b.dept && dept(b.dept);
    add(file, { article: true, onlyIf: tpl && 'pb.en', title: `${t(b.title)} | Noble Care Hospital`, desc: t(b.desc), ld: [crumbLd(trail, p), { '@type': 'Article', headline: t(b.title), description: t(b.desc), inLanguage: T('hi', 'en'), mainEntityOfPage: canon(p), image: `${H.site}/images/og.png?v=${ver('images/og.png')}`, author: { '@type': 'Organization', name: H.name }, publisher: { '@type': 'Organization', name: H.name } }],
      body: `${pageTop(p, trail, t(b.title), t(b.desc))}<article class="wrap prose">${rich(b.body)}
<p class="note">${icon('steth')}<span><b>${T('यह सामान्य जानकारी है', 'This is general information')}</b>${T('अपनी सेहत के लिए डॉक्टर से मिलकर सलाह लें।', 'Please see a doctor for advice about your own health.')}${ifSet(b.dept, dp ? ` <a href="${rel(p, `${base}departments/${dp.slug}.html`)}">${T(`${n(dp.name)} विभाग देखें`, `See the ${n(dp.name)} department`)}</a>` : '')}</span></p>${cta3(p, false)}</article>` });
  }

  // ---- health hub, conditions, emergency guide, calculators ----
  {
    const p = base + 'health.html', trail = [[t(U.health)]];
    add('health.html', { title: T('सेहत की जानकारी: बीमारियाँ, इमरजेंसी और कैलकुलेटर | Noble Care Hospital, सीकर', 'Health Advice: Conditions, First Aid and Calculators | Noble Care Hospital, Sikar'), desc: T('घुटने का दर्द, कमर दर्द, पथरी, बवासीर, BP और लकवे की आसान जानकारी, इमरजेंसी गाइड, प्रसव की तारीख़ और BMI।', 'Simple advice on knee pain, back pain, gallstones, piles, blood pressure and stroke, plus first aid, due date and BMI.'),
      ld: [crumbLd([[t(U.health), 'health.html']])],
      body: `${pageTop(p, trail, t(U.health), T('तकलीफ़ समझें, सही समय पर दिखाएँ।', 'Understand the problem and see a doctor in time.'))}<section class="wrap sec" id="conditions">${searchBox(p)}<ul class="depts">${linkRow(p, 'emergency-guide.html', 'alert', U.guide, ['हार्ट अटैक, लकवा, साँप काटना और दुर्घटना', 'Heart attack, stroke, snake bite and accidents']).replace('class="dept"', 'class="dept em"')}${ifShow('tools', linkRow(p, 'tools.html', 'calc', U.tools, ['प्रसव की तारीख़, BMI, दवा का चार्ट, इमरजेंसी कार्ड और बहुत कुछ', 'Due date, BMI, medicine chart, emergency card and more']))}${M.conditions.map((c) => linkRow(p, `conditions/${c.slug}.html`, dept(c.dept).icon, c.name, c.line)).join('')}</ul></section>
${ifShow('blog', `<section class="band"><div class="wrap">${head(T('सेहत के लेख', 'Health articles'))}<div class="cards">${eachPost((b) => postCard(p, b).replace(/h2>/g, 'h3>').replace('<h2', '<h3'))}</div></div></section>`)}` });
  }
  for (const c of M.conditions) {
    const file = `conditions/${c.slug}.html`, p = base + file, dp = dept(c.dept), trail = [[t(U.health), 'health.html'], [t(c.name)]];
    add(file, { title: T(`${t(c.name)}: लक्षण, देखभाल और इलाज | Noble Care Hospital, सीकर`, `${t(c.name)}: Symptoms, Care and Treatment | Noble Care Hospital, Sikar`), desc: `${t(c.line)}. ${T('Noble Care Hospital, सीकर', 'Noble Care Hospital, Sikar')}`,
      ld: [crumbLd(trail, p), { '@type': 'MedicalWebPage', name: t(c.name), description: t(c.line), url: canon(p), inLanguage: T('hi', 'en'), publisher: { '@id': `${H.site}/#hospital` } }],
      body: `${pageTop(p, trail, t(c.name), t(c.what), cta3(p, true))}
<section class="wrap sec two"><div><h2>${c.signsTitle ? t(c.signsTitle) : T('लक्षण', 'Symptoms')}</h2>${list(c.signs)}</div><div><p class="note em">${icon('alert')}<span><b>${T('तुरंत मदद लें', 'Get help at once')}</b>${esc(t(c.urgent))} <a href="${H.phoneLink}">${H.phone}</a></span></p></div>
<div><h2>${T('घर पर क्या करें', 'What you can do at home')}</h2>${list(c.care)}</div><div><h2>${T('डॉक्टर क्या करते हैं', 'What the doctor does')}</h2><p>${esc(t(c.doctor))}</p><p class="note">${icon('steth')}<span>${T('यह सामान्य जानकारी है, इलाज डॉक्टर की जाँच के बाद ही तय होता है।', 'This is general information. Treatment is decided only after a doctor examines you.')} <a href="${rel(p, `${base}departments/${dp.slug}.html`)}">${T(`${n(dp.name)} विभाग`, `${n(dp.name)} department`)}</a></span></p></div></section>
${ifDocs(c.dept, `<section class="wrap sec tight">${head(T('किन्हें दिखाएँ', 'Whom to see'))}<div class="docs">${eachDoc((x) => doctorCard(p, x), c.dept)}</div></section>`)}${booking(p, { dep: c.dept })}` });
  }
  {
    const p = base + 'emergency-guide.html', trail = [[t(U.health), 'health.html'], [t(U.guide)]];
    add('emergency-guide.html', { title: T('इमरजेंसी में पहले क्या करें: हार्ट अटैक, लकवा, साँप काटना | Noble Care Hospital, सीकर', 'First Aid: Heart Attack, Stroke, Snake Bite | Noble Care Hospital, Sikar'), desc: T('अस्पताल पहुँचने से पहले के ज़रूरी क़दम, आसान हिंदी में। इसे प्रिंट करके घर पर रखें।', 'Key steps before you reach the hospital, in simple words. Print it and keep it at home.'), ld: [crumbLd(trail, p)],
      body: `${pageTop(p, trail, t(U.guide), T('पहले मदद बुलाएँ, फिर ये क़दम करें।', 'Call for help first, then follow these steps.'), `<div class="cta"><a class="btn red" href="${H.phoneLink}">${icon('phone')}${T('अभी कॉल करें', 'Call now')}: ${H.phone}</a><button type="button" class="btn line" data-print>${icon('print')}${T('प्रिंट करें', 'Print')}</button></div><p class="hint">${T('सरकारी एम्बुलेंस: <a href="tel:108">108</a>। हर तरह की इमरजेंसी: <a href="tel:112">112</a>।', 'Government ambulance: <a href="tel:108">108</a>. Any emergency: <a href="tel:112">112</a>.')}</p>`)}
<section class="wrap sec"><div class="cards first-aid">${M.emergencies.map((x) => `<article class="card" id="${x.id}"><h2>${t(x.name)}</h2><p class="see">${t(x.see)}</p><ol class="steps">${x.steps.map((y) => `<li>${t(y)}</li>`).join('')}</ol></article>`).join('')}</div><p class="note">${icon('alert')}<span>${T('आने से पहले कॉल करके मरीज़ की हालत बता दें। अस्पताल बताएगा कि यहाँ लाएँ या सीधे किसी बड़े केंद्र ले जाएँ।', 'Call and describe the condition before you set out. The hospital will tell you whether to come here or go straight to a larger centre.')}</span></p></section>` });
  }
  // ---- health tools: a list, and one page for each tool ----
  {
    const p = base + 'tools.html', trail = [[t(U.health), 'health.html'], [t(U.tools)]];
    add('tools.html', { title: T('सेहत के टूल: प्रसव की तारीख़, BMI, दवा का चार्ट | Noble Care Hospital, सीकर', 'Health Tools: Due Date, BMI, Medicine Chart | Noble Care Hospital, Sikar'), desc: T('आसान हिंदी में सेहत के मुफ़्त टूल: प्रसव की तारीख़, BMI, BP और शुगर की डायरी, दवा का चार्ट, इमरजेंसी कार्ड और CPR की ताल।', 'Free health tools in simple words: due date, BMI, BP and sugar diary, medicine chart, emergency card and CPR beat.'), ld: [crumbLd(trail, p)],
      body: `${pageTop(p, trail, t(U.tools), T('यहाँ भरी जानकारी आपके फ़ोन में ही रहती है, अस्पताल तक नहीं जाती।', 'What you type here stays on your phone and is not sent to the hospital.'))}
<div class="wrap sec">${toolGroups.map(([g, name]) => { const rows = tools.filter((x) => x.group === g).map((x) => ifTool(x, linkRow(p, `tools/${x.slug}.html`, x.icon, x.name, x.line).replace('<li>', `<li id="${{ 'due-date': 'due', bmi: 'bmi' }[x.slug] || x.slug}">`).replace('</b>', (tpl ? wrap('wait.' + x.slug, ` <span class="wait">${T('जाँच बाकी', 'Not checked yet')}</span>`) : '') + '</b>'))).join(''); const all = `<section class="tool-set"><h2>${t(name)}</h2><ul class="depts">${rows}</ul></section>`; return tpl ? wrap('toolset.' + g, all) : all; }).join('\n')}</div>` });
    const bodies = toolBody({ T, t, esc, icon, H, tel, eachDoc, eachScheme, list, ifDocs, dept, link: (f) => rel(base + 'tools/x.html', base + f) });
    for (const x of tools) {
      if (x.doc && !tpl) continue; // has no ready page: it waits for the doctor, see tools_on() in api/lib.php
      const f = `tools/${x.slug}.html`, at = base + f, way = [[t(U.health), 'health.html'], [t(U.tools), 'tools.html'], [t(x.name)]];
      add(f, { title: `${t(x.name)} | Noble Care Hospital, ${T('सीकर', 'Sikar')}`, desc: `${t(x.line)}${T('। मुफ़्त टूल, आपकी जानकारी फ़ोन में ही रहती है।', '. A free tool. Your details stay on your phone.')}`, ld: [crumbLd(way, at)], tool: true,
        body: `${pageTop(at, way, t(x.name), t(x.line))}
${bodies[x.slug]()}
<div class="wrap narrow more-tools"><p class="hint">${T('यह टूल डॉक्टर की सलाह की जगह नहीं है। यहाँ भरी जानकारी आपके फ़ोन से बाहर नहीं जाती।', "This tool does not replace a doctor's advice. What you type here never leaves your phone.")}${x.base ? ` ${T('आधार:', 'Based on')} ${t(x.base)}${/[।.]$/.test(t(x.base)) ? '' : T('।', '.')}` : ''}</p><noscript><p class="note">${T('इस टूल के लिए JavaScript चालू होना चाहिए।', 'This tool needs JavaScript.')}</p></noscript><p class="more"><a href="../tools.html">${icon('calc')}${T('सेहत के सारे टूल', 'All health tools')}</a></p></div>` });
    }
  }

  // ---- search, notices, about, booking status ----
  {
    const p = base + 'search.html';
    const row = (r) => JSON.stringify(r) + ',';
    const people = eachDept('all', (d) => row([t(d.name), t(d.line), `departments/${d.slug}.html`, `${d.name.join(' ')} ${d.kw}`])) + eachDoc((d) => row([t(d.name), t(d.speciality), `doctors/${d.slug}.html`, `${d.name.join(' ')} ${d.speciality.join(' ')} ${dept(d.dept).kw} doctor`]));
    const rest = [...M.conditions.map((c) => [t(c.name), t(c.line), `conditions/${c.slug}.html`, `${c.name.join(' ')} ${c.kw}`]), ...M.emergencies.map((x) => [t(x.name), t(U.guide), `emergency-guide.html#${x.id}`, `${x.name.join(' ')} ${x.kw}`])].map(row).join('')
      + ifShow('blog', eachPost((b) => row([t(b.title), t(b.desc), `blog/${b.slug}.html`, `${b.title.join(' ')} ${b.tag.join(' ')}`]))) + ifShow('schemes', eachScheme((s) => row([t(s.name), T('दस्तावेज़ और मान्यता', 'Documents and cover'), 'schemes.html', `${s.name.join(' ')} ${s.full.join(' ')} yojana card cashless bima insurance`])))
      + ifShow('faq', eachFaq(() => '', (q) => row([t(q), t(U.faq), 'faq.html', q.join(' ')]))) + ifShow('tools', row([t(U.tools), T('सारे टूल एक जगह', 'All tools in one place'), 'tools.html', 'tool calculator health sehat']) + tools.map((x) => ifTool(x, row([t(x.name), t(x.line), `tools/${x.slug}.html`, `${x.name.join(' ')} ${x.kw}`]))).join('')) + ifShow('packages', row([t(U.pack), '', 'health-packages.html', 'package checkup janch price'])) + ifShow('notices', row([t(U.notices), '', 'notices.html', 'camp notice suchna'])) + ifShow('jobs', row([t(U.jobs), T('ख़ाली पद देखें और आवेदन करें', 'See openings and apply'), 'careers.html', 'naukri job jobs vacancy bharti career staff nurse resume cv kaam'])) + ifShow('admission', row([t(U.admit), T('काग़ज़, कमरे, मिलने का समय और छुट्टी', 'Papers, rooms, visiting hours and discharge'), 'admission.html', 'bharti admit admission kamra room ward rent kiraya visiting milne ka samay discharge chhutti'])) + ifShow('feedback', row([t(U.voice), T('अपनी बात अस्पताल के प्रबंधन तक पहुँचाएँ', 'Write to the hospital management'), 'feedback.html', 'shikayat complaint sujhav suggestion feedback rai']));
    const last = [[t(U.contact), t(H.address), 'contact.html', 'address pata map rasta phone number'], [t(U.mine), T('बुकिंग की स्थिति देखें', 'Check a booking'), 'my-appointment.html', 'appointment booking status']];
    const all = esc('[' + people + rest + JSON.stringify(last).slice(1)), index = tpl ? markFilter(markContacts(all, 'J'), 'J') : all;
    add('search.html', { title: T('खोजें | Noble Care Hospital, सीकर', 'Search | Noble Care Hospital, Sikar'), desc: T('बीमारी, डॉक्टर, विभाग या योजना खोजें।', 'Search conditions, doctors, departments and schemes.'), noindex: true,
      body: `${pageTop(p, [[t(U.search)]], T('क्या खोज रहे हैं?', 'What are you looking for?'))}<section class="wrap sec">${searchBox(p)}<p class="count" role="status"></p><ul class="depts" id="found" data-index="${index}"></ul><noscript><p>${T('खोज के लिए JavaScript चाहिए।', 'Search needs JavaScript.')} <a href="departments.html">${t(U.depts)}</a></p></noscript></section>` });
  }
  {
    const p = base + 'notices.html';
    add('notices.html', { title: T('सूचनाएँ और हेल्थ कैंप | Noble Care Hospital, सीकर', 'Notices and Health Camps | Noble Care Hospital, Sikar'), desc: T('Noble Care Hospital, सीकर की ताज़ा सूचनाएँ और हेल्थ कैंप की जानकारी।', 'Latest notices and health camps at Noble Care Hospital, Sikar.'), ld: [crumbLd([[t(U.notices), 'notices.html']])],
      body: `${pageTop(p, [[t(U.notices)]], t(U.notices))}<section class="wrap sec"><div class="cards" data-live="items"></div><p class="lead" data-live="no-items">${T(`अभी कोई नई सूचना नहीं है। कैंप के बारे में ${tel} पर पूछें।`, `There are no new notices. Call ${tel} to ask about camps.`)}</p>${ifShow('jobs', `<p class="more"><a href="careers.html">${icon('work')}${T('नौकरी की जानकारी', 'Job openings')}</a></p>`)}</section>` });
  }
  // ---- jobs: openings and applications come from the panel ----
  {
    const p = base + 'careers.html';
    add('careers.html', { title: T('नौकरी: ख़ाली पद और आवेदन | Noble Care Hospital, सीकर', 'Careers: Openings and Applications | Noble Care Hospital, Sikar'), desc: T('Noble Care Hospital, सीकर में नौकरी के ख़ाली पद देखें और ऑनलाइन आवेदन करें।', 'See job openings at Noble Care Hospital, Sikar and apply online.'), ld: [crumbLd([[t(U.jobs), 'careers.html']])],
      body: `${pageTop(p, [[t(U.jobs)]], T('Noble Care Hospital में नौकरी', 'Work at Noble Care Hospital'), T('ख़ाली पद देखें और मोबाइल से ही आवेदन करें।', 'See the openings and apply from your phone.'), `<div class="cta"><a class="btn main" href="job-apply.html">${icon('work')}${T('आवेदन करें', 'Apply')}</a><a class="btn line" href="${H.phoneLink}">${icon('phone')}${t(U.call)}</a></div>`)}
<section class="wrap sec" id="openings">${head(T('अभी ख़ाली पद', 'Current openings'))}<div class="cards jobs" data-live="jobs"></div><p class="lead" data-live="no-jobs">${T('अभी कोई पद नहीं निकला है। आप अपनी जानकारी फिर भी भेज सकते हैं, ज़रूरत होने पर अस्पताल आपको फ़ोन करेगा।', 'There are no openings right now. You can still send your details, and the hospital will call you if there is a need.')}</p></section>
<section class="band"><div class="wrap two even"><div><h2>${T('आवेदन कैसे करें', 'How to apply')}</h2><ol class="steps"><li>${T('ऊपर से पद चुनें और "आवेदन करें" दबाएँ।', 'Choose a post above and tap "Apply".')}</li><li>${T('नाम, मोबाइल, योग्यता और अनुभव भरें।', 'Enter your name, mobile, qualification and experience.')}</li><li>${T('बायोडाटा की PDF या साफ़ फ़ोटो लगाएँ। न हो तो बिना लगाए भी भेज सकते हैं।', 'Attach your CV as a PDF or a clear photo. You can also apply without one.')}</li><li>${T('बात आगे बढ़ने पर अस्पताल आपके मोबाइल पर फ़ोन करेगा।', 'If your application moves ahead, the hospital will call your mobile.')}</li></ol></div>
<div><h2>${T('मिलने आएँ तो ये साथ रखें', 'Bring these when you are called')}</h2>${list([['पहचान पत्र', 'Photo ID'], ['योग्यता के प्रमाणपत्र', 'Certificates of your qualification'], ['नर्सिंग, फ़ार्मेसी या मेडिकल काउंसिल का रजिस्ट्रेशन, अगर पद में ज़रूरी हो', 'Nursing, pharmacy or medical council registration, if the post needs it'], ['पुराने काम का अनुभव पत्र, अगर हो', 'Experience letters, if you have any']])}<p class="note em">${icon('alert')}<span><b>${T('नौकरी के नाम पर किसी को पैसे न दें', 'Do not pay anyone for a job')}</b>${T(`कोई पैसे माँगे तो ${tel} पर अस्पताल को बताएँ।`, `If someone asks for money, tell the hospital on ${tel}.`)}</span></p></div></div></section>` });
  }
  {
    const p = base + 'job-apply.html', no = `<i>${T('(ज़रूरी नहीं)', '(optional)')}</i>`;
    add('job-apply.html', { title: T('नौकरी के लिए आवेदन | Noble Care Hospital, सीकर', 'Job Application | Noble Care Hospital, Sikar'), desc: T('Noble Care Hospital, सीकर में नौकरी के लिए ऑनलाइन आवेदन करें।', 'Apply online for a job at Noble Care Hospital, Sikar.'), noindex: true,
      body: `${pageTop(p, [[t(U.jobs), 'careers.html'], [T('आवेदन', 'Apply')]], t(U.apply), T('फ़ॉर्म दो मिनट में भर जाता है। जानकारी सीधे अस्पताल पहुँचती है।', 'The form takes two minutes. Your details go straight to the hospital.'))}
<section class="wrap sec narrow"><form class="form apply" data-wa="${H.whatsappNumber}" action="${WA}" novalidate>
<div class="f wide"><label for="jp">${T('किस पद के लिए', 'Which post')}</label><select id="jp" name="post"><option value="">${T('कोई भी सही पद', 'Any suitable post')}</option></select></div>
<div class="f"><label for="jn">${T('आपका नाम', 'Your name')}</label><input id="jn" name="name" autocomplete="name" maxlength="80" required data-err="${T('अपना नाम लिखें', 'Enter your name')}"></div>
<div class="f"><label for="jm">${T('मोबाइल नंबर', 'Mobile number')}</label><input id="jm" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="16" required data-err="${T('10 अंकों का मोबाइल नंबर लिखें', 'Enter a 10-digit mobile number')}"></div>
<div class="f"><label for="jq">${T('योग्यता', 'Qualification')}</label><input id="jq" name="qual" maxlength="120" required placeholder="${T('जैसे GNM, D.Pharma, 12वीं', 'For example GNM, D.Pharma, 12th')}" data-err="${T('अपनी योग्यता लिखें', 'Enter your qualification')}"></div>
<div class="f"><label for="je">${T('अनुभव', 'Experience')}</label><select id="je" name="exp">${jobWords.have.map(([v, ...x]) => `<option value="${v}">${x[l]}</option>`).join('')}</select></div>
<div class="f wide"><label for="jc">${T('आप कहाँ रहते हैं', 'Where you live')} ${no}</label><input id="jc" name="place" maxlength="80" placeholder="${T('गाँव या शहर', 'Village or city')}"></div>
<div class="f wide"><label for="jx">${T('अपने काम के बारे में', 'About your work')} ${no}</label><textarea id="jx" name="note" rows="3" maxlength="600" placeholder="${T('पहले कहाँ काम किया, कब से आ सकते हैं', 'Where you have worked, and when you can join')}"></textarea></div>
<div class="f wide"><label for="jf">${T('बायोडाटा (CV)', 'CV or biodata')} ${no}</label><input id="jf" name="cv" type="file" accept=".pdf,image/jpeg,image/png,image/webp" data-err="${T('PDF या फ़ोटो चुनें, 5 MB से छोटी', 'Choose a PDF or a photo smaller than 5 MB')}"><p class="hint">${T('PDF या साफ़ फ़ोटो, 5 MB तक। आधार कार्ड न भेजें।', 'PDF or a clear photo, up to 5 MB. Please do not send your Aadhaar card.')}</p></div>
<p class="trap" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></p>
<div class="agree"><label><input type="checkbox" name="consent" value="1" data-err="${T('आगे बढ़ने के लिए सहमति दें', 'Please agree to continue')}"> <span>${T('नौकरी के लिए यह जानकारी अस्पताल 180 दिन तक रखे, मैं सहमत हूँ।', 'I agree that the hospital may keep these details for 180 days for this job application.')} <a href="privacy.html">${t(U.privacy)}</a></span></label></div>
<button class="btn main" type="submit"><span>${T('आवेदन भेजें', 'Send application')}</span></button><p class="status" role="status"></p>
<noscript><p class="hint">${T(`फ़ॉर्म के लिए JavaScript चाहिए। कृपया ${H.phone} पर कॉल करें।`, `The form needs JavaScript. Please call ${H.phone}.`)}</p></noscript></form></section>` });
  }
  {
    const p = base + 'admission.html';
    add('admission.html', { title: T('भर्ती की जानकारी: काग़ज़, कमरे और छुट्टी | Noble Care Hospital, सीकर', 'Admission: Papers, Rooms and Discharge | Noble Care Hospital, Sikar'), desc: T('Noble Care Hospital, सीकर में मरीज़ की भर्ती से छुट्टी तक: कौन-से काग़ज़ और सामान लाएँ, क्या पूछें और घर जाते समय क्या लें।', 'From admission to discharge at Noble Care Hospital, Sikar: papers and things to bring, what to ask, and what to collect before going home.'), ld: [crumbLd([[t(U.admit), 'admission.html']])],
      body: `${pageTop(p, [[t(U.admit)]], T('भर्ती से छुट्टी तक की जानकारी', 'From admission to discharge'), T('मरीज़ और परिवार के लिए: क्या साथ लाएँ, क्या पूछें और घर जाते समय क्या लें।', 'For patients and families: what to bring, what to ask and what to collect before going home.'), `<div class="cta"><a class="btn main" href="${H.phoneLink}">${icon('phone')}${t(U.call)}</a><a class="btn line" href="${WA}">${icon('whatsapp')}WhatsApp</a></div>`)}
<section class="wrap lead-in"><p class="note em">${icon('siren')}<span><b>${T('इमरजेंसी में काग़ज़ों के लिए न रुकें', 'In an emergency, do not wait for papers')}</b>${T(`मरीज़ को तुरंत लाएँ और रास्ते से ${tel} पर कॉल कर दें।`, `Bring the patient straight away and call ${tel} on the way.`)}</span></p></section>
<section class="wrap sec two even"><div><h2>${T('ये काग़ज़ साथ लाएँ', 'Papers to bring')}</h2>${list([['डॉक्टर का पर्चा, जिसमें भर्ती की सलाह लिखी हो', "The doctor's note advising admission"], ...C.commonDocs, ['चल रही दवाओं की सूची या दवाएँ', 'A list of current medicines, or the medicines themselves']])}</div>
<div><h2>${T('ये सामान रखें', 'Things to pack')}</h2>${list([['ढीले और आरामदायक कपड़े, चप्पल', 'Loose, comfortable clothes and slippers'], ['तौलिया, साबुन, ब्रश और कंघी', 'Towel, soap, toothbrush and comb'], ['चश्मा, कान की मशीन या छड़ी, अगर इस्तेमाल करते हों', 'Spectacles, hearing aid or walking stick, if used'], ['फ़ोन का चार्जर', 'Phone charger'], ['गहने और ज़्यादा नकद घर पर ही छोड़ें', 'Leave jewellery and large amounts of cash at home']])}</div></section>
<section class="band" data-live="rooms" hidden><div class="wrap">${head(T('कमरे और किराया', 'Rooms and charges'), T('कमरा ख़ाली है या नहीं, यह फ़ोन पर पूछ लें।', 'Please call to ask whether a room is free.'))}<div class="cards"></div></div></section>
<section class="wrap sec two even"><div><h2>${T('भर्ती के समय ये पूछ लें', 'Ask these at admission')}</h2><ol class="steps"><li>${T('इलाज और कमरे का अंदाज़न कुल ख़र्च कितना होगा और अभी कितना जमा करना है।', 'The estimated total cost of treatment and room, and how much to deposit now.')}</li><li>${T('योजना या बीमा हो तो कार्ड पहले ही दिखाएँ और पूछें कि क्या-क्या उसमें शामिल नहीं है।', 'If you have a scheme or insurance, show the card at the start and ask what it does not cover.')}</li><li>${T('मरीज़ के साथ कितने लोग रुक सकते हैं।', 'How many people can stay with the patient.')}</li><li>${T('इलाज के बारे में किस डॉक्टर से और किस समय बात होगी।', 'Which doctor will speak to you about the treatment, and when.')}</li></ol><p class="note" data-live="visit" hidden>${icon('clock')}<span><b>${T('मरीज़ से मिलने का समय', 'Visiting hours')}</b><span></span></span></p></div>
<div><h2>${T('साथ रहने वाले ध्यान रखें', 'For family and visitors')}</h2>${list([['मरीज़ को छूने से पहले और बाद में हाथ धोएँ।', 'Wash your hands before and after touching the patient.'], ['डॉक्टर या नर्स से पूछे बिना खाना, पानी या दवा न दें।', 'Do not give food, water or medicine without asking the doctor or nurse.'], ['किसी दवा से एलर्जी हो तो नर्स को पहले ही बता दें।', 'Tell the nurse at the start about any allergy to a medicine.'], ['खाँसी, बुखार या दस्त हो तो मिलने न आएँ।', 'Do not visit if you have a cough, fever or loose motions.'], ['वार्ड में धीरे बोलें और मरीज़ की फ़ोटो बिना पूछे न लें।', 'Speak softly in the ward, and do not take photos of patients without asking.']])}<div data-live="stay" hidden><h3>${T('और जानकारी', 'More information')}</h3></div></div></section>
<section class="band"><div class="wrap two even"><div><h2>${T('छुट्टी के दिन ये साथ ले जाएँ', 'Collect these at discharge')}</h2>${list([['छुट्टी का पर्चा (डिस्चार्ज समरी)', 'Discharge summary'], ['सभी जाँच रिपोर्ट और X-Ray', 'All test reports and X-rays'], ['पूरा बिल और जमा की रसीदें', 'The full bill and payment receipts'], ['दवाओं का पर्चा, किस दवा को कब और कितने दिन लेना है', 'Prescription showing when and for how long to take each medicine']])}</div>
<div><h2>${T('घर जाने से पहले ये पूछें', 'Ask before going home')}</h2>${list([['दोबारा कब और किस डॉक्टर को दिखाना है', 'When to come back, and to which doctor'], ['क्या खाना है और किससे परहेज़ करना है', 'What to eat and what to avoid'], ['पट्टी या टाँकों की देखभाल कैसे करनी है', 'How to look after a dressing or stitches'], ['कौन-सी तकलीफ़ होने पर तुरंत लौटना है', 'Which problems mean you should return at once']])}<p class="more"><a href="contact.html">${icon('pin')}${t(U.contact)}</a>${ifShow('schemes', `<a href="schemes.html">${icon('shield')}${t(U.schemes)}</a>`)}${ifShow('feedback', `<a href="feedback.html">${icon('talk')}${t(U.voice)}</a>`)}</p></div></div></section>` });
  }
  {
    const p = base + 'feedback.html', no = `<i>${T('(ज़रूरी नहीं)', '(optional)')}</i>`;
    add('feedback.html', { title: T('शिकायत और सुझाव | Noble Care Hospital, सीकर', 'Complaints and Feedback | Noble Care Hospital, Sikar'), desc: T('Noble Care Hospital, सीकर के बारे में शिकायत, सुझाव या तारीफ़ लिखकर भेजें।', 'Send a complaint, suggestion or appreciation to Noble Care Hospital, Sikar.'), ld: [crumbLd([[t(U.voice), 'feedback.html']])],
      body: `${pageTop(p, [[t(U.voice)]], t(U.voice), T('अपनी बात सीधे अस्पताल के प्रबंधन तक पहुँचाएँ। नाम लिखना ज़रूरी नहीं है।', 'Write straight to the hospital management. You do not have to give your name.'))}
<section class="wrap sec narrow"><p class="note em">${icon('siren')}<span><b>${T('मरीज़ को अभी मदद चाहिए?', 'Does a patient need help now?')}</b>${T(`यह फ़ॉर्म न भरें, ${tel} पर कॉल करें।`, `Do not use this form. Call ${tel}.`)}</span></p>
<form class="form voice" novalidate>
<div class="f"><label for="vk">${T('क्या लिखना चाहते हैं', 'What would you like to send')}</label><select id="vk" name="kind">${voiceWords.kind.map(([v, ...x]) => `<option value="${v}">${x[l]}</option>`).join('')}</select></div>
<div class="f"><label for="va">${T('किस बारे में', 'About')}</label><select id="va" name="about">${[...voiceWords.about.slice(1), voiceWords.about[0]].map(([v, ...x]) => `<option value="${v}"${v ? '' : ' selected'}>${x[l]}</option>`).join('')}</select></div>
<div class="f wide"><label for="vt">${T('पूरी बात', 'Your message')}</label><textarea id="vt" name="note" rows="5" maxlength="1500" required placeholder="${T('क्या हुआ, किस दिन और किस विभाग में', 'What happened, on which day and in which department')}" data-err="${T('अपनी बात लिखें', 'Write your message')}"></textarea></div>
<div class="f"><label for="vn">${T('आपका नाम', 'Your name')} ${no}</label><input id="vn" name="name" autocomplete="name" maxlength="80"></div>
<div class="f"><label for="vm">${T('मोबाइल नंबर', 'Mobile number')} ${no}</label><input id="vm" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="16" data-err="${T('10 अंकों का मोबाइल नंबर लिखें या ख़ाली छोड़ दें', 'Enter a 10-digit mobile number or leave this empty')}"></div>
<p class="hint wide">${T('नंबर देंगे तभी अस्पताल आपसे बात कर पाएगा।', 'The hospital can reply only if you give a number.')}</p>
<p class="trap" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></p>
<div class="agree"><label><input type="checkbox" name="consent" value="1" data-err="${T('आगे बढ़ने के लिए सहमति दें', 'Please agree to continue')}"> <span>${T('अस्पताल यह जानकारी 180 दिन तक रखे, मैं सहमत हूँ।', 'I agree that the hospital may keep this for 180 days.')} <a href="privacy.html">${t(U.privacy)}</a></span></label></div>
<button class="btn main" type="submit"><span>${T('भेजें', 'Send')}</span></button><p class="status" role="status"></p>
<noscript><p class="hint">${T(`फ़ॉर्म के लिए JavaScript चाहिए। कृपया ${H.phone} पर कॉल करें।`, `The form needs JavaScript. Please call ${H.phone}.`)}</p></noscript></form></section>` });
  }
  {
    const p = base + 'about.html';
    add('about.html', { title: T('अस्पताल का परिचय | Noble Care Hospital, सीकर', 'About Noble Care Hospital, Sikar'), desc: T('बस डिपो तिराहा, सीकर का Noble Care Hospital: विभाग, सुविधाएँ और डॉक्टर।', 'Noble Care Hospital at Bus Depot Tiraha, Sikar: departments, facilities and doctors.'), ld: [hospitalLd, crumbLd([[t(U.about), 'about.html']])],
      body: `${pageTop(p, [[t(U.about)]], t(U.about), T('Noble Care Hospital सीकर में बस डिपो तिराहा पर है। यहाँ अलग-अलग विभागों के डॉक्टर मिलते हैं, और इमरजेंसी दिन-रात चालू रहती है।', 'Noble Care Hospital is at Bus Depot Tiraha in Sikar. Doctors from different departments see patients here, and the emergency department is open day and night.'), cta3(p, false))}
<div class="wrap"><ul class="facts" data-live="facts" hidden></ul></div>
<section class="wrap prose" data-live="message" hidden><h2>${T('निदेशक का संदेश', "Director's message")}</h2><blockquote></blockquote><p class="spec"></p></section>
<section class="wrap sec two"><div><h2>${t(U.depts)}</h2><ul class="ticks">${eachDept('care', (d) => `<li>${icon('check')}<a href="${rel(p, `${base}departments/${d.slug}.html`)}">${n(d.name)}</a></li>`)}</ul></div><div><h2>${T('सुविधाएँ', 'Facilities')}</h2><ul class="ticks">${eachDept('facility', (d) => `<li>${icon('check')}<a href="${rel(p, `${base}departments/${d.slug}.html`)}">${n(d.name)}</a></li>`)}</ul></div></section>
<section class="band"><div class="wrap">${head(T('हमारे डॉक्टर', 'Our doctors'))}<div class="docs">${eachDoc((d) => doctorCard(p, d))}</div></div></section>` });
  }
  {
    const p = base + 'my-appointment.html';
    add('my-appointment.html', { title: T('मेरा अपॉइंटमेंट | Noble Care Hospital, सीकर', 'My Appointment | Noble Care Hospital, Sikar'), desc: T('बुकिंग नंबर और मोबाइल नंबर से अपॉइंटमेंट की स्थिति देखें।', 'Check your appointment with the booking number and mobile number.'), noindex: true,
      body: `${pageTop(p, [[t(U.mine)]], t(U.mine), T('बुकिंग नंबर और वही मोबाइल नंबर लिखें जो फ़ॉर्म में दिया था।', 'Enter your booking number and the mobile number you gave in the form.'))}<section class="wrap sec narrow"><form class="calc check" novalidate><div class="f"><label for="ref">${T('बुकिंग नंबर', 'Booking number')}</label><input id="ref" name="ref" autocomplete="off" placeholder="NCH-001" maxlength="12"></div><div class="f"><label for="mob">${T('मोबाइल नंबर', 'Mobile number')}</label><input id="mob" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="16"></div><button class="btn main">${T('स्थिति देखें', 'Check status')}</button></form><div class="result" role="status"></div><p class="hint">${T(`अपॉइंटमेंट बदलने या रद्द करने के लिए ${tel} पर कॉल करें या WhatsApp ${waL} पर लिखें।`, `To change or cancel, call ${tel} or message ${waL} on WhatsApp.`)}</p></section>` });
  }

  // ---- faq / contact / privacy ----
  const question = (name, text) => ({ '@type': 'Question', name, acceptedAnswer: { '@type': 'Answer', text } });
  add('faq.html', { title: T('सवाल-जवाब | Noble Care Hospital, सीकर', 'FAQ | Noble Care Hospital, Sikar'), desc: T('अपॉइंटमेंट, डॉक्टर, योजना, जाँच और इमरजेंसी से जुड़े आम सवालों के जवाब।', 'Answers to common questions on appointments, doctors, schemes, tests and emergencies.'),
    ld: [crumbLd([[t(U.faq), 'faq.html']]), { '@type': 'FAQPage', mainEntity: tpl ? ['@@questions'] : faqs.flatMap((g) => g.items).map(([q, a]) => question(t(q), plain(t(a)))) }],
    questions: tk('each q qa:' + l) + JSON.stringify(question(tk('q.q.' + l), tk('plain|q.a.' + l))) + tk('q.sep') + tk('end'),
    body: `${pageTop(base + 'faq.html', [[t(U.faq)]], T('अक्सर पूछे जाने वाले सवाल', 'Frequently asked questions'), T('जवाब न मिले तो कॉल या WhatsApp करें।', 'If you do not find your answer, call or message us.'))}<section class="wrap sec narrow">${eachFaq((title) => `<h2>${n(title)}</h2>`, (q, a) => `<details><summary>${n(q)}</summary><p>${fill(t(a))}</p></details>`)}</section>` });
  add('contact.html', { title: T('संपर्क और रास्ता | Noble Care Hospital, बस डिपो तिराहा, सीकर', 'Contact and Directions | Noble Care Hospital, Sikar'), desc: T(`पता: बस डिपो तिराहा, सीकर। फ़ोन ${H.phone}, WhatsApp ${H.whatsapp}। नक्शा और अपॉइंटमेंट।`, `Bus Depot Tiraha, Sikar. Phone ${H.phone}, WhatsApp ${H.whatsapp}. Map and appointments.`), ld: [hospitalLd, crumbLd([[t(U.contact), 'contact.html']])],
    body: `${pageTop(base + 'contact.html', [[t(U.contact)]], T('संपर्क करें', 'Contact us'), t(H.address), cta3(base + 'contact.html', true))}${contactBlock(base + 'contact.html')}${booking(base + 'contact.html')}` });
  add('privacy.html', { title: `${t(U.privacy)} | Noble Care Hospital, ${T('सीकर', 'Sikar')}`, desc: T('यह वेबसाइट आपकी जानकारी कैसे इस्तेमाल करती है और चिकित्सा संबंधी सूचना।', 'How this website uses your information, and the medical disclaimer.'),
    body: `${pageTop(base + 'privacy.html', [[t(U.privacy)]], T('प्राइवेसी पॉलिसी और सूचना', 'Privacy policy and disclaimer'))}<article class="wrap prose">${rich(C.privacy)}</article>` });

  return pages;
}

// Remove pages of schemes that are no longer active, then build both languages.
for (const d of ['schemes', 'en/schemes', 'tools', 'en/tools', 'api/tpl']) fs.rmSync(path.join(out, d), { recursive: true, force: true });
const pages = [...site(0), ...site(1)];
site(0, true); site(1, true);
fs.writeFileSync(path.join(out, 'api/tpl/.htaccess'), 'Require all denied\n');
const url = (p) => `${H.site}/${p.replace(/(^|\/)index\.html$/, '$1')}`;
fs.writeFileSync(path.join(out, 'sitemap.xml'), `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${pages.map((p) => `  <url><loc>${url(p)}</loc></url>`).join('\n')}\n</urlset>\n`);
fs.writeFileSync(path.join(out, 'robots.txt'), `User-agent: *\nAllow: /\nDisallow: /_build/\n\nSitemap: ${H.site}/sitemap.xml\n`);

// Names the booking API and staff panel need
fs.mkdirSync(path.join(out, 'api'), { recursive: true });
fs.writeFileSync(path.join(out, 'api/content.json'), JSON.stringify({ doctors: D.doctors.map((d) => ({ slug: d.slug, name: d.name, dept: d.dept, also: d.also || '', speciality: d.speciality })), departments: C.departments.map((d) => ({ slug: d.slug, icon: d.icon, facility: !!d.facility, emergency: !!d.emergency, name: d.name, line: d.line, intro: d.intro, signs: d.signs, urgent: d.urgent, bring: d.bring, article: ['', ''], kw: deptWords[d.slug] || '' })), hospital: { phone: H.phone, whatsapp: H.whatsapp, email: H.email, place: H.place }, icons, tools: tools.map(({ slug, group, icon, doc, name, line, base }) => ({ slug, group, icon, doc: !!doc, name, line, base: base || ['', ''] })), toolGroups, jobs: jobWords, voice: voiceWords, schemes: C.schemes.map((s) => ({ slug: s.slug, name: s.name, full: s.full, who: s.who, docs: s.docs })), posts: posts.map((b) => ({ slug: b.slug, icon: b.icon, dept: b.dept || '', tag: b.tag, title: b.title, desc: b.desc, body: [asText(b.body, 0), asText(b.body, 1)] })), faqs: faqs.map((g) => ({ id: code(g.title[0]), title: g.title, locked: !!g.locked, items: g.items.map(([q, a]) => ({ id: code(q[0]), q, a })) })) }).replaceAll(H.phone + ' पर', '{phone} पर').replaceAll('Call ' + H.phone, 'Call {phone}'));
fs.writeFileSync(path.join(out, 'manifest.webmanifest'), JSON.stringify({ name: H.name, short_name: 'Noble Care', lang: 'hi', start_url: './', display: 'minimal-ui', background_color: '#F0FDFA', theme_color: '#0F766E', icons: [192, 512].map((n) => ({ src: `images/icon-${n}.png`, sizes: `${n}x${n}`, type: 'image/png' })) }));

const missing = [...['opd', 'established', 'beds', 'surgeries', 'googleRating', 'googleReviews'].filter((k) => H[k] == null), !D.activeSchemes.length && 'activeSchemes', !has('images/hero.jpg') && 'images/hero.jpg', !D.gallery.length && 'gallery', !D.reviews.length && 'reviews', !D.packages.length && 'packages',
  ...D.doctors.flatMap((d) => ['degree', 'reg', 'experience', 'opd'].filter((k) => !d[k]).map((k) => `${d.slug}.${k}`)), ...D.doctors.filter((d) => !has(`images/doctors/${d.slug}.jpg`)).map((d) => `images/doctors/${d.slug}.jpg`)].filter(Boolean);
console.log(`${pages.length} पेज बने।\nअभी बाकी (${missing.length}): ${missing.join(', ')}`);
