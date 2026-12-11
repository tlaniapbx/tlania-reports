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
 * Fallas del recorrido alpha.6 (grupo C) que viven en este repositorio:
 *   C-08  Reporte CDR: el botón «+» del detalle se encima con la fecha y el menú de columnas sale azul.
 *   C-09  Fechas invertidas sin aviso en CDR, Resumen, Llamadas Perdidas, Reporte de Facturación y
 *         Distribución de Destinos.
 *   C-10  «extensi?n»: catálogo de Resumen en ISO-8859-1 (todo catálogo y texto del repositorio en UTF-8).
 *   C-11  Llamadas Perdidas: «FAILED» sin traducir, mes en inglés en la fecha, «dia(s)» sin acento.
 *   C-12  Logs de Asterisk: escribir un número de página y pulsar Enter no navega.
 *   C-15  Facturación: avisos con nombres de campo en dos idiomas, aviso de importación, «Default» en el
 *         detalle de la tarifa y número de llamadas con decimales.
 * Uso: php tests/alpha6_walkthrough_c_test.php   (sale con 1 ante cualquier FAIL)
 */
error_reporting(E_ALL);
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$arrLang = array();
function _tr($s) { global $arrLang; return isset($arrLang[$s]) ? $arrLang[$s] : $s; }

$root = dirname(__DIR__);

function lang_es($module)
{
    global $root;
    $arrLangModule = array();
    include "$root/modules/$module/lang/es.lang";
    return $arrLangModule;
}

/* Extrae y define una función de nivel superior de un archivo PHP del módulo */
function load_function($file, $fn)
{
    $php = file_get_contents($file);
    if (!preg_match('/\nfunction '.$fn.'\(.*?\n}\n/s', $php, $m)) return FALSE;
    if (!function_exists($fn)) eval($m[0]);
    return TRUE;
}

// ---------------------------------------------------------------- C-10: UTF-8 en todo el repositorio
$bad = array();
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/modules", FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (!preg_match('/\.(lang|php|tpl|js|css|hlp|html|conf|xml|json|txt)$/', $f->getFilename())) continue;
    if (!mb_check_encoding(file_get_contents($f->getPathname()), 'UTF-8')) $bad[] = substr($f->getPathname(), strlen($root) + 1);
}
check('C-10: every text file under modules/ is valid UTF-8', count($bad) == 0, implode(', ', $bad));
$es = lang_es('summary_by_extension');
check('C-10: summary_by_extension Top 10 titles read «extensión»',
    ($es['Top 10 (Outgoing) ext'] ?? '') === 'Top 10 (salientes) extensión'
    && ($es['Top 10 (Incoming) ext'] ?? '') === 'Top 10 (entrantes) extensión');

// ---------------------------------------------------------------- C-09: rango de fechas invertido
$KEY = 'Start date cannot be later than end date';
$MSG = 'La fecha de inicio no puede ser posterior a la fecha de fin.';
$modules = array(
    // módulo => array(función, fechas válidas de ejemplo en el formato que recibe la función)
    'cdrreport'            => array('cdrreportDateRangeError',          '2026-12-07 00:00:00', '2026-12-09 23:59:59'),
    'summary_by_extension' => array('summaryByExtensionDateRangeError', '2026-12-07 00:00:00', '2026-12-09 23:59:59'),
    'missed_calls'         => array('missedCallsDateRangeError',        '2026-12-07 00:00:00', '2026-12-09 23:59:59'),
    'billing_report'       => array('billingReportDateRangeError',      '2026-12-07', '2026-12-09'),
    'dest_distribution'    => array('destDistributionDateRangeError',   '2026-12-07 00:00:00', '2026-12-09 23:59:59'),
);
foreach ($modules as $module => $spec) {
    list($fn, $a, $b) = $spec;
    $file = "$root/modules/$module/index.php";
    $arrLang = lang_es($module);
    check("C-09: $module: es.lang translates the inverted-range notice", ($arrLang[$KEY] ?? '') === $MSG, $arrLang[$KEY] ?? '(missing)');
    $ok = load_function($file, $fn);
    check("C-09: $module: index.php defines $fn()", $ok);
    if (!$ok) continue;
    check("C-09: $module: start after end gives the Spanish notice", $fn($b, $a) === $MSG, var_export($fn($b, $a), TRUE));
    check("C-09: $module: a valid range gives no notice", $fn($a, $b) === '');
    check("C-09: $module: the same day gives no notice", $fn($a, $a) === '');
    check("C-09: $module: unreadable dates give no notice", $fn('', 'x') === '');
    $php = file_get_contents($file);
    check("C-09: $module: the page shows $fn() as mb_message",
        (bool)preg_match('/=\s*'.$fn.'\([^;]*\);[\s\S]{0,400}?[\'"]mb_message[\'"]/', $php));
}
// cdrreport: el aviso existente al borrar con fechas invertidas no decía «final» dos veces
$arrLang = lang_es('cdrreport');
check('C-09: cdrreport: delete notice names start and end dates correctly',
    ($arrLang['Please End Date must be greater than Start Date'] ?? '') === 'La fecha de fin debe ser posterior a la fecha de inicio.');

// ---------------------------------------------------------------- C-11: Llamadas Perdidas
$es = lang_es('missed_calls');
check('C-11: missed_calls: «día(s)» with accent', ($es['day(s)'] ?? '') === 'día(s)', $es['day(s)'] ?? '');
check('C-11: missed_calls: «mes(es)»', ($es['month(s)'] ?? '') === 'mes(es)', $es['month(s)'] ?? '');
check('C-11: missed_calls: FAILED is translated', ($es['FAILED'] ?? '') === 'FALLIDA', $es['FAILED'] ?? '');
check('C-11: missed_calls: CONGESTION is translated', ($es['CONGESTION'] ?? '') === 'CONGESTIONADA', $es['CONGESTION'] ?? '');

