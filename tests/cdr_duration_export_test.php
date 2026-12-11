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
 * Reporte CDR: con llamadas en la tabla y una ventana de 1366 px, la extensión Responsive de DataTables
 * ocultaba la columna Duración (todas las columnas tenían la misma prioridad y se ocultan primero las de
 * la derecha), y los botones CSV, Excel y PDF exportaban solo las columnas «:visible», de modo que el
 * archivo tampoco traía Duración ni el ID único (validación beta.1, F-E01 y F-E02).
 * Reglas:
 *   - Duración tiene prioridad de presentación sobre los canales, el código de cuenta y el grupo de
 *     timbrado; fecha, fuente, destino y estado la siguen teniendo.
 *   - CSV, Excel y PDF exportan todas las columnas de datos (Duración e ID único incluidos), aunque
 *     Responsive las haya plegado; no exportan la columna del enlace CEL ni las que el usuario ocultó
 *     con el botón de columnas (comportamiento previo).
 * Con Node instalado se ejecuta la configuración real de javascript.js con un jQuery simulado; sin Node
 * solo corren las comprobaciones del código fuente.
 * Uso: php tests/cdr_duration_export_test.php
 */
$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL'), ": $name", ($ok || $detail === '' ? '' : " ($detail)"), "\n";
    if (!$ok) $failures++;
}

$jsPath = dirname(__DIR__).'/modules/cdrreport/themes/default/js/javascript.js';
$js = file_get_contents($jsPath);

check('javascript.js sets a responsivePriority for the columns', strpos($js, 'responsivePriority') !== false);
check('the export buttons do not use the :visible column selector', strpos($js, "columns: ':visible'") === false);

// Columnas de la tabla (datatables.tpl): 0 Fecha, 1 Fuente, 2 Grupo de timbrado, 3 Destino, 4 Canal origen,
// 5 Código de cuenta, 6 Canal destino, 7 Estado, 8 Duración, 9 ID único, 10 Campo de usuario, 11 DID, 12 CEL
$harness = <<<'NODE'
const fs = require('fs'), vm = require('vm');
const src = fs.readFileSync(process.argv[2], 'utf8');
let opts = null;
const hidden = new Set();           // columnas ocultas con el botón de columnas (colvis)
const tableStub = {
  on() { return this; },
  column(idx) { return { visible: () => !hidden.has(idx), dataSrc: () => idx }; },
};
const $ = (sel) => ({
  ready(fn) { fn(); },
  DataTable(o) { opts = o; return tableStub; },
});
const ctx = { $, document: {}, window: {}, module: 'cdrreport', lang: 'es', cdrs: [], selectLabels: {},
  DELBTN: 'Eliminar', DELMSG: '', NOROWSMSG: '', CSRF_TOKEN: '', console };
vm.createContext(ctx);
vm.runInContext(src, ctx);         // la variable global table queda con tableStub, como en el navegador
const prio = {};
for (const d of opts.columnDefs || []) {
  if (d.responsivePriority === undefined) continue;
  for (const t of [].concat(d.targets)) prio[t] = d.responsivePriority;
}
const exported = (sel) => {
  if (typeof sel === 'string') return sel;
  const out = [];
  for (let i = 0; i <= 12; i++) if (sel(i, null, null)) out.push(i);
  return out;
};
const res = { responsive: !!opts.responsive, prio, exports: {} };
for (const b of opts.buttons) {
  if (!b.extend || !/Html5$/.test(b.extend)) continue;
  hidden.clear();
  const all = exported(b.exportOptions.columns);
  hidden.add(4);
  const withHidden = exported(b.exportOptions.columns);
  res.exports[b.extend] = { all, withHidden };
}
process.stdout.write(JSON.stringify(res));
NODE;

$node = trim((string)shell_exec('command -v node 2>/dev/null'));
if ($node === '') {
    echo "SKIP: node is not installed (the DataTables configuration is not executed)\n";
} else {
    $proc = proc_open(array($node, '-', $jsPath), array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    fwrite($pipes[0], $harness);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    $rc = proc_close($proc);
    $res = json_decode($out, TRUE);
    check('javascript.js runs under the jQuery stub', $rc === 0 && is_array($res), trim($err));
    if (is_array($res)) {
        $p = function ($i) use ($res) { return $res['prio'][$i] ?? 10000; };   // 10000: valor por omisión de Responsive
        check('the table stays responsive', $res['responsive'] === TRUE);
        check('duration outranks ring group, channels and account code',
            $p(8) < min($p(2), $p(4), $p(5), $p(6)), json_encode($res['prio']));
        check('date, source, destination and status still outrank the columns hidden first',
            max($p(0), $p(1), $p(3), $p(7)) < min($p(2), $p(4), $p(5), $p(6)), json_encode($res['prio']));
        foreach (array('csvHtml5', 'excelHtml5', 'pdfHtml5') as $b) {
            $e = $res['exports'][$b] ?? NULL;
            check("$b exports every data column, duration and unique ID included, but not CEL",
                is_array($e) && $e['all'] === range(0, 11), json_encode($e));
            check("$b still leaves out a column the user hid",
                is_array($e) && $e['withHidden'] === array_values(array_diff(range(0, 11), array(4))), json_encode($e));
        }
    }
}

echo $failures === 0 ? "RESULT: all passed\n" : "RESULT: $failures failed\n";
exit($failures === 0 ? 0 : 1);
