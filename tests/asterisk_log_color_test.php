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
 * Visor del log de Asterisk: color de línea por nivel. Un "switch (true)" sobre strpos()
 * omitía toda palabra encontrada en la posición 0, así que las líneas INFO (cuyo campo de nivel
 * empieza con INFO) nunca se coloreaban.
 * Ejecutar: php tests/asterisk_log_color_test.php   (salida 1 ante cualquier fallo)
 */
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $fails++;
}
$src = file_get_contents(dirname(__DIR__).'/modules/asterisk_log/index.php');
$toks = token_get_all($src); $fn = ''; $depth = 0; $in = FALSE;
for ($i = 0; $i < count($toks); $i++) {
    $t = $toks[$i];
    if (!$in && is_array($t) && $t[0] == T_FUNCTION && is_array($toks[$i + 2]) && $toks[$i + 2][1] === 'asteriskLogLineClass') $in = TRUE;
    if (!$in) continue;
    $fn .= is_array($t) ? $t[1] : $t;
    if ($t === '{') $depth++;
    if ($t === '}' && --$depth == 0) break;
}
check('asteriskLogLineClass() exists', $fn !== '');
if ($fn !== '') {
    eval($fn);
    $cases = array(
        array('INFO', '[Nov 19] INFO[12] pbx.c: something', 'beige'),
        array('WARNING', '[Nov 19] WARNING[12] chan.c: x', 'orange'),
        array('ERROR', '[Nov 19] ERROR[12] res.c: x', 'red'),
        array('NOTICE', '[Nov 19] NOTICE[12] x', 'cyan'),
        array('DEBUG', '[Nov 19] DEBUG[12] x', 'green'),
        array('VERBOSE', '[Nov 19] VERBOSE[12] x', ''),
    );
    foreach ($cases as $c) {
        check("level {$c[0]} gets class '{$c[2]}'", asteriskLogLineClass($c[0], $c[1]) === $c[2], asteriskLogLineClass($c[0], $c[1]));
    }
    check('a word at position 0 of the line is found', asteriskLogLineClass('X', 'ERROR at start') === 'red');
}
check('no "switch (true)" on strpos left', strpos($src, 'switch (true)') === FALSE);
echo $fails ? "$fails FAILED\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
