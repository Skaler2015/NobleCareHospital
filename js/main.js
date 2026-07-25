/* Noble Care Hospital — site scripts
   Every block guards for missing elements so this file is safe
   to include on every page (home, blog, privacy). */

// ---------- Dark mode ----------
var themeToggle = document.getElementById('themeToggle');
if (themeToggle) {
  var applyThemeIcon = function () {
    themeToggle.textContent =
      document.documentElement.getAttribute('data-theme') === 'dark' ? '☀️' : '🌙';
  };
  applyThemeIcon();
  themeToggle.addEventListener('click', function () {
    var root = document.documentElement;
    var next = root.getAttribute('data-theme') === 'dark' ? '' : 'dark';
    if (next) { root.setAttribute('data-theme', next); } else { root.removeAttribute('data-theme'); }
    localStorage.setItem('nch-theme', next);
    applyThemeIcon();
  });
}

// ---------- Header scroll state + progress bar + hero parallax ----------
var header = document.getElementById('siteHeader');
var scrollProgress = document.getElementById('scrollProgress');
var parallaxEls = document.querySelectorAll('[data-parallax]');
var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

var onScroll = function () {
  var y = window.scrollY;
  if (header) header.classList.toggle('scrolled', y > 10);
  if (scrollProgress) {
    var max = document.documentElement.scrollHeight - window.innerHeight;
    scrollProgress.style.width = (max > 0 ? (y / max) * 100 : 0) + '%';
  }
  if (!reduceMotion) {
    parallaxEls.forEach(function (el) {
      el.style.transform = 'translateY(' + y * parseFloat(el.getAttribute('data-parallax')) + 'px)';
    });
  }
};
window.addEventListener('scroll', onScroll, { passive: true });
onScroll();

// ---------- Mobile drawer menu ----------
var navToggle = document.getElementById('navToggle');
var navClose = document.getElementById('navClose');
var drawerOverlay = document.getElementById('drawerOverlay');
var nav = document.getElementById('nav');
if (navToggle && nav) {
  var setDrawer = function (open) {
    nav.classList.toggle('open', open);
    if (drawerOverlay) drawerOverlay.classList.toggle('show', open);
  };
  navToggle.addEventListener('click', function () { setDrawer(!nav.classList.contains('open')); });
  if (navClose) navClose.addEventListener('click', function () { setDrawer(false); });
  if (drawerOverlay) drawerOverlay.addEventListener('click', function () { setDrawer(false); });
  nav.addEventListener('click', function (e) {
    if (e.target.tagName === 'A') setDrawer(false);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') setDrawer(false);
  });
}

// ---------- Animated counters ----------
var counters = document.querySelectorAll('.counter');
if (counters.length && 'IntersectionObserver' in window) {
  var animateCounter = function (el) {
    var target = parseInt(el.getAttribute('data-target'), 10);
    var duration = 1600;
    var start = null;
    var step = function (ts) {
      if (!start) start = ts;
      var progress = Math.min((ts - start) / duration, 1);
      var eased = 1 - Math.pow(1 - progress, 3);
      el.textContent = Math.floor(eased * target).toLocaleString('en-IN');
      if (progress < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  };
  var counterObserver = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting) {
        animateCounter(entry.target);
        counterObserver.unobserve(entry.target);
      }
    });
  }, { threshold: 0.4 });
  counters.forEach(function (c) { counterObserver.observe(c); });
} else {
  counters.forEach(function (c) {
    c.textContent = parseInt(c.getAttribute('data-target'), 10).toLocaleString('en-IN');
  });
}

// ---------- Scroll reveal ----------
var reveals = document.querySelectorAll('.reveal');
if (reveals.length && 'IntersectionObserver' in window) {
  var revealObserver = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting) {
        entry.target.classList.add('visible');
        revealObserver.unobserve(entry.target);
      }
    });
  }, { threshold: 0.12 });
  reveals.forEach(function (r) { revealObserver.observe(r); });
} else {
  reveals.forEach(function (r) { r.classList.add('visible'); });
}

