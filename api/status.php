<?php
// Patient checks a booking with its number AND the mobile it was made with.
declare(strict_types=1);
require __DIR__ . '/lib.php';
need_post();
if (!db()) json_out(['error' => 'off'], 503);
$refs = refs(str('ref', 20)); $phone = mobile(str('phone', 30));
// Booking numbers follow one another, so the mobile number is what must not be guessed
if (!allow('status|' . client(), 20, 3600) || !allow('status|' . $phone, 20, 3600)) json_out(['error' => 'busy'], 429);
$a = $refs && $phone !== '' ? q('SELECT ref,doctor,dept,date,slot,status FROM appts WHERE ref IN (?,?) AND phone=?', [$refs[0], $refs[1] ?? '', $phone])->fetch() : false;
if (!$a) json_out(['error' => 'none'], 404);
$d = any_doctor($a['doctor']);
json_out(['ref' => $a['ref'], 'status' => $a['status'], 'date' => $a['date'], 'slot' => $a['slot'], 'doctor' => $d ? $d['name'] : null, 'dept' => $a['dept'] ? [dept_name($a['dept']), dept_name($a['dept'], 1)] : null]);
