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
 * REGRESIÓN-1: la línea «Filtro aplicado» de Resumen (summary_by_extension) y de Reporte de Facturación
 * (billing_report) mostraba el mes en inglés («04 Dec 2026») aunque el selector ya dice «04 dic 2026».
 * Igual que en el Reporte CDR (cdrreportFilterDate), el mes se traduce con el catálogo del módulo,
 * sin depender del locale de PHP, y la salida va escapada.
 * Uso: php tests/report_filter_date_i18n_test.php
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$arrLang = array();
function _tr($s) { global $arrLang; return isset($arrLang[$s]) ? $arrLang[$s] : $s; }

$months = array('Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec');
$modules = array(
    'summary_by_extension' => array('summaryByExtensionFilterDate', '\$date_from', '\$date_to'),
    'billing_report'       => array('billingReportFilterDate', "\\\$_POST\\['date_start'\\]", "\\\$_POST\\['date_end'\\]"),
);
foreach ($modules as $module => $spec) {
    list($fn, $startVar, $endVar) = $spec;
    $dir = dirname(__DIR__)."/modules/$module";
    $php = file_get_contents("$dir/index.php");
    $arrLangModule = array();
    include "$dir/lang/es.lang";
    $arrLang = $arrLangModule;

    $got = array();
    foreach ($months as $m) $got[] = $arrLangModule[$m] ?? '?';
    $got = implode(',', $got);
    check("$module: es.lang translates the month abbreviations",
        $got === 'ene,feb,mar,abr,may,jun,jul,ago,sep,oct,nov,dic', $got);

    $ok = (bool)preg_match('/\nfunction '.$fn.'\(.*?\n}\n/s', $php, $m);
    check("$module: index.php defines $fn()", $ok);
    if ($ok) {
        eval($m[0]);
        $cases = array('04 Dec 2026' => '04 dic 2026', '1 Jan 2026' => '01 ene 2026', '15 May 2026' => '15 may 2026',
                       '04 dic 2026' => '04 dic 2026', ' ' => '', '<b>' => '&lt;b&gt;');
        foreach ($cases as $in => $want) {
            $out = $fn($in);
            check("$module: $fn('$in') = '$want'", $out === $want, $out);
        }
    }

    check("$module: the applied-filter line formats the start date with $fn()",
        (bool)preg_match('/_tr\("Start Date"\)\." = "\.\s*'.$fn.'\('.$startVar.'\)/', $php));
    check("$module: the applied-filter line formats the end date with $fn()",
        (bool)preg_match('/_tr\("End Date"\)\." = "\.\s*'.$fn.'\('.$endVar.'\)/', $php));
}

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
