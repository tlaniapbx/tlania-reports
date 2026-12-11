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
/*
 * T5-02 (recorrido alpha.6, verificación VT5): Reportes › CDR mostraba el estado «CONGESTION» sin
 * traducir (una llamada a una extensión sin registrar), mientras que los demás estados salen en
 * español. El estado se traduce en la tabla (de la que sale también la exportación de DataTables) y
 * en el filtro de estado; los estados que ya se traducían no cambian.
 * Uso: php tests/cdr_congestion_i18n_test.php   (sale con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$mod = dirname(__DIR__).'/modules/cdrreport';
$arrLangModule = array();
include "$mod/lang/es.lang";
$arrLang = $arrLangModule;
function _tr($s) { global $arrLang; return isset($arrLang[$s]) ? $arrLang[$s] : $s; }

check('T5-02: es.lang translates CONGESTION', ($arrLangModule['CONGESTION'] ?? '') === 'CONGESTIONADO');
$en = (function ($f) { $arrLangModule = array(); include $f; return $arrLangModule; })("$mod/lang/en.lang");
check('T5-02: en.lang lists CONGESTION', ($en['CONGESTION'] ?? '') === 'CONGESTION');

// cdrreportEscape() y cdrreportFormatRows(): extraídas de index.php sin cargar el módulo
$php = file_get_contents("$mod/index.php");
foreach (array('cdrreportEscape', 'cdrreportFormatRows') as $fn) {
    $ok = (bool)preg_match('/\nfunction '.$fn.'\(.*?\n}\n/s', $php, $m);
    check("index.php defines $fn()", $ok);
    if ($ok) eval($m[0]);
}
if (function_exists('cdrreportFormatRows')) {
    $row = function ($disposition) {
        return array('2026-12-10 01:01:00', '7105', '7106', 'PJSIP/7105-1', '', $disposition, '1.1', '', 0,
            'PJSIP/7105-00000031', '', '', '', '', '', '', '', '');
    };
    $expect = array(
        'CONGESTION' => '<font color=red>CONGESTIONADO</font>',
        // los estados que ya se traducían conservan texto y color
        'ANSWERED'   => '<font color=green>CONTESTADO</font>',
        'NO ANSWER'  => '<font color=red>NO CONTESTADO</font>',
        'BUSY'       => '<font color=ambar>OCUPADO</font>',
        'FAILED'     => '<font color=red>FALLIDO</font>',
    );
    foreach ($expect as $disp => $cell) {
        $out = cdrreportFormatRows(array($row($disp)), 'on', FALSE);
        check("T5-02: the $disp status cell reads ".strip_tags($cell), ($out[0][7] ?? NULL) === $cell, $out[0][7] ?? 'no row');
    }
}

// el filtro de estado ofrece CONGESTION traducido, junto a los demás estados
$ok = (bool)preg_match('/"status"\s*=>\s*array\(.*?"INPUT_EXTRA_PARAM"\s*=>\s*array\((.*?\))\),/s', $php, $m);
check('index.php has the status filter options', $ok);
foreach (array('ALL', 'ANSWERED', 'BUSY', 'FAILED', 'NO ANSWER', 'CONGESTION') as $k) {
    check("T5-02: the status filter offers $k", $ok && preg_match('/"'.$k.'"\s*=>\s*_tr\("'.$k.'"\)/', $m[1]) === 1);
}

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
