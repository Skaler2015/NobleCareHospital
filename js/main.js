// Mobile menu toggle
var navToggle = document.getElementById('navToggle');
var nav = document.getElementById('nav');

navToggle.addEventListener('click', function () {
  nav.classList.toggle('open');
});

nav.addEventListener('click', function (e) {
  if (e.target.tagName === 'A') nav.classList.remove('open');
});

// Appointment form — opens WhatsApp with the filled details.
// Change this number to the hospital's WhatsApp number (country code, no + or spaces).
var WHATSAPP_NUMBER = '911234567890';

document.getElementById('appointmentForm').addEventListener('submit', function (e) {
  e.preventDefault();
  var f = e.target;
  var msg =
    'Appointment Request — Noble Care Hospital%0A' +
    'Name: ' + encodeURIComponent(f.name.value) + '%0A' +
    'Phone: ' + encodeURIComponent(f.phone.value) + '%0A' +
    'Department: ' + encodeURIComponent(f.department.value) + '%0A' +
    (f.date.value ? 'Preferred Date: ' + encodeURIComponent(f.date.value) + '%0A' : '') +
    (f.message.value ? 'Message: ' + encodeURIComponent(f.message.value) : '');

  document.getElementById('formStatus').textContent =
    'Opening WhatsApp… if it does not open, please call us directly.';
  window.open('https://wa.me/' + WHATSAPP_NUMBER + '?text=' + msg, '_blank');
  f.reset();
});

// Footer year
document.getElementById('year').textContent = new Date().getFullYear();
