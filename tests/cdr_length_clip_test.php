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
/*
 * En el Reporte CDR se cortaba la primera letra de «Mostrar 10 registros» y de «Mostrando
 * registros…»: javascript.js pone los controles de DataTables en filas .row de Bootstrap (margen
 * de -15px) dentro de columnas «nopadding», que ya no compensan ese margen, y los controles
 * sobresalen del contenedor. datatables.tpl debe anular el margen de esas filas.
 * Uso: php tests/cdr_length_clip_test.php
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$mod = dirname(__DIR__).'/modules/cdrreport';
$js  = file_get_contents("$mod/themes/default/js/javascript.js");
$tpl = file_get_contents("$mod/themes/default/datatables.tpl");

check('javascript.js puts the length and info controls in .row with nopadding columns',
    (bool)preg_match('/<"row"<"col-md-6 nopadding"l>/', $js) && (bool)preg_match('/<"row"<"col-md-6 nopadding"i>/', $js));
check('datatables.tpl cancels the .row negative margin inside #CDRreport_wrapper',
    (bool)preg_match('/#CDRreport_wrapper \.row\s*\{\s*margin-left:\s*0;\s*margin-right:\s*0;?\s*\}/', $tpl));

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
