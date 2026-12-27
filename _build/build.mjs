// वेबसाइट बनाने वाली स्क्रिप्ट: node _build/build.mjs [आउटपुट फ़ोल्डर]
// data.mjs + content.mjs से सारे HTML पेज बनाती है। HTML हाथ से न बदलें।
import fs from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { fileURLToPath } from 'node:url';
import * as C from './content.mjs';
import * as M from './health.mjs';

const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.dirname(here);
const D = await import(process.env.NCH_DATA ? path.resolve(process.env.NCH_DATA) : './data.mjs');
const out = path.resolve(process.argv[2] || root);
const H = D.hospital;
const icons = JSON.parse(fs.readFileSync(path.join(here, 'icons.json'), 'utf8'));

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const icon = (n, cls = '') => `<svg class="i ${cls}" viewBox="0 0 24 24" aria-hidden="true">${icons[n]}</svg>`;
const has = (f) => fs.existsSync(path.join(out, f));
const ver = (f) => crypto.createHash('md5').update(fs.readFileSync(path.join(root, f))).digest('hex').slice(0, 8);
const assetVer = { css: ver('css/style.css'), js: ver('js/main.js') };
const schemes = C.schemes.filter((s) => D.activeSchemes.includes(s.slug));
const posts = [...C.posts, ...M.morePosts];
// रोमन हिंदी में खोजने वालों के लिए
const deptWords = { orthopaedics: 'haddi haddi rog ortho bone jod', 'gynaecology-obstetrics': 'mahila stri rog prasuti delivery pregnancy garbh gynae', 'general-surgery': 'operation surgery pathri hernia bawasir', cardiology: 'dil hriday heart bp', physiotherapy: 'physio kasrat lakwa', emergency: 'emergency ambulance accident durghatna', 'icu-operation-theatre': 'icu ot operation bharti', 'laboratory-xray': 'lab khoon janch test xray x-ray blood', pharmacy: 'dawa dawai medicine medical store pharmacy timing raat' };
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
<path d="M22 406v-58" stroke="#7A5C3A" stroke-width="7"/><circle cx="20" cy="326" r="30" fill="#2F8F7F"/><circle cx="40" cy="342" r="20" fill="#3BA291"/>
<g transform="translate(236 356)"><path d="M0 8q0-8 8-8h84v72H0z" fill="#fff"/><path d="M92 16h22q8 0 12 8l12 22v26H92z" fill="#fff"/><path d="M100 24h14l10 20h-24z" fill="#99D5CF"/><path d="M0 48h138v8H0z" fill="#DC2626"/><path d="M40 12h12v9h9v12h-9v9H40v-9h-9V21h9z" fill="#0F766E"/><rect x="98" y="8" width="14" height="8" rx="3" fill="#DC2626"/><circle cx="28" cy="74" r="14" fill="#23403D"/><circle cx="28" cy="74" r="5" fill="#fff"/><circle cx="112" cy="74" r="14" fill="#23403D"/><circle cx="112" cy="74" r="5" fill="#fff"/></g></svg>`;
})();

// ---- UI strings ------------------------------------------------------------
const U = {
  tagline: ['सीकर', 'Sikar'], depts: ['विभाग', 'Departments'], docs: ['डॉक्टर', 'Doctors'], schemes: ['योजनाएँ', 'Schemes'],
  pack: ['हेल्थ पैकेज', 'Health packages'], blog: ['ब्लॉग', 'Blog'], faq: ['सवाल-जवाब', 'FAQ'], contact: ['संपर्क', 'Contact'], privacy: ['प्राइवेसी पॉलिसी', 'Privacy policy'],
  book: ['अपॉइंटमेंट लें', 'Book appointment'], bookShort: ['अपॉइंटमेंट', 'Appointment'], call: ['कॉल करें', 'Call'], wa: ['WhatsApp', 'WhatsApp'], home: ['होम', 'Home'],
  emergency: ['इमरजेंसी 24×7', 'Emergency 24×7'], skip: ['सीधे मुख्य जानकारी पर जाएँ', 'Skip to main content'], menu: ['मेन्यू', 'Menu'], theme: ['हल्का या गहरा रंग बदलें', 'Switch light or dark colours'],
  health: ['सेहत की जानकारी', 'Health advice'], cond: ['बीमारियाँ', 'Conditions'], guide: ['इमरजेंसी में पहले क्या करें', 'First aid in an emergency'], tools: ['सेहत के कैलकुलेटर', 'Health calculators'], search: ['खोजें', 'Search'], notices: ['सूचना, कैंप और नौकरी', 'Notices, camps and jobs'], about: ['अस्पताल का परिचय', 'About the hospital'], mine: ['मेरा अपॉइंटमेंट', 'My appointment'], big: ['बड़े अक्षर', 'Larger text'],
  askOpd: ['OPD का समय फ़ोन पर पूछें', 'Call for OPD hours'],
};

function site(l) {
  const t = (p) => (Array.isArray(p) ? p[l] : p);
  const T = (h, e) => (l ? e : h);
  const base = l ? 'en/' : '';
  const pages = [];
  const rel = (from, to) => { const r = path.posix.relative(path.posix.dirname(from), to); return r || path.posix.basename(to); };
  const canon = (p) => `${H.site}/${p.replace(/(^|\/)index\.html$/, '$1')}`;
  const tel = `<a href="${H.phoneLink}" class="nb">${H.phone}</a>`;
  const waL = `<a href="${WA}" class="nb">${H.whatsapp}</a>`;
  const fill = (s) => esc(s).replaceAll('{tel}', tel).replaceAll('{wa}', waL).replaceAll('{mail}', `<a href="mailto:${H.email}">${H.email}</a>`);
  const plain = (s) => s.replaceAll('{tel}', H.phone).replaceAll('{wa}', H.whatsapp).replaceAll('{mail}', H.email);
  const waText = (msg) => `${WA}?text=${encodeURIComponent(msg)}`;
  const dept = (slug) => C.departments.find((d) => d.slug === slug);
  const opdAnswer = H.opd ? T(`OPD का समय ${t(H.opd)} है। डॉक्टर के हिसाब से समय बदल सकता है, इसलिए आने से पहले {tel} पर पूछ लें।`, `OPD hours are ${t(H.opd)}. Hours can differ by doctor, so check on {tel} before you come.`)
    : T('हर डॉक्टर का समय अलग हो सकता है। आज कौन-से डॉक्टर कब मिलेंगे, यह {tel} पर पूछ लें। इमरजेंसी 24 घंटे चालू है।', 'Hours can differ for each doctor. Call {tel} to ask who is available and when. The emergency department is open 24 hours.');
  const schemeAnswer = schemes.length ? T(`अभी मान्य: ${schemes.map((s) => t(s.name)).join(', ')}। अपने इलाज के लिए मान्यता {tel} पर पक्की कर लें।`, `Currently accepted: ${schemes.map((s) => t(s.name)).join(', ')}. Confirm cover for your treatment on {tel}.`)
    : T('मान्य योजनाएँ समय-समय पर बदलती हैं। अपनी योजना का नाम {tel} या WhatsApp {wa} पर बताएँ, अस्पताल मान्यता की पुष्टि करेगा।', 'Accepted schemes change from time to time. Tell us the name of your scheme on {tel} or WhatsApp {wa} and the hospital will confirm.');
  const answer = (a) => (a === '{opd}' ? opdAnswer : a === '{schemes}' ? schemeAnswer : t(a));

  // ---- shared pieces ----
  const head = (n, sub, lvl = 2) => `<div class="head"><h${lvl}>${esc(n)}</h${lvl}>${sub ? `<p>${esc(sub)}</p>` : ''}</div>`;
  const nav = (p) => [['departments.html', U.depts], ['doctors.html', U.docs], ['schemes.html', U.schemes], ['health-packages.html', U.pack], ['health.html', ['सेहत', 'Health']], ['faq.html', U.faq], ['contact.html', U.contact]]
    .map(([f, n]) => { const cur = p === base + f || p.startsWith(base + f.replace('.html', '/')) || (f === 'health.html' && /^(conditions\/|blog|tools|emergency-guide)/.test(p.slice(base.length))); return `<a href="${rel(p, base + f)}"${cur ? ' aria-current="page"' : ''}>${t(n)}</a>`; }).join('');
  const logo = (p) => `<a class="logo" href="${rel(p, base + 'index.html')}"><svg viewBox="0 0 44 44" aria-hidden="true"><rect width="44" height="44" rx="12" fill="#0F766E"/><path d="M18 9h8v9h9v8h-9v9h-8v-9H9v-8h9z" fill="#fff"/></svg><span>Noble Care <b>Hospital</b></span></a>`;
  const arch = (img, alt, fallback, eager) => `<div class="arch">${img ? `<img src="${img}" alt="${esc(alt)}" width="800" height="1000" ${eager ? 'fetchpriority="high"' : 'loading="lazy"'}>` : fallback}</div>`;
  const docImg = (p, d) => has(`images/doctors/${d.slug}.jpg`) ? rel(p, `images/doctors/${d.slug}.jpg`) : null;
  const docArch = (p, d) => arch(docImg(p, d), t(d.name), `<span class="mono" aria-hidden="true">${icon(dept(d.dept).icon)}</span>`);

  const doctorCard = (p, d, lvl = 3) => `<article class="doc" data-dept="${d.dept}" data-doc="${d.slug}">
