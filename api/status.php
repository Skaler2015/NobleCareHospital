<?php
// Patient checks a booking with its number AND the mobile it was made with.
declare(strict_types=1);
require __DIR__ . '/lib.php';
need_post();
if (!db()) json_out(['error' => 'off'], 503);
$ref = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', str('ref', 20)));
$ref = 'NC-' . (strlen($ref) === 8 && str_starts_with($ref, 'NC') ? substr($ref, 2) : $ref);
if (!allow('status|' . client(), 20, 3600) || !allow('status|' . $ref, 20, 3600)) json_out(['error' => 'busy'], 429);
$a = q('SELECT ref,doctor,dept,date,slot,status FROM appts WHERE ref=? AND phone=?', [$ref, mobile(str('phone', 30))])->fetch();
if (!$a) json_out(['error' => 'none'], 404);
$d = doctor($a['doctor']);
json_out(['ref' => $a['ref'], 'status' => $a['status'], 'date' => $a['date'], 'slot' => $a['slot'], 'doctor' => $d ? $d['name'] : null, 'dept' => $a['dept'] ? [dept_name($a['dept']), dept_name($a['dept'], 1)] : null]);
