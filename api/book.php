<?php
declare(strict_types=1);
require __DIR__ . '/lib.php';
need_post();
if (!booking_on()) json_out(['error' => 'off'], 503);
if (str('website') !== '') json_out(['ref' => 'NCH-000']); // hidden field: only bots fill it
$a = ['name' => str('name', 80), 'phone' => mobile(str('phone', 30)), 'dept' => str('dept', 60), 'doctor' => str('doctor', 60), 'date' => str('date', 10), 'slot' => str('slot', 5), 'note' => str('note', 400), 'lang' => str('lang', 2) === 'en' ? 'en' : 'hi'];
if (mb_strlen($a['name']) < 2) json_out(['error' => 'name'], 422);
if ($a['phone'] === '') json_out(['error' => 'phone'], 422);
if ($a['date'] !== '' && (!is_date($a['date']) || $a['date'] < date('Y-m-d') || $a['date'] > date('Y-m-d', strtotime('+60 days')))) json_out(['error' => 'date'], 422);
if (str('consent') !== '1') json_out(['error' => 'consent'], 422);
$d = doctor($a['doctor']);
if ($d) $a['dept'] = booked_dept($d, $a['dept']); else $a['doctor'] = '';
if (dept_name($a['dept']) === '') $a['dept'] = '';
if (!allow('book|' . client(), 10, 3600) || !allow('book-day', 400, 86400)) json_out(['error' => 'busy'], 429);
if ((int)q("SELECT COUNT(*) FROM appts WHERE phone=? AND created>=? AND status IN ('new','confirmed')", [$a['phone'], date('Y-m-d H:i:s', time() - 86400)])->fetchColumn() >= 4) json_out(['error' => 'many'], 429);
if (str('mode') === 'video' && setting('video') === '1') $a['note'] = trim('[वीडियो परामर्श] ' . $a['note']);
purge();
$r = book($a);
if (isset($r['error'])) json_out($r, 409);
json_then($r);
$a = ['ref' => $r['ref'], 'slot' => $r['slot'], 'status' => $r['status']] + $a;
try { notify($r['ref'], $a); wa_hospital($a); if (wa_on() && doctor_wa($a['doctor']) !== '') wa_doctor($a); }
catch (Throwable $e) { error_log('nch: message for ' . $r['ref'] . ': ' . $e->getMessage()); }
