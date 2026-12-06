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
 * La línea «Filtro aplicado» del Reporte CDR mostraba las fechas en inglés o en formato ISO
 * («04 Dec 2026», «2026-12-04 00:00:00»). Debe mostrarlas con el mes abreviado en español
 * («04 dic 2026»), traducido por el catálogo de idioma (sin depender del locale de PHP) y escapado.
 * Uso: php tests/cdr_filter_date_i18n_test.php
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$mod = dirname(__DIR__).'/modules/cdrreport';
$php = file_get_contents("$mod/index.php");
include "$mod/lang/es.lang";
$arrLang = $arrLangModule;
function _tr($s) { global $arrLang; return isset($arrLang[$s]) ? $arrLang[$s] : $s; }

// es.lang traduce los doce meses abreviados
$months = array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec');
$got = array();
foreach ($months as $m) $got[] = $arrLangModule[$m] ?? '?';
$got = implode(',', $got);
check('es.lang translates the month abbreviations', $got === 'ene,feb,mar,abr,may,jun,jul,ago,sep,oct,nov,dic', $got);

// cdrreportFilterDate(): extraída de index.php sin cargar el módulo
$ok = (bool)preg_match('/\nfunction cdrreportFilterDate\(.*?\n}\n/s', $php, $m);
check('index.php defines cdrreportFilterDate()', $ok);
if ($ok) {
    eval($m[0]);
    $cases = array('04 Dec 2026' => '04 dic 2026', '1 Jan 2026' => '01 ene 2026', '15 May 2026' => '15 may 2026',
                   '2026-08-03 00:00:00' => '03 ago 2026', ' ' => '', '<b>' => '&lt;b&gt;');
    foreach ($cases as $in => $want) {
        $out = cdrreportFilterDate($in);
        check("cdrreportFilterDate('$in') = '$want'", $out === $want, $out);
    }
}

// La línea del filtro usa la función con la fecha que eligió el usuario, no la ISO de la consulta
check('filter line formats the start date with cdrreportFilterDate()',
    (bool)preg_match('/_tr\("Start Date"\)\." = "\.cdrreportFilterDate\(\$url\[\'date_start\'\]\)/', $php));
check('filter line formats the end date with cdrreportFilterDate()',
    (bool)preg_match('/_tr\("End Date"\)\." = "\.\s*cdrreportFilterDate\(\$url\[\'date_end\'\]\)/', $php));

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
