/* Runs before the page is drawn, so a dark panel does not flash white */
try { if (localStorage.getItem('nch-theme') === 'dark') document.documentElement.dataset.theme = 'dark'; } catch (e) { /* private mode */ }
