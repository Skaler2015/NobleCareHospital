(function () {
  'use strict';
  document.addEventListener('submit', function (e) {
    var q = e.target.dataset.confirm;
    if (q && !window.confirm(q)) e.preventDefault();
  });
  // Keep the list of new bookings fresh while nobody is typing
  if (document.querySelector('[data-refresh]')) setInterval(function () {
    var a = document.activeElement;
    if (!document.hidden && !(a && /INPUT|SELECT|TEXTAREA/.test(a.tagName))) location.reload();
  }, 60000);
})();
