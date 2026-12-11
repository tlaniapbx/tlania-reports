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
 * La barra de herramientas del reporte de CDR mostraba el botón «Delete» y el mensaje «No row(s) selected»
 * en inglés en una interfaz en español: ambas cadenas estaban escritas dentro de javascript.js aunque sus
 * traducciones ya existen en lang/es.lang (se descubrió al redactar el manual web). Los textos deben venir
 * del archivo de idioma a través de la plantilla, como DELMSG, y el script no debe llevarlos como literales.
 * Uso: php tests/cdr_toolbar_i18n_test.php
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
$php = file_get_contents("$mod/index.php");
$es  = file_get_contents("$mod/lang/es.lang");

check('javascript.js has no literal Delete button text', strpos($js, "'Delete'") === false && strpos($js, '"Delete"') === false);
check('javascript.js has no literal "No row(s) selected" alert', strpos($js, "alert('No row(s) selected')") === false);
check('javascript.js takes the button text from DELBTN', strpos($js, 'DELBTN') !== false);
check('javascript.js takes the no-selection message from NOROWSMSG', strpos($js, 'NOROWSMSG') !== false);
check('datatables.tpl defines DELBTN and NOROWSMSG', strpos($tpl, 'var DELBTN') !== false && strpos($tpl, 'var NOROWSMSG') !== false);
check('index.php assigns DELBTN from the Delete string', (bool)preg_match('/assign\(\s*"DELBTN"\s*,\s*_tr\(\s*"Delete"\s*\)\s*\)/', $php));
check('index.php assigns NOROWSMSG from the No row(s) selected string', (bool)preg_match('/assign\(\s*"NOROWSMSG"\s*,\s*_tr\(\s*"No row\(s\) selected"\s*\)\s*\)/', $php));
check('es.lang translates both strings', strpos($es, '"Delete" =>') !== false && strpos($es, '"No row(s) selected" =>') !== false);

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