class FakeMissedDB {
    var $errMsg = '';
    var $rows = array();
    function fetchTable($sql, $assoc = FALSE, $param = array()) { return $this->rows; }
    function getFirstRowQuery($sql, $assoc = FALSE, $param = array()) { return array(0); }
}
require_once "$root/modules/missed_calls/libs/paloSantoMissedCalls.class.php";
$arrLang = $es;
$fakeDb = new FakeMissedDB();
$pMC = new paloSantoMissedCalls($fakeDb);
$rows = array(
    array('calldate' => '2026-12-09 10:05:00', 'src' => '7201', 'dst' => '7202', 'lastapp' => 'DIAL',
        'lastdata' => '', 'billsec' => 0, 'disposition' => 'FAILED', 'dstchannel' => '', 'maxcalldate' => NULL),
);
$report = $pMC->showDataReport($rows);
check('C-11: missed_calls: the date column has no English month name',
    isset($report[0][0]) && $report[0][0] === '2026-12-09 10:05:00', $report[0][0] ?? '');
check('C-11: missed_calls: the status column says FALLIDA', isset($report[0][5]) && $report[0][5] === 'FALLIDA', $report[0][5] ?? '');

// ---------------------------------------------------------------- C-08: Reporte CDR
$css = file_get_contents("$root/modules/cdrreport/themes/default/css/style.css");
check('C-08: cdrreport: the responsive «+» control keeps room before the date (beats the theme cell padding)',
    (bool)preg_match('/#CDRreport[^{]*td\.dtr-control[^{]*\{[^}]*padding-left:\s*\d+px\s*!important/', $css));
check('C-08: cdrreport: the column menu uses the theme colors instead of the Bootstrap 3 blue',
    (bool)preg_match('/\.dt-button-collection[^{]*li\.active\s*>\s*a[^{]*\{[^}]*var\(--tl-/', $css));

// ---------------------------------------------------------------- C-12: Logs de Asterisk
$tpl = file_get_contents("$root/modules/asterisk_log/themes/default/loglist.tpl");
check('C-12: asterisk_log: Enter in the page box submits the grid form, not the first form of the page',
    (bool)preg_match('/#pageup,\s*#pagedown[\'"]\)\.off\([\'"]keypress[\'"]\)\.on\([\'"]keypress[\'"][\s\S]{0,300}?closest\([\'"]form[\'"]\)/', $tpl));

// ---------------------------------------------------------------- C-15: Facturación
$file = "$root/modules/billing_rates/index.php";
$arrLang = lang_es('billing_rates');
$ok = load_function($file, 'billingRatesEscape') && load_function($file, 'billingRatesErrorList');
check('C-15: billing_rates: index.php defines billingRatesErrorList()', $ok);
if ($ok) {
    $out = billingRatesErrorList(array(_tr('Prefix') => array('mensaje' => 'Campo vacío')),
        array('Prefix' => 'El prefijo solo puede contener dígitos', 'Rate' => 'El valor debe ser un número'));
    check('C-15: billing_rates: record errors use the Spanish field label', strpos($out, 'Tarifa: [') !== FALSE, $out);
    check('C-15: billing_rates: no field is listed with its English name', strpos($out, 'Prefix:') === FALSE && strpos($out, 'Rate:') === FALSE, $out);
    check('C-15: billing_rates: a field already reported by the form is not repeated',
        substr_count($out, 'Prefijo:') === 1, $out);
    check('C-15: billing_rates: the form error is kept', strpos($out, 'Prefijo: [Campo vacío]') !== FALSE, $out);
    $php = file_get_contents($file);
    check('C-15: billing_rates: new and edit forms build the notice with billingRatesErrorList()',
        substr_count($php, 'billingRatesErrorList($oForm->arrErroresValidacion, $arrRecordErrors)') === 2);
}
check('C-15: billing_rates: import notice without a .csv file is clear Spanish',
    ($arrLang['Invalid_file_extension'] ?? '') === 'Seleccione un archivo con extensión .csv.', $arrLang['Invalid_file_extension'] ?? '');
foreach (array('view_rate.tpl', 'edit_rate.tpl') as $tplName) {
    $tpl = file_get_contents("$root/modules/billing_rates/themes/default/$tplName");
    check("C-15: billing_rates: $tplName shows the default rate with its translated name",
        strpos($tpl, '{$DEFAULT_RATE_NAME|escape:\'html\'}') !== FALSE);
}
check('C-15: billing_rates: index.php assigns DEFAULT_RATE_NAME for view and edit',
    substr_count(file_get_contents($file), 'assign("DEFAULT_RATE_NAME", _tr(\'Default\'))') === 2);

$file = "$root/modules/dest_distribution/index.php";
$ok = load_function($file, 'destDistributionValue');
check('C-15: dest_distribution: index.php defines destDistributionValue()', $ok);
if ($ok) {
    check('C-15: dest_distribution: number of calls has no decimals', destDistributionValue(1, 'num_calls') === '1');
    check('C-15: dest_distribution: minutes keep two decimals', destDistributionValue(1.5, 'minutes') === '1.50');
    check('C-15: dest_distribution: charge keeps two decimals', destDistributionValue(2, 'charge') === '2.00');
    check('C-15: dest_distribution: the summary table formats values with destDistributionValue()',
        substr_count(file_get_contents($file), 'destDistributionValue(') >= 3);
}

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