// ---------- Doctor search + department filter ----------
var doctorSearch = document.getElementById('doctorSearch');
var doctorFilters = document.getElementById('doctorFilters');
var doctorGrid = document.getElementById('doctorGrid');
if (doctorGrid) {
  var activeDept = 'all';
  var applyDoctorFilter = function () {
    var q = doctorSearch ? doctorSearch.value.trim().toLowerCase() : '';
    doctorGrid.querySelectorAll('.doctor-card').forEach(function (card) {
      var deptOk = activeDept === 'all' || card.getAttribute('data-dept') === activeDept;
      var nameOk = !q || card.getAttribute('data-name').indexOf(q) !== -1;
      card.style.display = deptOk && nameOk ? '' : 'none';
    });
  };
  if (doctorFilters) {
    doctorFilters.addEventListener('click', function (e) {
      var btn = e.target.closest('.filter-btn');
      if (!btn) return;
      doctorFilters.querySelectorAll('.filter-btn').forEach(function (b) { b.classList.remove('active'); });
      btn.classList.add('active');
      activeDept = btn.getAttribute('data-filter');
      applyDoctorFilter();
    });
  }
  if (doctorSearch) doctorSearch.addEventListener('input', applyDoctorFilter);
}

// ---------- Gallery filter + lightbox ----------
var galleryFilters = document.getElementById('galleryFilters');
var galleryGrid = document.getElementById('galleryGrid');
if (galleryFilters && galleryGrid) {
  galleryFilters.addEventListener('click', function (e) {
    var btn = e.target.closest('.filter-btn');
    if (!btn) return;
    galleryFilters.querySelectorAll('.filter-btn').forEach(function (b) { b.classList.remove('active'); });
    btn.classList.add('active');
    var cat = btn.getAttribute('data-filter');
    galleryGrid.querySelectorAll('.gallery-tile').forEach(function (tile) {
      tile.style.display = (cat === 'all' || tile.getAttribute('data-cat') === cat) ? '' : 'none';
    });
  });
}

var lightbox = document.getElementById('lightbox');
if (lightbox && galleryGrid) {
  var lightboxIcon = document.getElementById('lightboxIcon');
  var lightboxTitle = document.getElementById('lightboxTitle');
  galleryGrid.addEventListener('click', function (e) {
    var tile = e.target.closest('.gallery-tile');
    if (!tile) return;
    lightboxIcon.textContent = tile.querySelector('span').textContent;
    lightboxTitle.textContent = tile.getAttribute('data-title');
    lightbox.classList.add('open');
  });
  var closeLightbox = function () { lightbox.classList.remove('open'); };
  document.getElementById('lightboxClose').addEventListener('click', closeLightbox);
  lightbox.addEventListener('click', function (e) { if (e.target === lightbox) closeLightbox(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeLightbox(); });
}

// ---------- Back to top ----------
var backTop = document.getElementById('backTop');
if (backTop) {
  window.addEventListener('scroll', function () {
    backTop.classList.toggle('show', window.scrollY > 500);
  }, { passive: true });
  backTop.addEventListener('click', function () {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
}

// ---------- Appointment form (email handoff) ----------
// Opens the visitor's email app with the filled details addressed to the
// hospital. Change HOSPITAL_EMAIL to update the recipient.
var HOSPITAL_EMAIL = 'noblesikar@gmail.com';
var appointmentForm = document.getElementById('appointmentForm');
if (appointmentForm) {
  appointmentForm.addEventListener('submit', function (e) {
    e.preventDefault();
    var f = e.target;
    var body =
      'Appointment Request - Noble Care Hospital\n' +
      'Name: ' + f.name.value + '\n' +
      'Phone: ' + f.phone.value + '\n' +
      'Department: ' + f.department.value + '\n' +
      (f.date.value ? 'Preferred Date: ' + f.date.value + '\n' : '') +
      (f.message.value ? 'Message: ' + f.message.value : '');

    document.getElementById('formStatus').textContent =
      'Opening your email app… if it does not open, please call us at 01572-271272.';
    window.location.href = 'mailto:' + HOSPITAL_EMAIL +
      '?subject=' + encodeURIComponent('Appointment Request — ' + f.name.value) +
      '&body=' + encodeURIComponent(body);
    f.reset();
  });
}

// ---------- Footer year ----------
var yearEl = document.getElementById('year');
if (yearEl) yearEl.textContent = new Date().getFullYear();
