<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/* asterisk_log: constructor de LogParser_Full, dateformat de Asterisk 24 con
 * milisegundos, *.gz rotados omitidos, alternativa full/messages, escape de
 * líneas de log y del término de búsqueda. Ejecutar: php tests/asterisk_log_parser_test.php */
error_reporting(E_ALL);
$root = getenv('REPORTS_REPO') ? getenv('REPORTS_REPO') : dirname(__DIR__);
$GLOBALS['php_notices'] = array();
set_error_handler(function ($no, $str, $file, $line) {
    $GLOBALS['php_notices'][] = "$str at ".basename($file).":$line";
    return TRUE;
});
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}

$tmp = getenv('REPORTS_SCRATCH') ? getenv('REPORTS_SCRATCH') : sys_get_temp_dir();
$dir = $tmp.'/reports_logs_'.getmypid();
@mkdir($dir, 0700, TRUE);
$dir2 = $dir.'/only_messages';
@mkdir($dir2, 0700, TRUE);

// Archivo activo: Asterisk 24 con dateformat=%F %T.%3q, mensaje multilínea
file_put_contents("$dir/full",
    "[2026-11-15 10:00:00.123] VERBOSE[101][C-00000001] pbx.c: Executing [s@macro-dial-one:1] Gosub(\"PJSIP/1001-00000001\")\n".
    "[2026-11-15 10:00:01.456] NOTICE[102]: res_pjsip/pjsip_distributor.c:676 log_failed_request: Request 'INVITE' from '\"<script>alert(1)</script>\" <sip:1001@10.0.0.1>' failed\n".
    "  continuation <b>line</b>\n".
    "[2026-11-16 08:00:00.000] WARNING[103] chan_pjsip.c: User-Agent <img src=x onerror=alert(2)>\n");
touch("$dir/full", time());
// Archivo rotado, dateformat por defecto
file_put_contents("$dir/full.1", "[Nov 14 09:00:00] VERBOSE[100] asterisk.c: Asterisk started\n");
touch("$dir/full.1", time() - 86400);
// La rotación comprimida debe omitirse (su fecha es única)
file_put_contents("$dir/full.2.gz", gzencode("[2026-01-01 00:00:00] VERBOSE[1] old.c: compressed\n"));
touch("$dir/full.2.gz", time() - 2 * 86400);
// Un archivo no relacionado con el mismo prefijo debe ignorarse
file_put_contents("$dir/full_backup", "[2025-05-05 05:05:05] VERBOSE[1] x.c: unrelated\n");
// alternativa al archivo messages
file_put_contents("$dir2/messages.log", "[2026-11-15 11:00:00.000] NOTICE[5] res_pjsip.c: only messages\n");

$module_name = 'asterisk_log';
chdir($root);
require_once "$root/modules/asterisk_log/libs/LogParser_Full.class.php";
require_once "$root/modules/asterisk_log/libs/paloSantoAsteriskLogs.class.php";

$p = new LogParser_Full($dir, 'full');
$fechas = $p->listarFechas();
$year = date('Y');
check(in_array('2026-11-15', $fechas), 'constructor indexes the live file (ms dateformat): '.implode(',', $fechas));
check(in_array('2026-11-16', $fechas), 'second date of the live file indexed');
check(in_array("$year-11-14", $fechas), 'rotated full.1 with default dateformat indexed');
check(!in_array('2026-01-01', $fechas), 'rotated full.2.gz skipped');
check(!in_array('2025-05-05', $fechas), 'unrelated full_backup ignored');
check($fechas === array_values(array_unique($fechas)) && $fechas == array("$year-11-14", '2026-11-15', '2026-11-16'),
    'dates listed oldest first');

check(method_exists('LogParser_Full', 'listarArchivosLog')
    && LogParser_Full::listarArchivosLog($dir, '../'.basename($dir).'/full') === array()
    && LogParser_Full::listarArchivosLog($dir, '/etc/passwd') === array(),
    'log names with path components are rejected');

$p2 = new LogParser_Full($dir2, array('full', 'messages'));
check($p2->listarFechas() == array('2026-11-15'), 'falls back to messages.log when full is absent');
check(method_exists($p2, 'nombreLog') && $p2->nombreLog() === 'messages', 'reports the log name used');

// Lectura y escape
$pLogs = new paloSantoAsteriskLogs($dir, array('full', 'messages'));
$lineas = $pLogs->ObtainAsteriskLogs(100000, 0, '2026-11-15', '<script>');
check(count($lineas) == 2, 'two messages on 2026-11-15 (continuation joined)');
$all = '';
foreach ($lineas as $l) $all .= $l['fecha'].'|'.$l['tipo'].'|'.$l['origen'].'|'.$l['linea']."\n";
check(strpos($all, '<script>') === FALSE && strpos($all, '<b>') === FALSE, 'log lines are HTML-escaped');
check(strpos($all, '<span style="background:#ffff00; color:#000;">&lt;script&gt;</span>') !== FALSE,
    'search term is escaped and highlighted');
check(isset($lineas[0]) && $lineas[0]['fecha'] == '2026-11-15 10:00:00.123' && $lineas[0]['origen'] == 'pbx.c:',
    'ms timestamp and source parsed');
check(isset($lineas[1]) && strpos($lineas[1]['linea'], 'continuation') !== FALSE, 'continuation line kept');

$l2 = $pLogs->ObtainAsteriskLogs(100000, 0, '2026-11-16', '"><img src=x>');
check(isset($l2[0]) && strpos($l2[0]['linea'], '<img') === FALSE, 'User-Agent markup escaped');
$hl = $pLogs->ObtainAsteriskLogs(100000, 0, '2026-11-15', '</span><script>x</script>');
$s = '';
foreach ($hl as $l) $s .= $l['linea'];
check(strpos($s, '<script>') === FALSE, 'markup in the search term is never injected');

// Los desplazamientos fuera de rango y las fechas desconocidas son seguros
check($pLogs->ObtainAsteriskLogs(1000, 99999999, '2026-11-15') === array(), 'offset beyond the data returns nothing');
check($pLogs->ObtainAsteriskLogs(1000, 0, '1999-01-01') === array(), 'unknown date returns nothing');
$p->posicionarMensaje('2026-11-15', 0);
$pos = $p->buscarTextoMensaje('Request');
check(is_array($pos) && $pos[1] > 0, 'search finds the second message');

check(count($GLOBALS['php_notices']) == 0, 'no PHP notices/warnings ('.implode('; ', $GLOBALS['php_notices']).')');

foreach (array("$dir2/messages.log", "$dir/full", "$dir/full.1", "$dir/full.2.gz", "$dir/full_backup") as $f) @unlink($f);
@rmdir($dir2);
@rmdir($dir);
echo ($fails == 0) ? "ALL PASS\n" : "$fails FAILED\n";
exit($fails == 0 ? 0 : 1);
