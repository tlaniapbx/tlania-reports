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
/* channelusage: el código de la página carga sin JpGraph y tolera gráficos
 * sin muestras. Ejecutar: php tests/r2_channelusage_test.php */
error_reporting(E_ALL);
$root = getenv('R2_ROOT') ? getenv('R2_ROOT') : dirname(__DIR__);
$GLOBALS['r2_notices'] = array();
set_error_handler(function ($no, $str, $file, $line) {
    $GLOBALS['r2_notices'][] = "$str at ".basename($file).":$line";
    return TRUE;
});
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}

$index = file_get_contents("$root/modules/channelusage/index.php");
check(strpos($index, 'paloSantoGraphImage') === FALSE && stripos($index, 'jpgraph/') === FALSE,
    'channelusage/index.php does not include JpGraph');

// Include path vacío: cualquier include de la biblioteca de gráficos del framework fallaría
set_include_path(sys_get_temp_dir().'/r2_nonexistent_'.getmypid());
class paloSantoChannelUsage {
    function channelsUsage($id) {
        if ($id == 2) return array('DATA' => array('DAT_1' => array('VALUES' => array(1700000000 => 2, 1700000060 => 3))));
        return array('DATA' => array('DAT_1' => array()));
    }
}
include "$root/modules/channelusage/index.php";
check(function_exists('_moduleContent'), 'index.php loads');
check(count($GLOBALS['r2_notices']) == 0, 'loading index.php raises no warnings ('.implode('; ', $GLOBALS['r2_notices']).')');
if (function_exists('channelusage_getData')) {
    check(channelusage_getData(2, 1) === array(1700000000000, 1700000060000), 'timestamps in ms');
    check(channelusage_getData(2) === array(2, 3), 'values');
    check(channelusage_getData(3) === array(), 'graph without samples gives no data');
} else {
    check(FALSE, 'channelusage_getData exists at top level');
}
check(strpos(file_get_contents("$root/modules/channelusage/themes/default/charts.tpl"), '{$timezoneJSON}') !== FALSE,
    'timezone passed as JSON');
// T5-06: el muestreador cuenta PJSIP/... en la serie SIP y el total es la suma de las series, así que
// con solo PJSIP las dos series son iguales. La serie SIP se dibujaba debajo del total (Chart.js
// dibuja encima el primer conjunto) y parecía quedar en 0. El total va debajo (order mayor) y más
// grueso, y la leyenda nombra PJSIP.
$js = file_get_contents("$root/modules/channelusage/themes/default/js/javascript.js");
$sets = array();
if (preg_match_all('/\{\s*(?:\/\/[^\n]*\n\s*)*label:\s*\'([^\']*)\'(.*?)\n\s*\}/s', $js, $m, PREG_SET_ORDER)) {
    foreach ($m as $set) $sets[$set[1]] = $set[2];
}
check(isset($sets['SIP/PJSIP']) && strpos($sets['SIP/PJSIP'], 'data: sip,') !== FALSE,
    'T5-06: the SIP series is labeled SIP/PJSIP ('.implode(', ', array_keys($sets)).')');
$order = function ($body) { return preg_match('/order:\s*(\d+)/', (string)$body, $o) ? (int)$o[1] : 0; };
$width = function ($body) { return preg_match('/borderWidth:\s*(\d+)/', (string)$body, $o) ? (int)$o[1] : 3; };
$beneath = isset($sets['Total']);
foreach ($sets as $label => $body) {
    if ($label == 'Total') continue;
    if (!($order($sets['Total'] ?? '') > $order($body) && $width($sets['Total'] ?? '') > $width($body))) $beneath = FALSE;
}
check($beneath && count($sets) == 6, 'T5-06: the Total series is drawn beneath and wider than the per-technology series');

check(count($GLOBALS['r2_notices']) == 0, 'no PHP notices/warnings ('.implode('; ', $GLOBALS['r2_notices']).')');
echo ($fails == 0) ? "ALL PASS\n" : "$fails FAILED\n";
exit($fails == 0 ? 0 : 1);
