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
check(count($GLOBALS['r2_notices']) == 0, 'no PHP notices/warnings ('.implode('; ', $GLOBALS['r2_notices']).')');
echo ($fails == 0) ? "ALL PASS\n" : "$fails FAILED\n";
exit($fails == 0 ? 0 : 1);
