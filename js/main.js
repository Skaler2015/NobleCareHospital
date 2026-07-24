// Mobile menu toggle
var navToggle = document.getElementById('navToggle');
var nav = document.getElementById('nav');

navToggle.addEventListener('click', function () {
  nav.classList.toggle('open');
});

nav.addEventListener('click', function (e) {
  if (e.target.tagName === 'A') nav.classList.remove('open');
});

// Appointment form — opens the visitor's email app with the filled details
// addressed to the hospital. Change HOSPITAL_EMAIL to update the recipient.
var HOSPITAL_EMAIL = 'noblesikar@gmail.com';

document.getElementById('appointmentForm').addEventListener('submit', function (e) {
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

// Footer year
document.getElementById('year').textContent = new Date().getFullYear();