<a class="doc-photo" href="${rel(p, `${base}doctors/${d.slug}.html`)}" tabindex="-1" aria-hidden="true">${docArch(p, d)}</a>
<div><h${lvl}><a href="${rel(p, `${base}doctors/${d.slug}.html`)}">${t(d.name)}</a></h${lvl}><p class="spec">${t(d.speciality)}</p>
<p class="deg"${d.degree ? '' : ' hidden'}>${esc(d.degree || '')}</p><p class="when">${icon('clock')}<span>${d.opd ? t(d.opd) : t(U.askOpd)}</span></p>
<a class="btn line sm" href="${rel(p, `${base}doctors/${d.slug}.html`)}#appointment" aria-label="${t(d.name)}: ${t(U.book)}">${t(U.book)}</a></div></article>`;

  const deptRow = (p, d) => `<li><a class="dept${d.emergency ? ' em' : ''}" href="${rel(p, `${base}departments/${d.slug}.html`)}">${icon(d.icon, 'big')}<span><b>${t(d.name)}</b><small>${t(d.line)}</small></span>${icon('arrow', 'go')}</a></li>`;

  const form = (p, { dep = '', doc = '' } = {}) => {
    const id = 'f';
    const clinical = C.departments.filter((d) => D.doctors.some((x) => x.dept === d.slug));
    const opts = clinical.map((d) => `<option value="${d.slug}"${d.slug === dep ? ' selected' : ''}>${t(d.name)}</option>`).join('');
    const docs = D.doctors.map((d) => `<option value="${d.slug}" data-dept="${d.dept}"${d.slug === doc ? ' selected' : ''}>${t(d.name)}</option>`).join('');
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
<div class="agree" hidden><label><input type="checkbox" name="consent" value="1" data-err="${T('आगे बढ़ने के लिए सहमति दें', 'Please agree to continue')}"> <span>${T(`अपॉइंटमेंट के लिए यह जानकारी अस्पताल रखे, मैं सहमत हूँ। <a href="${rel(p, base + 'privacy.html')}">प्राइवेसी पॉलिसी</a>`, `I agree that the hospital may keep these details for my appointment. <a href="${rel(p, base + 'privacy.html')}">Privacy policy</a>`)}</span></label></div>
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
<div><dt>${icon('clock')}${T('समय', 'Hours')}</dt><dd>${T('इमरजेंसी और एम्बुलेंस: 24×7', 'Emergency and ambulance: 24×7')}<br>${T('फ़ार्मेसी', 'Pharmacy')}: ${t(C.departments.find((d) => d.slug === 'pharmacy').line)}<br><span data-live="opd">OPD: ${H.opd ? t(H.opd) : T('फ़ोन पर पूछें', 'please call')}</span></dd></div></dl></div></section>`;
  const list = (items) => `<ul class="ticks">${items.map((i) => `<li>${icon('check')}<span>${fill(t(i))}</span></li>`).join('')}</ul>`;
  const rich = (body) => body.map(([k, v]) => k === 'h' ? `<h2>${esc(t(v))}</h2>` : k === 'p' ? `<p>${fill(t(v))}</p>` : `<ul>${v.map((i) => `<li>${fill(t(i))}</li>`).join('')}</ul>`).join('\n');
  const searchBox = (p, q = false) => `<form class="find" action="${rel(p, base + 'search.html')}" role="search"><label class="sr" for="q">${T('तकलीफ़, डॉक्टर या विभाग खोजें', 'Search a problem, doctor or department')}</label><input id="q" name="q" type="search" autocomplete="off" placeholder="${T('जैसे घुटने का दर्द, ghutna, पथरी', 'For example knee pain, stone, BP')}"><button class="btn main">${icon('search')}<span>${t(U.search)}</span></button></form>`;
  const linkRow = (p, f, ic, a, b) => `<li><a class="dept" href="${rel(p, base + f)}">${icon(ic, 'big')}<span><b>${t(a)}</b><small>${t(b)}</small></span>${icon('arrow', 'go')}</a></li>`;
  const crumbs = (p, trail) => `<nav class="crumbs" aria-label="${T('आप यहाँ हैं', 'Breadcrumb')}"><a href="${rel(p, base + 'index.html')}">${t(U.home)}</a>${trail.map(([n, f]) => `<span aria-hidden="true">/</span>${f ? `<a href="${rel(p, base + f)}">${n}</a>` : `<span>${n}</span>`}`).join('')}</nav>`;
  const crumbLd = (trail, p) => ({ '@type': 'BreadcrumbList', itemListElement: [[t(U.home), 'index.html'], ...trail].map(([n, f], i) => ({ '@type': 'ListItem', position: i + 1, name: n, item: canon(f ? base + f : p) })) });
  const pageTop = (p, trail, title, sub, extra = '') => `<div class="top"><div class="wrap">${crumbs(p, trail)}<h1>${esc(title)}</h1>${sub ? `<p class="lead">${esc(sub)}</p>` : ''}${extra}</div></div>`;
  const cta3 = (p, here) => `<div class="cta"><a class="btn main" href="${here ? '' : rel(p, base + 'index.html')}#appointment">${icon('calendar')}${t(U.book)}</a><a class="btn line" href="${H.phoneLink}">${icon('phone')}${t(U.call)}</a><a class="btn line" href="${WA}">${icon('whatsapp')}WhatsApp</a></div>`;

  const add = (file, o) => {
    const p = base + file, alt = l ? file : 'en/' + file, hasForm = o.body.includes('id="appointment"');
    const bookHref = (hasForm ? '' : rel(p, base + 'index.html')) + '#appointment';
    const ld = o.ld ? `<script type="application/ld+json">${JSON.stringify({ '@context': 'https://schema.org', '@graph': o.ld }).replace(/</g, '\\u003c')}</script>` : '';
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
<link rel="alternate" hreflang="en" href="${canon('en/' + file)}">
<link rel="alternate" hreflang="x-default" href="${canon(file)}">
<meta property="og:type" content="${o.article ? 'article' : 'website'}"><meta property="og:site_name" content="${H.name}"><meta property="og:locale" content="${T('hi_IN', 'en_IN')}">
<meta property="og:title" content="${esc(o.title)}"><meta property="og:description" content="${esc(o.desc)}"><meta property="og:url" content="${canon(p)}"><meta property="og:image" content="${H.site}/images/og.png"><meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#0F766E">
<link rel="icon" href="${rel(p, 'images/favicon.svg')}" type="image/svg+xml"><link rel="apple-touch-icon" href="${rel(p, 'images/apple-touch-icon.png')}"><link rel="manifest" href="${rel(p, 'manifest.webmanifest')}">
<link rel="preload" href="${rel(p, T('fonts/mukta-devanagari-700-normal.woff2', 'fonts/mukta-latin-700-normal.woff2'))}" as="font" type="font/woff2" crossorigin>
<script>try{if(localStorage.getItem('nch-theme')==='dark')document.documentElement.dataset.theme='dark';if(localStorage.getItem('nch-big'))document.documentElement.dataset.big='1'}catch(e){}</script>
<link rel="stylesheet" href="${rel(p, 'css/style.css')}?v=${assetVer.css}">
${ld}
</head>
<body>
<a class="skip" href="#main">${t(U.skip)}</a>${archDef}
<aside class="bar" aria-label="${T('इमरजेंसी और भाषा', 'Emergency and language')}"><div class="wrap"><a class="bar-em" href="${H.phoneLink}">${icon('phone')}<span>${t(U.emergency)}</span> <b>${H.phone}</b></a>
<span class="bar-opd">${icon('clock')}<span data-live="opd">${H.opd ? `OPD: ${t(H.opd)}` : t(U.askOpd)}</span></span>
<span class="bar-end"><a class="tool w" href="${rel(p, base + 'search.html')}" aria-label="${t(U.search)}">${icon('search')}</a><button type="button" class="tool bigger" aria-label="${t(U.big)}" aria-pressed="false">${icon('big')}</button><button type="button" class="tool theme w" aria-label="${t(U.theme)}">${icon('moon', 'm')}${icon('sun', 's')}</button><a class="lang" href="${rel(p, alt)}" hreflang="${T('en', 'hi')}" lang="${T('en', 'hi')}">${T('English', 'हिंदी')}</a></span></div></aside>
<header class="site"><div class="wrap">${logo(p)}<button type="button" class="burger" aria-label="${t(U.menu)}" aria-expanded="false" aria-controls="nav">${icon('menu', 'o')}${icon('close', 'c')}<span>${t(U.menu)}</span></button>
<nav id="nav" aria-label="${T('मुख्य मेन्यू', 'Main menu')}">${nav(p)}<a class="m" href="${rel(p, base + 'search.html')}">${t(U.search)}</a><a class="m" href="${rel(p, base + 'my-appointment.html')}">${t(U.mine)}</a><button type="button" class="m theme">${icon('moon', 'm-i')}${t(U.theme)}</button></nav><a class="btn main sm book" href="${bookHref}">${t(U.book)}</a></div></header>
<main id="main">
${o.body}
</main>
<footer><div class="wrap foot"><div>${logo(p)}<p>${t(H.address)}</p><p>${tel}<br>WhatsApp ${waL}<br><a href="mailto:${H.email}">${H.email}</a></p></div>
<div><h2>${t(U.depts)}</h2>${C.departments.map((d) => `<a href="${rel(p, `${base}departments/${d.slug}.html`)}">${t(d.name)}</a>`).join('')}</div>
<div><h2>${t(U.docs)}</h2>${D.doctors.map((d) => `<a href="${rel(p, `${base}doctors/${d.slug}.html`)}">${t(d.name)}</a>`).join('')}</div>
<div><h2>${T('और जानकारी', 'More')}</h2>${[['about.html', U.about], ['schemes.html', U.schemes], ['health-packages.html', U.pack], ['health.html', U.health], ['emergency-guide.html', U.guide], ['notices.html', U.notices], ['my-appointment.html', U.mine], ['faq.html', U.faq], ['contact.html', U.contact], ['privacy.html', U.privacy]].map(([f, n]) => `<a href="${rel(p, base + f)}">${t(n)}</a>`).join('')}</div></div>
<div class="wrap legal"><p>© ${new Date().getFullYear()} ${H.name}, ${T('सीकर', 'Sikar')}</p><p>${T('यह जानकारी सामान्य समझ के लिए है, डॉक्टर की सलाह की जगह नहीं।', "Information here is general and does not replace a doctor's advice.")}</p></div></footer>
<nav class="dock" aria-label="${T('तुरंत संपर्क', 'Quick contact')}"><a href="${H.phoneLink}">${icon('phone')}${T('कॉल', 'Call')}</a><a href="${WA}">${icon('whatsapp')}WhatsApp</a><a class="on" href="${bookHref}">${icon('calendar')}${t(U.bookShort)}</a></nav>
<nav class="fabs" aria-label="${T('WhatsApp और ऊपर जाएँ', 'WhatsApp and back to top')}"><a href="${WA}" aria-label="${T('WhatsApp पर लिखें', 'Message on WhatsApp')}">${icon('whatsapp')}</a><button type="button" class="totop" aria-label="${T('ऊपर जाएँ', 'Back to top')}" hidden>${icon('up')}</button></nav>
<script src="${rel(p, 'js/main.js')}?v=${assetVer.js}" defer></script>
</body>
</html>
`;
    const f = path.join(out, p); fs.mkdirSync(path.dirname(f), { recursive: true }); fs.writeFileSync(f, html);
  };

  const hospitalLd = { '@type': 'Hospital', '@id': `${H.site}/#hospital`, name: H.name, url: canon(base + 'index.html'), telephone: '+91-1572-271272', email: H.email, image: `${H.site}/images/og.png`, hasMap: mapDir,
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
      desc: T(`बस डिपो तिराहा, सीकर। हड्डी रोग, स्त्री एवं प्रसूति रोग, जनरल सर्जरी, हृदय रोग और फ़िज़ियोथेरेपी। 24×7 इमरजेंसी और एम्बुलेंस। फ़ोन ${H.phone}`, `Bus Depot Tiraha, Sikar. Orthopaedics, gynaecology, general surgery, cardiology and physiotherapy. 24×7 emergency and ambulance. Phone ${H.phone}`),
      ld: [hospitalLd, { '@type': 'WebSite', name: H.name, url: H.site + '/', inLanguage: ['hi', 'en'] }],
      body: `<section class="hero" id="top"><div class="wrap"><div class="hero-text"><p class="place">${icon('pin')}${t(H.address)}</p>
<h1>${T('सीकर में आपके परिवार का भरोसेमंद अस्पताल', "Your family's trusted hospital in Sikar")}</h1>
<p class="lead">${T('हड्डी रोग, स्त्री एवं प्रसूति रोग, जनरल सर्जरी, हृदय रोग और फ़िज़ियोथेरेपी, सब एक ही जगह।', 'Orthopaedics, obstetrics and gynaecology, general surgery, cardiology and physiotherapy, all in one place.')}</p>
<div class="cta"><a class="btn main" href="#appointment">${icon('calendar')}${t(U.book)}</a><a class="btn line" href="${H.phoneLink}">${icon('phone')}${t(U.call)}</a><a class="btn line" href="${WA}">${icon('whatsapp')}WhatsApp</a></div></div>
<figure class="hero-pic" data-live="hero">${arch(heroImg, t(D.heroAlt), scene, true)}${heroImg ? '' : `<figcaption>${T('प्रतीकात्मक चित्र', 'Illustration')}</figcaption>`}</figure></div></section>
<div class="wrap"><ul class="trust"><li>${icon('ambulance', 'big')}<span><b>${T('24×7 इमरजेंसी', '24×7 emergency')}</b><small>${T('एम्बुलेंस और इमरजेंसी की दवा भी दिन-रात', 'Ambulance and emergency medicines, day and night')}</small></span></li><li>${icon('bed', 'big')}<span><b>${T('ICU और ऑपरेशन थिएटर', 'ICU and operation theatre')}</b><small>${T('लैब और डिजिटल X-Ray भी यहीं', 'Lab and digital X-ray on site')}</small></span></li><li>${icon('shield', 'big')}<span><b>${T('कैशलेस योजनाएँ', 'Cashless schemes')}</b><small><a href="#schemes" data-live="scheme-names">${schemes.length ? schemes.map((s) => t(s.name)).join(', ') : T('अपनी योजना की मान्यता पूछें', 'Ask if yours is accepted')}</a></small></span></li></ul>
<ul class="facts" data-live="facts"${facts.length ? '' : ' hidden'}>${facts.map(([a, b]) => `<li><b>${a}</b><span>${b}</span></li>`).join('')}</ul>
<a class="news" data-live="news" href="notices.html" hidden>${icon('bell')}<span></span>${icon('arrow')}</a></div>
<section class="wrap sec" id="departments">${head(T('आपको किस तकलीफ़ के लिए दिखाना है?', 'What do you need help with?'), T('विभाग चुनें और जानें कि कब दिखाना चाहिए और साथ क्या लाना है।', 'Choose a department to see when to visit and what to bring.'))}${searchBox(p)}<ul class="depts">${C.departments.map((d) => deptRow(p, d)).join('')}</ul>
<p class="more"><a href="emergency-guide.html">${icon('alert')}${t(U.guide)}</a><a href="health.html#conditions">${icon('steth')}${T('बीमारियों की जानकारी', 'About common conditions')}</a><a href="tools.html">${icon('calc')}${T('प्रसव की तारीख़ और BMI', 'Due date and BMI')}</a></p></section>
<section class="band" id="doctors"><div class="wrap">${head(T('हमारे डॉक्टर', 'Our doctors'))}<div class="docs">${D.doctors.map((d) => doctorCard(p, d)).join('')}</div></div></section>
<section class="wrap sec" id="schemes">${head(T('सरकारी योजनाएँ और बीमा', 'Government schemes and insurance'), schemes.length ? T('अपनी योजना चुनें और ज़रूरी दस्तावेज़ देखें।', 'Choose your scheme to see the documents you need.') : '')}<div data-live="schemes">${schemeSection}</div></section>
<section class="band" id="gallery"><div class="wrap"><div data-live="gallery"${pics.length ? '' : ' hidden'}>${head(T('अस्पताल की तस्वीरें', 'Inside the hospital'))}<div class="pics">${pics.map((g) => `<a href="${rel(p, 'images/gallery/' + g.file)}"><img src="${rel(p, 'images/gallery/' + g.file)}" alt="" width="800" height="600" loading="lazy"><span>${t(g.caption)}</span></a>`).join('')}</div></div>
<div class="reviews" id="testimonials">${head(T('मरीज़ क्या कहते हैं', 'What patients say'))}<div data-live="reviews">${D.reviews.length ? `<div class="cards">${D.reviews.map((r) => `<blockquote class="card"><p class="stars" role="img" aria-label="${r.rating}/5">${icon('star').repeat(r.rating)}</p><p>${esc(r.text)}</p><footer>${esc(r.name)}${r.date ? `, ${esc(r.date)}` : ''}</footer></blockquote>`).join('')}</div>` : `<p class="lead">${T('मरीज़ों के रिव्यू सीधे Google पर पढ़ें, या अपने इलाज का अनुभव वहाँ लिखें।', 'Read patient reviews directly on Google, or share your own experience there.')}</p>`}</div><a class="btn line" data-live="review-url" href="${esc(H.googleUrl)}" target="_blank" rel="noopener">${icon('star')}${T('Google पर रिव्यू पढ़ें', 'Read reviews on Google')}</a></div></div></section>
${booking(p).replace('class="band"', 'class="sec"')}
${contactBlock(p)}`,
    });
  }

  // ---- departments ----
  add('departments.html', { title: T('विभाग और सुविधाएँ | Noble Care Hospital, सीकर', 'Departments and Facilities | Noble Care Hospital, Sikar'), desc: T('हड्डी रोग, स्त्री रोग, सर्जरी, हृदय रोग, फ़िज़ियोथेरेपी, 24×7 इमरजेंसी, ICU, लैब, X-Ray और फ़ार्मेसी की जानकारी।', 'Orthopaedics, gynaecology, surgery, cardiology, physiotherapy, 24×7 emergency, ICU, lab, X-ray and pharmacy.'),
    ld: [crumbLd([[t(U.depts), 'departments.html']])],
    body: `${pageTop(base + 'departments.html', [[t(U.depts)]], T('विभाग और सुविधाएँ', 'Departments and facilities'), T('अपनी तकलीफ़ के हिसाब से विभाग चुनें। समझ न आए तो कॉल करके पूछ लें।', 'Choose the department that matches your problem. If you are not sure, call and ask.'))}<section class="wrap sec"><ul class="depts">${C.departments.map((d) => deptRow(base + 'departments.html', d)).join('')}</ul></section>` });
  for (const d of C.departments) {
    const file = `departments/${d.slug}.html`, p = base + file, docs = D.doctors.filter((x) => x.dept === d.slug), trail = [[t(U.depts), 'departments.html'], [t(d.name)]];
    add(file, { title: T(`${t(d.name)}, सीकर | Noble Care Hospital`, `${t(d.name)} in Sikar | Noble Care Hospital`), desc: `${t(d.line)}. ${T('बस डिपो तिराहा, सीकर। फ़ोन', 'Bus Depot Tiraha, Sikar. Phone')} ${H.phone}`,
      ld: [crumbLd(trail, p), { '@type': 'MedicalWebPage', name: t(d.name), description: t(d.line), url: canon(p), publisher: { '@id': `${H.site}/#hospital` } }],
      body: `${pageTop(p, trail, t(d.name), t(d.intro), d.emergency ? `<div class="cta"><a class="btn red" href="${H.phoneLink}">${icon('phone')}${T('अभी कॉल करें', 'Call now')}: ${H.phone}</a><a class="btn line" href="${esc(mapDir)}" target="_blank" rel="noopener">${icon('nav')}${T('रास्ता देखें', 'Get directions')}</a></div>` : cta3(p, true))}
<section class="wrap sec two"><div><h2>${d.signsTitle ? t(d.signsTitle) : d.emergency ? T('इन हालात में तुरंत आएँ', 'Come at once for these') : T('कब दिखाना चाहिए', 'When to see a doctor')}</h2>${list(d.signs)}</div>
<div><p class="note em">${icon('alert')}<span><b>${d.signsTitle ? T('ध्यान रखें', 'Important') : T('तुरंत मदद लें', 'Get help at once')}</b>${esc(t(d.urgent))}</span></p><p class="note">${icon('file')}<span><b>${T('साथ क्या लाएँ', 'What to bring')}</b>${esc(t(d.bring))}</span></p></div></section>
${M.conditions.some((c) => c.dept === d.slug) ? `<section class="wrap sec tight">${head(T('इस विभाग की आम बीमारियाँ', 'Common conditions'))}<ul class="depts">${M.conditions.filter((c) => c.dept === d.slug).map((c) => linkRow(p, `conditions/${c.slug}.html`, d.icon, c.name, c.line)).join('')}</ul></section>` : ''}
${docs.length ? `<section class="wrap sec tight">${head(T('इस विभाग के डॉक्टर', 'Doctors in this department'))}<div class="docs">${docs.map((x) => doctorCard(p, x)).join('')}</div></section>` : ''}
${d.emergency ? '' : booking(p, { dep: d.slug })}` });
  }

  // ---- doctors ----
  {
    const p = base + 'doctors.html', ds = C.departments.filter((d) => D.doctors.some((x) => x.dept === d.slug));
    add('doctors.html', { title: T('डॉक्टर और OPD | Noble Care Hospital, सीकर', 'Doctors and OPD | Noble Care Hospital, Sikar'), desc: T('सीकर के Noble Care Hospital में हड्डी रोग, स्त्री रोग, सर्जरी, हृदय रोग और फ़िज़ियोथेरेपी के डॉक्टर। अपॉइंटमेंट लें।', 'Doctors for orthopaedics, gynaecology, surgery, cardiology and physiotherapy at Noble Care Hospital, Sikar. Book an appointment.'),
      ld: [crumbLd([[t(U.docs), 'doctors.html']])],
      body: `${pageTop(p, [[t(U.docs)]], T('हमारे डॉक्टर', 'Our doctors'), T('आने से पहले फ़ोन पर पूछ लें कि डॉक्टर उस दिन उपलब्ध हैं या नहीं।', 'Please call before you come to check that the doctor is available that day.'))}
<section class="wrap sec"><div class="filters" role="group" aria-label="${T('विभाग से चुनें', 'Filter by department')}" hidden><button type="button" aria-pressed="true" data-f="">${T('सभी', 'All')}</button>${ds.map((d) => `<button type="button" aria-pressed="false" data-f="${d.slug}">${t(d.name)}</button>`).join('')}</div><div class="docs">${D.doctors.map((d) => doctorCard(p, d, 2)).join('')}</div></section>` });
  }
  for (const d of D.doctors) {
    const file = `doctors/${d.slug}.html`, p = base + file, dp = dept(d.dept), trail = [[t(U.docs), 'doctors.html'], [t(d.name)]];
    const rows = [[T('विभाग', 'Department'), `<a href="${rel(p, `${base}departments/${dp.slug}.html`)}">${t(dp.name)}</a>`], d.degree && [T('डिग्री', 'Qualification'), esc(d.degree)], d.experience && [T('अनुभव', 'Experience'), t(d.experience)], d.reg && [T('रजिस्ट्रेशन नंबर', 'Registration no.'), esc(d.reg)], [T('OPD के दिन और समय', 'OPD days and hours'), d.opd ? t(d.opd) : `${T('फ़ोन पर पूछें:', 'Please call:')} ${tel}`], [T('स्थान', 'Location'), t(H.address)]].filter(Boolean);
    const img = docImg(p, d);
    add(file, { title: T(`${t(d.name)}, ${t(d.speciality)}, सीकर | Noble Care Hospital`, `${t(d.name)}, ${t(d.speciality)}, Sikar | Noble Care Hospital`), desc: T(`${t(d.name)}, ${t(d.speciality)}, Noble Care Hospital, बस डिपो तिराहा, सीकर। अपॉइंटमेंट के लिए ${H.phone} पर कॉल करें।`, `${t(d.name)}, ${t(d.speciality)}, at Noble Care Hospital, Bus Depot Tiraha, Sikar. Call ${H.phone} for an appointment.`),
      ld: [crumbLd(trail, p), { '@type': 'Person', name: t(d.name), jobTitle: t(d.speciality), worksFor: { '@id': `${H.site}/#hospital`, '@type': 'Hospital', name: H.name }, url: canon(p), ...(img ? { image: `${H.site}/images/doctors/${d.slug}.jpg` } : {}) }],
      body: `<div class="top"><div class="wrap profile" data-profile="${d.slug}"><div class="profile-pic${img ? '' : ' none'}">${docArch(p, d)}</div><div>${crumbs(p, trail)}<h1>${t(d.name)}</h1><p class="lead">${t(d.speciality)}</p><dl class="rows">${rows.map(([a, b]) => `<div${a === T('OPD के दिन और समय', 'OPD days and hours') ? ' class="opd-row"' : ''}><dt>${a}</dt><dd>${b}</dd></div>`).join('')}</dl>${cta3(p, true)}</div></div></div>
<section class="wrap sec two"><div><h2>${T('कब दिखाना चाहिए', 'When to see a doctor')}</h2>${list(dp.signs)}</div><div><p class="note em">${icon('alert')}<span><b>${T('तुरंत मदद लें', 'Get help at once')}</b>${esc(t(dp.urgent))}</span></p><p class="note">${icon('file')}<span><b>${T('साथ क्या लाएँ', 'What to bring')}</b>${esc(t(dp.bring))}</span></p></div></section>
${booking(p, { dep: d.dept, doc: d.slug, title: T(`${t(d.name)} से मिलने के लिए`, `Book with ${t(d.name)}`) })}` });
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
  for (const s of schemes) {
    const file = `schemes/${s.slug}.html`, p = base + file, trail = [[t(U.schemes), 'schemes.html'], [t(s.name)]];
    add(file, { title: T(`${t(s.name)} से कैशलेस इलाज, सीकर | Noble Care Hospital`, `${t(s.name)} Cashless Treatment in Sikar | Noble Care Hospital`), desc: T(`${t(s.full)}: ज़रूरी दस्तावेज़ और प्रक्रिया। Noble Care Hospital, सीकर। फ़ोन ${H.phone}`, `${t(s.full)}: documents and process at Noble Care Hospital, Sikar. Phone ${H.phone}`),
      ld: [crumbLd(trail, p)],
      body: `${pageTop(p, trail, t(s.name), t(s.full), cta3(p, true))}<section class="wrap sec two"><div><h2>${T('ज़रूरी दस्तावेज़', 'Documents you need')}</h2>${list(s.docs)}</div><div><h2>${T('किसके लिए', 'Who it is for')}</h2><p>${t(s.who)}</p><p class="note">${icon('phone')}<span><b>${T('आने से पहले पक्का करें', 'Confirm before you come')}</b>${T(`नियम और दस्तावेज़ बदल सकते हैं। अपने इलाज की मान्यता ${tel} पर पूछ लें।`, `Rules and documents can change. Check cover for your treatment on ${tel}.`)}</span></p></div></section>${booking(p)}` });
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
  const postCard = (p, b) => `<article class="card post">${icon(b.icon, 'big')}<p class="spec">${t(b.tag)}</p><h2><a href="${rel(p, `${base}blog/${b.slug}.html`)}">${t(b.title)}</a></h2><p>${t(b.desc)}</p></article>`;
  add('blog.html', { title: T('ब्लॉग: सेहत के लेख | Noble Care Hospital, सीकर', 'Health Blog | Noble Care Hospital, Sikar'), desc: T('दिल, डायबिटीज़, गर्भावस्था, बच्चे, लू, डेंगू और खानपान पर आसान हिंदी में लेख।', 'Simple articles on the heart, diabetes, pregnancy, children, heat stroke, dengue and food.'), ld: [crumbLd([[t(U.blog), 'blog.html']])],
    body: `${pageTop(base + 'blog.html', [[t(U.blog)]], T('सेहत के लेख', 'Health articles'), T('आसान भाषा में, पूरे परिवार के लिए।', 'In simple words, for the whole family.'))}<section class="wrap sec"><div class="cards">${posts.map((b) => postCard(base + 'blog.html', b)).join('')}</div></section>` });
  for (const b of posts) {
    const file = `blog/${b.slug}.html`, p = base + file, trail = [[t(U.blog), 'blog.html'], [t(b.title)]], dp = b.dept && dept(b.dept);
    add(file, { article: true, title: `${t(b.title)} | Noble Care Hospital`, desc: t(b.desc), ld: [crumbLd(trail, p), { '@type': 'Article', headline: t(b.title), description: t(b.desc), inLanguage: T('hi', 'en'), mainEntityOfPage: canon(p), image: `${H.site}/images/og.png`, author: { '@type': 'Organization', name: H.name }, publisher: { '@type': 'Organization', name: H.name } }],
      body: `${pageTop(p, trail, t(b.title), t(b.desc))}<article class="wrap prose">${rich(b.body)}
<p class="note">${icon('steth')}<span><b>${T('यह सामान्य जानकारी है', 'This is general information')}</b>${T('अपनी सेहत के लिए डॉक्टर से मिलकर सलाह लें।', 'Please see a doctor for advice about your own health.')}${dp ? ` <a href="${rel(p, `${base}departments/${dp.slug}.html`)}">${T(`${t(dp.name)} विभाग देखें`, `See the ${t(dp.name)} department`)}</a>` : ''}</span></p>${cta3(p, false)}</article>` });
  }

  // ---- health hub, conditions, emergency guide, calculators ----
  {
    const p = base + 'health.html', trail = [[t(U.health)]];
    add('health.html', { title: T('सेहत की जानकारी: बीमारियाँ, इमरजेंसी और कैलकुलेटर | Noble Care Hospital, सीकर', 'Health Advice: Conditions, First Aid and Calculators | Noble Care Hospital, Sikar'), desc: T('घुटने का दर्द, कमर दर्द, पथरी, बवासीर, BP और लकवे की आसान जानकारी, इमरजेंसी गाइड, प्रसव की तारीख़ और BMI।', 'Simple advice on knee pain, back pain, gallstones, piles, blood pressure and stroke, plus first aid, due date and BMI.'),
      ld: [crumbLd([[t(U.health), 'health.html']])],
      body: `${pageTop(p, trail, t(U.health), T('तकलीफ़ समझें, सही समय पर दिखाएँ।', 'Understand the problem and see a doctor in time.'))}<section class="wrap sec" id="conditions">${searchBox(p)}<ul class="depts">${linkRow(p, 'emergency-guide.html', 'alert', U.guide, ['हार्ट अटैक, लकवा, साँप काटना और दुर्घटना', 'Heart attack, stroke, snake bite and accidents']).replace('class="dept"', 'class="dept em"')}${linkRow(p, 'tools.html', 'calc', U.tools, ['प्रसव की तारीख़, जाँच का कैलेंडर और BMI', 'Due date, check-up calendar and BMI'])}${M.conditions.map((c) => linkRow(p, `conditions/${c.slug}.html`, dept(c.dept).icon, c.name, c.line)).join('')}</ul></section>
<section class="band"><div class="wrap">${head(T('सेहत के लेख', 'Health articles'))}<div class="cards">${posts.map((b) => postCard(p, b).replace(/h2>/g, 'h3>').replace('<h2', '<h3')).join('')}</div></div></section>` });
  }
  for (const c of M.conditions) {
    const file = `conditions/${c.slug}.html`, p = base + file, dp = dept(c.dept), trail = [[t(U.health), 'health.html'], [t(c.name)]], docs = D.doctors.filter((x) => x.dept === c.dept);
    add(file, { title: T(`${t(c.name)}: लक्षण, देखभाल और इलाज | Noble Care Hospital, सीकर`, `${t(c.name)}: Symptoms, Care and Treatment | Noble Care Hospital, Sikar`), desc: `${t(c.line)}. ${T('Noble Care Hospital, सीकर', 'Noble Care Hospital, Sikar')}`,
      ld: [crumbLd(trail, p), { '@type': 'MedicalWebPage', name: t(c.name), description: t(c.line), url: canon(p), inLanguage: T('hi', 'en'), publisher: { '@id': `${H.site}/#hospital` } }],
      body: `${pageTop(p, trail, t(c.name), t(c.what), cta3(p, true))}
<section class="wrap sec two"><div><h2>${c.signsTitle ? t(c.signsTitle) : T('लक्षण', 'Symptoms')}</h2>${list(c.signs)}</div><div><p class="note em">${icon('alert')}<span><b>${T('तुरंत मदद लें', 'Get help at once')}</b>${esc(t(c.urgent))} <a href="${H.phoneLink}">${H.phone}</a></span></p></div>
<div><h2>${T('घर पर क्या करें', 'What you can do at home')}</h2>${list(c.care)}</div><div><h2>${T('डॉक्टर क्या करते हैं', 'What the doctor does')}</h2><p>${esc(t(c.doctor))}</p><p class="note">${icon('steth')}<span>${T('यह सामान्य जानकारी है, इलाज डॉक्टर की जाँच के बाद ही तय होता है।', 'This is general information. Treatment is decided only after a doctor examines you.')} <a href="${rel(p, `${base}departments/${dp.slug}.html`)}">${T(`${t(dp.name)} विभाग`, `${t(dp.name)} department`)}</a></span></p></div></section>
<section class="wrap sec tight">${head(T('किन्हें दिखाएँ', 'Whom to see'))}<div class="docs">${docs.map((x) => doctorCard(p, x)).join('')}</div></section>${booking(p, { dep: c.dept })}` });
  }
  {
    const p = base + 'emergency-guide.html', trail = [[t(U.health), 'health.html'], [t(U.guide)]];
    add('emergency-guide.html', { title: T('इमरजेंसी में पहले क्या करें: हार्ट अटैक, लकवा, साँप काटना | Noble Care Hospital, सीकर', 'First Aid: Heart Attack, Stroke, Snake Bite | Noble Care Hospital, Sikar'), desc: T('अस्पताल पहुँचने से पहले के ज़रूरी क़दम, आसान हिंदी में। इसे प्रिंट करके घर पर रखें।', 'Key steps before you reach the hospital, in simple words. Print it and keep it at home.'), ld: [crumbLd(trail, p)],
      body: `${pageTop(p, trail, t(U.guide), T('पहले मदद बुलाएँ, फिर ये क़दम करें।', 'Call for help first, then follow these steps.'), `<div class="cta"><a class="btn red" href="${H.phoneLink}">${icon('phone')}${T('अभी कॉल करें', 'Call now')}: ${H.phone}</a><button type="button" class="btn line" data-print>${icon('print')}${T('प्रिंट करें', 'Print')}</button></div><p class="hint">${T('सरकारी एम्बुलेंस: <a href="tel:108">108</a>। हर तरह की इमरजेंसी: <a href="tel:112">112</a>।', 'Government ambulance: <a href="tel:108">108</a>. Any emergency: <a href="tel:112">112</a>.')}</p>`)}
<section class="wrap sec"><div class="cards first-aid">${M.emergencies.map((x) => `<article class="card" id="${x.id}"><h2>${t(x.name)}</h2><p class="see">${t(x.see)}</p><ol class="steps">${x.steps.map((y) => `<li>${t(y)}</li>`).join('')}</ol></article>`).join('')}</div><p class="note">${icon('alert')}<span>${T('आने से पहले कॉल करके मरीज़ की हालत बता दें। अस्पताल बताएगा कि यहाँ लाएँ या सीधे किसी बड़े केंद्र ले जाएँ।', 'Call and describe the condition before you set out. The hospital will tell you whether to come here or go straight to a larger centre.')}</span></p></section>` });
  }
  {
    const p = base + 'tools.html', trail = [[t(U.health), 'health.html'], [t(U.tools)]];
    add('tools.html', { title: T('प्रसव की तारीख़, गर्भावस्था कैलेंडर और BMI कैलकुलेटर | Noble Care Hospital, सीकर', 'Due Date, Pregnancy Calendar and BMI Calculator | Noble Care Hospital, Sikar'), desc: T('आख़िरी माहवारी से प्रसव की संभावित तारीख़ और जाँच का कैलेंडर निकालें। अपना BMI जानें।', 'Work out the due date and check-up calendar from the last period, and find your BMI.'), ld: [crumbLd(trail, p)],
      body: `${pageTop(p, trail, t(U.tools), T('यहाँ भरी जानकारी आपके फ़ोन में ही रहती है, अस्पताल तक नहीं जाती।', 'What you type here stays on your phone and is not sent to the hospital.'))}
<section class="wrap sec two even"><div class="card" id="due"><h2>${T('प्रसव की संभावित तारीख़', 'Expected due date')}</h2><form class="calc" data-calc="due" data-plan="${esc(JSON.stringify(M.pregnancyPlan.map(([a, b, x]) => [a, b, t(x)])))}"><div class="f"><label for="lmp">${T('आख़िरी माहवारी का पहला दिन', 'First day of the last period')}</label><input id="lmp" type="date" required></div><button class="btn main">${T('तारीख़ देखें', 'Show date')}</button></form><div class="result" role="status"></div><p class="hint">${T('सही तारीख़ सोनोग्राफ़ी के बाद डॉक्टर बताते हैं। कुछ ही बच्चे ठीक इसी दिन होते हैं। भ्रूण के लिंग की जाँच करना या कराना क़ानूनन अपराध है।', 'Your doctor confirms the date after a scan. Few babies arrive exactly on the day. Finding out the sex of an unborn baby is a crime in India.')}</p></div>
<div class="card" id="bmi"><h2>${T('BMI: वज़न सही है या नहीं', 'BMI: is your weight right?')}</h2><form class="calc" data-calc="bmi"><div class="f"><label for="kg">${T('वज़न (किलो)', 'Weight (kg)')}</label><input id="kg" type="number" inputmode="decimal" min="25" max="250" step="0.1" required></div><div class="f pair"><label for="ft">${T('लंबाई (फ़ुट और इंच)', 'Height (feet and inches)')}</label><input id="ft" type="number" inputmode="numeric" min="4" max="7" required placeholder="${T('फ़ुट', 'ft')}"><input id="in" type="number" inputmode="numeric" min="0" max="11" placeholder="${T('इंच', 'in')}" aria-label="${T('इंच', 'Inches')}"></div><button class="btn main">${T('BMI देखें', 'Show BMI')}</button></form><div class="result" role="status"></div><p class="hint">${T('18 साल से ऊपर के लोगों के लिए। गर्भवती महिलाओं पर लागू नहीं।', 'For adults above 18. Does not apply in pregnancy.')}</p></div></section>` });
  }

  // ---- search, notices, about, booking status ----
  {
    const p = base + 'search.html';
    const index = [...C.departments.map((d) => [t(d.name), t(d.line), `departments/${d.slug}.html`, `${d.name.join(' ')} ${deptWords[d.slug] || ''}`]), ...D.doctors.map((d) => [t(d.name), t(d.speciality), `doctors/${d.slug}.html`, `${d.name.join(' ')} ${d.speciality.join(' ')} ${deptWords[d.dept]} doctor`]), ...M.conditions.map((c) => [t(c.name), t(c.line), `conditions/${c.slug}.html`, `${c.name.join(' ')} ${c.kw}`]), ...M.emergencies.map((x) => [t(x.name), t(U.guide), `emergency-guide.html#${x.id}`, `${x.name.join(' ')} ${x.kw}`]), ...posts.map((b) => [t(b.title), t(b.desc), `blog/${b.slug}.html`, `${b.title.join(' ')} ${b.tag.join(' ')}`]), ...C.schemes.map((s) => [t(s.name), T('दस्तावेज़ और मान्यता', 'Documents and cover'), 'schemes.html', `${s.name.join(' ')} ${s.full.join(' ')} yojana card cashless bima insurance`]),
      [t(U.tools), T('प्रसव की तारीख़ और BMI', 'Due date and BMI'), 'tools.html', 'due date delivery prasav bmi vajan calculator'], [t(U.pack), '', 'health-packages.html', 'package checkup janch price'], [t(U.contact), t(H.address), 'contact.html', 'address pata map rasta phone number'], [t(U.mine), T('बुकिंग की स्थिति देखें', 'Check a booking'), 'my-appointment.html', 'appointment booking status'], [t(U.notices), '', 'notices.html', 'camp naukri job notice'], ...C.faqs.flatMap((g) => g.items).map(([q]) => [t(q), t(U.faq), 'faq.html', q.join(' ')])];
    add('search.html', { title: T('खोजें | Noble Care Hospital, सीकर', 'Search | Noble Care Hospital, Sikar'), desc: T('बीमारी, डॉक्टर, विभाग या योजना खोजें।', 'Search conditions, doctors, departments and schemes.'), noindex: true,
      body: `${pageTop(p, [[t(U.search)]], T('क्या खोज रहे हैं?', 'What are you looking for?'))}<section class="wrap sec">${searchBox(p)}<p class="count" role="status"></p><ul class="depts" id="found" data-index="${esc(JSON.stringify(index))}"></ul><noscript><p>${T('खोज के लिए JavaScript चाहिए।', 'Search needs JavaScript.')} <a href="departments.html">${t(U.depts)}</a></p></noscript></section>` });
  }
  {
    const p = base + 'notices.html';
    add('notices.html', { title: T('सूचनाएँ, हेल्थ कैंप और नौकरी | Noble Care Hospital, सीकर', 'Notices, Health Camps and Jobs | Noble Care Hospital, Sikar'), desc: T('Noble Care Hospital, सीकर की ताज़ा सूचनाएँ, हेल्थ कैंप और नौकरी की जानकारी।', 'Latest notices, health camps and job openings at Noble Care Hospital, Sikar.'), ld: [crumbLd([[t(U.notices), 'notices.html']])],
      body: `${pageTop(p, [[t(U.notices)]], t(U.notices))}<section class="wrap sec"><div class="cards" data-live="items"></div><p class="lead" data-live="no-items">${T(`अभी कोई नई सूचना नहीं है। कैंप या नौकरी के बारे में ${tel} पर पूछें।`, `There are no new notices. Call ${tel} to ask about camps or jobs.`)}</p></section>` });
  }
  {
    const p = base + 'about.html';
    add('about.html', { title: T('अस्पताल का परिचय | Noble Care Hospital, सीकर', 'About Noble Care Hospital, Sikar'), desc: T('बस डिपो तिराहा, सीकर का Noble Care Hospital: विभाग, सुविधाएँ और डॉक्टर।', 'Noble Care Hospital at Bus Depot Tiraha, Sikar: departments, facilities and doctors.'), ld: [hospitalLd, crumbLd([[t(U.about), 'about.html']])],
      body: `${pageTop(p, [[t(U.about)]], t(U.about), T('Noble Care Hospital सीकर में बस डिपो तिराहा पर है। यहाँ पाँच विभागों के डॉक्टर मिलते हैं, और इमरजेंसी और एम्बुलेंस दिन-रात चालू रहती हैं।', 'Noble Care Hospital is at Bus Depot Tiraha in Sikar. Doctors from five departments see patients here, and the emergency department and ambulance run day and night.'), cta3(p, false))}
<div class="wrap"><ul class="facts" data-live="facts" hidden></ul></div>
<section class="wrap prose" data-live="message" hidden><h2>${T('निदेशक का संदेश', "Director's message")}</h2><blockquote></blockquote><p class="spec"></p></section>
<section class="wrap sec two"><div><h2>${t(U.depts)}</h2><ul class="ticks">${C.departments.slice(0, 5).map((d) => `<li>${icon('check')}<a href="${rel(p, `${base}departments/${d.slug}.html`)}">${t(d.name)}</a></li>`).join('')}</ul></div><div><h2>${T('सुविधाएँ', 'Facilities')}</h2><ul class="ticks">${C.departments.slice(5).map((d) => `<li>${icon('check')}<a href="${rel(p, `${base}departments/${d.slug}.html`)}">${t(d.name)}</a></li>`).join('')}</ul></div></section>
<section class="band"><div class="wrap">${head(T('हमारे डॉक्टर', 'Our doctors'))}<div class="docs">${D.doctors.map((d) => doctorCard(p, d)).join('')}</div></div></section>` });
  }
  {
    const p = base + 'my-appointment.html';
    add('my-appointment.html', { title: T('मेरा अपॉइंटमेंट | Noble Care Hospital, सीकर', 'My Appointment | Noble Care Hospital, Sikar'), desc: T('बुकिंग नंबर और मोबाइल नंबर से अपॉइंटमेंट की स्थिति देखें।', 'Check your appointment with the booking number and mobile number.'), noindex: true,
      body: `${pageTop(p, [[t(U.mine)]], t(U.mine), T('बुकिंग नंबर और वही मोबाइल नंबर लिखें जो फ़ॉर्म में दिया था।', 'Enter your booking number and the mobile number you gave in the form.'))}<section class="wrap sec narrow"><form class="calc check" novalidate><div class="f"><label for="ref">${T('बुकिंग नंबर', 'Booking number')}</label><input id="ref" name="ref" autocomplete="off" placeholder="NC-XXXXXX" maxlength="12"></div><div class="f"><label for="mob">${T('मोबाइल नंबर', 'Mobile number')}</label><input id="mob" name="phone" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="16"></div><button class="btn main">${T('स्थिति देखें', 'Check status')}</button></form><div class="result" role="status"></div><p class="hint">${T(`अपॉइंटमेंट बदलने या रद्द करने के लिए ${tel} पर कॉल करें या WhatsApp ${waL} पर लिखें।`, `To change or cancel, call ${tel} or message ${waL} on WhatsApp.`)}</p></section>` });
  }

  // ---- faq / contact / privacy ----
  add('faq.html', { title: T('सवाल-जवाब | Noble Care Hospital, सीकर', 'FAQ | Noble Care Hospital, Sikar'), desc: T('अपॉइंटमेंट, डॉक्टर, योजना, जाँच और इमरजेंसी से जुड़े आम सवालों के जवाब।', 'Answers to common questions on appointments, doctors, schemes, tests and emergencies.'),
    ld: [crumbLd([[t(U.faq), 'faq.html']]), { '@type': 'FAQPage', mainEntity: C.faqs.flatMap((g) => g.items).map(([q, a]) => ({ '@type': 'Question', name: t(q), acceptedAnswer: { '@type': 'Answer', text: plain(answer(a)) } })) }],
    body: `${pageTop(base + 'faq.html', [[t(U.faq)]], T('अक्सर पूछे जाने वाले सवाल', 'Frequently asked questions'), T('जवाब न मिले तो कॉल या WhatsApp करें।', 'If you do not find your answer, call or message us.'))}<section class="wrap sec narrow">${C.faqs.map((g) => `<h2>${t(g.title)}</h2>${g.items.map(([q, a]) => `<details><summary>${t(q)}</summary><p>${fill(answer(a))}</p></details>`).join('')}`).join('')}</section>` });
  add('contact.html', { title: T('संपर्क और रास्ता | Noble Care Hospital, बस डिपो तिराहा, सीकर', 'Contact and Directions | Noble Care Hospital, Sikar'), desc: T(`पता: बस डिपो तिराहा, सीकर। फ़ोन ${H.phone}, WhatsApp ${H.whatsapp}। नक्शा और अपॉइंटमेंट।`, `Bus Depot Tiraha, Sikar. Phone ${H.phone}, WhatsApp ${H.whatsapp}. Map and appointments.`), ld: [hospitalLd, crumbLd([[t(U.contact), 'contact.html']])],
    body: `${pageTop(base + 'contact.html', [[t(U.contact)]], T('संपर्क करें', 'Contact us'), t(H.address), cta3(base + 'contact.html', true))}${contactBlock(base + 'contact.html')}${booking(base + 'contact.html')}` });
  add('privacy.html', { title: `${t(U.privacy)} | Noble Care Hospital, ${T('सीकर', 'Sikar')}`, desc: T('यह वेबसाइट आपकी जानकारी कैसे इस्तेमाल करती है और चिकित्सा संबंधी सूचना।', 'How this website uses your information, and the medical disclaimer.'),
    body: `${pageTop(base + 'privacy.html', [[t(U.privacy)]], T('प्राइवेसी पॉलिसी और सूचना', 'Privacy policy and disclaimer'))}<article class="wrap prose">${rich(C.privacy)}</article>` });

  return pages;
}

// Remove pages of schemes that are no longer active, then build both languages.
for (const d of ['schemes', 'en/schemes']) fs.rmSync(path.join(out, d), { recursive: true, force: true });
const pages = [...site(0), ...site(1)];
const url = (p) => `${H.site}/${p.replace(/(^|\/)index\.html$/, '$1')}`;
fs.writeFileSync(path.join(out, 'sitemap.xml'), `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${pages.map((p) => `  <url><loc>${url(p)}</loc></url>`).join('\n')}\n</urlset>\n`);
fs.writeFileSync(path.join(out, 'robots.txt'), `User-agent: *\nAllow: /\nDisallow: /_build/\n\nSitemap: ${H.site}/sitemap.xml\n`);

// Names the booking API and staff panel need
fs.mkdirSync(path.join(out, 'api'), { recursive: true });
fs.writeFileSync(path.join(out, 'api/content.json'), JSON.stringify({ doctors: D.doctors.map((d) => ({ slug: d.slug, name: d.name, dept: d.dept, speciality: d.speciality })), depts: Object.fromEntries(C.departments.map((d) => [d.slug, d.name])), schemes: C.schemes.map((s) => ({ slug: s.slug, name: s.name, full: s.full, who: s.who, docs: s.docs })) }));
fs.writeFileSync(path.join(out, 'manifest.webmanifest'), JSON.stringify({ name: H.name, short_name: 'Noble Care', lang: 'hi', start_url: './', display: 'minimal-ui', background_color: '#F0FDFA', theme_color: '#0F766E', icons: [192, 512].map((n) => ({ src: `images/icon-${n}.png`, sizes: `${n}x${n}`, type: 'image/png' })) }));

const missing = [...['opd', 'established', 'beds', 'surgeries', 'googleRating', 'googleReviews'].filter((k) => H[k] == null), !D.activeSchemes.length && 'activeSchemes', !has('images/hero.jpg') && 'images/hero.jpg', !D.gallery.length && 'gallery', !D.reviews.length && 'reviews', !D.packages.length && 'packages',
  ...D.doctors.flatMap((d) => ['degree', 'reg', 'experience', 'opd'].filter((k) => !d[k]).map((k) => `${d.slug}.${k}`)), ...D.doctors.filter((d) => !has(`images/doctors/${d.slug}.jpg`)).map((d) => `images/doctors/${d.slug}.jpg`)].filter(Boolean);
console.log(`${pages.length} पेज बने।\nअभी बाकी (${missing.length}): ${missing.join(', ')}`);
