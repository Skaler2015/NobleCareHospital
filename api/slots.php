<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
$slug = (string)($_GET['doctor'] ?? ''); $date = (string)($_GET['date'] ?? '');
if (!booking_on() || !doctor($slug) || !is_date($date) || $date < date('Y-m-d') || $date > date('Y-m-d', strtotime('+60 days'))) json_out(['state' => 'unknown', 'slots' => []]);
json_out(slots($slug, $date));
