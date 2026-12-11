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
 * Logs de Asterisk (T3-39): el módulo dibuja su propia copia de la rejilla (loglist.tpl) en lugar de
 * themes/<tema>/_common/_list.tpl. El botón «Mostrar Filtro» no tenía id ni manejador de clic, así que
 * solo la flecha junto a él abría el filtro. Ambos controles deben abrir y cerrar la fila del filtro,
 * y el botón de exportar, que comparte la clase CSS del botón del filtro, no debe quedar ligado a él.
 * Ejecutar: php tests/asterisk_log_filter_button_test.php   (salida 1 ante cualquier fallo)
 */
$fails = 0;
function check($name, $ok, $detail = '')
{
    global $fails;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $fails++;
}
$src = file_get_contents(dirname(__DIR__).'/modules/asterisk_log/themes/default/loglist.tpl');
check('loglist.tpl readable', $src !== false && $src !== '');

$hasId = (bool)preg_match('/<button[^>]*class=["\']neo-table-button-filter-left["\'][^>]*id=["\']neo-table-filter-button["\']/s', $src)
      || (bool)preg_match('/<button[^>]*id=["\']neo-table-filter-button["\'][^>]*class=["\']neo-table-button-filter-left["\']/s', $src);
check('the filter button has the id neo-table-filter-button', $hasId);

check('the arrow keeps the id neo-table-filter-button-arrow',
    (bool)preg_match('/<button[^>]*id=["\']neo-table-filter-button-arrow["\']/', $src));

$bound = (bool)preg_match('/\$\(\s*["\']#neo-table-filter-button-arrow\s*,\s*#neo-table-filter-button["\']\s*\)\s*\.on\(\s*[\'"]click[\'"]/', $src)
      || (bool)preg_match('/\$\(\s*["\']#neo-table-filter-button\s*,\s*#neo-table-filter-button-arrow["\']\s*\)\s*\.on\(\s*[\'"]click[\'"]/', $src);
check('one click handler serves the arrow and the filter button', $bound);

check('the export button is not bound to the filter handler',
    strpos($src, 'id="export_button"') !== false
    && !preg_match('/\$\([^)]*#export_button[^)]*\)\s*\.on\(\s*[\'"]click[\'"][^;]*neo-table-header-filterrow/s', $src));

echo $fails === 0 ? "RESULT: all passed\n" : "RESULT: $fails failed\n";
exit($fails === 0 ? 0 : 1);
