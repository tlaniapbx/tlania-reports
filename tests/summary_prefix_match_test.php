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
/* Regresiones encontradas por la ejecución funcional de la GUI (EL10 / PHP 8.5 / MariaDB 11.8).
 * Ejecutar: php tests/summary_prefix_match_test.php */
error_reporting(E_ALL);
$root = getenv('REPORTS_REPO') ? getenv('REPORTS_REPO') : dirname(__DIR__);
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}

class FakeDB {
    var $errMsg = '';
    var $queries = array();
    function getFirstRowQuery($sql, $assoc = FALSE, $param = array()) {
        $this->queries[] = array($sql, $param);
        return array(0);
    }
    function fetchTable($sql, $assoc = FALSE, $param = array()) {
        $this->queries[] = array($sql, $param);
        return array();
    }
}

// summary_by_extension: el conteo de dispositivos condiciona el listado, así que una
// extensión parcial ("10") debe contarse con la misma coincidencia de prefijo que la lista.
require_once "$root/modules/summary_by_extension/libs/paloSantoReportCall.class.php";
$db = new FakeDB();
$pRC = new paloSantoReportCall($db);
$pRC->ObtainNumberDevices('Ext', '10');
$pRC->ObtainReportCall(40, 0, '2026-01-01 00:00:00', '2026-01-01 23:59:59', 'Ext', '10', 1, 'asc');
list($countSql, $countParam) = $db->queries[0];
list($listSql, $listParam) = $db->queries[1];
check(strpos($countSql, 'id LIKE ?') !== FALSE && $countParam === array('10%'),
    'summary_by_extension: device count uses the prefix match of the list');
check(in_array('10%', $listParam, TRUE), 'summary_by_extension: list keeps the prefix match');

exit($fails > 0 ? 1 : 0);
