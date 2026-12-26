<?php
// Fixed address for the printed QR poster; the real link is set in the panel.
declare(strict_types=1);
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
header('Location: ' . ((db() ? setting('review_url') : '') ?: 'https://www.google.com/search?q=Noble+Care+Hospital+Sikar+reviews'), true, 302);
