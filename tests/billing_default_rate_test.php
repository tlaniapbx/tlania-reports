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
 * Prueba de regresión de la tarifa por defecto «*» de billing_rates:
 * la consola mostraba dos tarifas «*» Predeterminada idénticas, con la misma hora.
 *
 * Cubierto:
 *  - existsDefaultRate(): dos peticiones simultáneas (la segunda corre entre la lectura y
 *    la escritura de la primera) crean UNA sola tarifa por defecto; llamarla dos veces
 *    también deja una; con la tarifa ya creada sigue sincronizando sus valores con settings.
 *  - removeDuplicateDefaultRates(): una base con dos tarifas por defecto idénticas queda con
 *    la más antigua; no toca tarifas del usuario (prefijo «*» o mismo nombre), tarifas por
 *    defecto con otros valores, ni el historial; ejecutarla otra vez no cambia nada.
 *  - index.php: el listado ejecuta la limpieza.
 *
 * Se usa una base SQLite en memoria con el esquema real de setup/db (install + update) y un
 * paloDB mínimo sobre PDO; no se necesita una instalación de Tlania.
 *
 * Uso: php tests/billing_default_rate_test.php
 *        REPORTS_REPO=<otro checkout> php tests/billing_default_rate_test.php
 * Imprime una línea PASS/FAIL por aserción; sale con 1 cuando alguna aserción falla.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return true;
    $GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
    return true;
});

$repo = getenv('REPORTS_REPO') ? rtrim(getenv('REPORTS_REPO'), '/') : dirname(__DIR__);

$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}

function section($name, callable $fn)
{
    $GLOBALS['php_messages'] = array();
    try {
        $fn();
    } catch (Throwable $e) {
        check("$name: checks ran without errors", FALSE,
            get_class($e).': '.$e->getMessage().' at '.basename($e->getFile()).':'.$e->getLine());
    }
    check("$name: no PHP warnings, notices or deprecations", count($GLOBALS['php_messages']) == 0,
        implode("\n  ", $GLOBALS['php_messages']));
}

function load_class_file($file, $class)
{
    if (class_exists($class, FALSE)) return TRUE;
    if (!is_file($file)) { check("$file exists", FALSE); return FALSE; }
    $src = file_get_contents($file);
    $src = preg_replace('/^\s*(require|include)(_once)?\b[^;]*;/m', '', $src);
    eval('?>'.$src);
    return class_exists($class, FALSE);
}

/*
 * paloDB mínimo sobre PDO SQLite. $hook, si se define, se ejecuta una sola vez entre la
 * lectura y la escritura de la petición: después de la primera consulta SELECT sobre rate
 * (con su resultado ya leído) o antes de la primera escritura sobre rate. Así se reproduce
 * otra petición que corre en medio de la primera.
 */
class SqliteDB
{
    public $pdo;
    public $errMsg = '';
    public $connStatus = FALSE;
    public $hook = NULL;
    function __construct($pdo) { $this->pdo = $pdo; }
    private function fireHook()
    {
        if (is_null($this->hook)) return;
        $h = $this->hook;
        $this->hook = NULL;
        $h();
    }
    private function touchesRate($sql) { return preg_match('/\brate\b/i', $sql) === 1; }
    function fetchTable($sql, $assoc = FALSE, $params = NULL)
    {
        try {
            $st = $this->pdo->prepare($sql);
            $st->execute(is_array($params) ? $params : array());
            $rows = $st->fetchAll($assoc ? PDO::FETCH_ASSOC : PDO::FETCH_NUM);
        } catch (PDOException $e) {
            $this->errMsg = $e->getMessage();
            return FALSE;
        }
        if ($this->touchesRate($sql)) $this->fireHook();
        return $rows;
    }
    function getFirstRowQuery($sql, $assoc = FALSE, $params = NULL)
    {
        $m = $this->fetchTable($sql, $assoc, $params);
        if (!is_array($m)) return FALSE;
        return count($m) > 0 ? $m[0] : array();
    }
    function genQuery($sql, $params = NULL)
    {
        if ($this->touchesRate($sql)) $this->fireHook();
        try {
            $st = $this->pdo->prepare($sql);
            return $st->execute(is_array($params) ? $params : array());
        } catch (PDOException $e) {
            $this->errMsg = $e->getMessage();
            return FALSE;
        }
    }
}

/* Base rate.db con el esquema real del paquete y una base settings con la tarifa por defecto. */
function new_dbs($repo)
{
    $pdo = method_exists('PDO', 'connect') ? PDO::connect('sqlite::memory:') : new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec(file_get_contents("$repo/setup/db/install/rate/1_schema.sql"));
    foreach (glob("$repo/setup/db/update/rate/version_sql/*.sql") as $f) $pdo->exec(file_get_contents($f));
    $set = method_exists('PDO', 'connect') ? PDO::connect('sqlite::memory:') : new PDO('sqlite::memory:');
    $set->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $set->exec("CREATE TABLE settings (key varchar(32), value varchar(32))");
    $set->exec("INSERT INTO settings VALUES ('default_rate','0.50'), ('default_rate_offset','1')");
    return array(new SqliteDB($pdo), new SqliteDB($set));
}

function rows(SqliteDB $db)
{
    return $db->pdo->query("SELECT id, name, prefix, rate, rate_offset, trunk, estado, hided_digits, idParent ".
        "FROM rate ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
}

function count_defaults(SqliteDB $db)
{
    return (int)$db->pdo->query("SELECT COUNT(*) FROM rate WHERE name = 'Default' AND estado = 'activo'")
        ->fetchColumn();
}

if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers())) {
    check('PDO SQLite driver available (php8.4-sqlite3)', FALSE);
    exit(1);
}

$loaded = load_class_file("$repo/modules/billing_rates/libs/paloSantoBillingRates.class.php",
    'paloSantoBillingRates');
check('paloSantoBillingRates loads', $loaded);
if (!$loaded) exit(1);

section('existsDefaultRate: concurrent first load', function () use ($repo) {
    list($db, $set) = new_dbs($repo);
    $a = new paloSantoBillingRates($db);
    $b = new paloSantoBillingRates($db);
    // La petición B corre completa entre la lectura y la escritura de la petición A
    $db->hook = function () use ($b, $set) { $b->existsDefaultRate($set); };
    $a->existsDefaultRate($set);
    check('two simultaneous first loads create exactly one default rate', count_defaults($db) == 1,
        var_export(rows($db), TRUE));
});

section('existsDefaultRate: called twice', function () use ($repo) {
    list($db, $set) = new_dbs($repo);
    $p = new paloSantoBillingRates($db);
    $p->existsDefaultRate($set);
    $p->existsDefaultRate($set);
    $r = rows($db);
    check('two sequential calls leave one default rate', count($r) == 1, var_export($r, TRUE));
    check('default rate has the settings values, no prefix and no trunk', count($r) == 1
        && $r[0]['name'] === 'Default' && (float)$r[0]['rate'] == 0.5 && (float)$r[0]['rate_offset'] == 1.0
        && $r[0]['prefix'] === '' && $r[0]['trunk'] === '' && $r[0]['estado'] === 'activo'
        && (int)$r[0]['hided_digits'] === 0, var_export($r, TRUE));
    // Comportamiento previo: con la tarifa ya creada se sincroniza con settings
    $set->pdo->exec("UPDATE settings SET value='0.75' WHERE key='default_rate'");
    $p->existsDefaultRate($set);
    $r = rows($db);
    check('existing default rate still synced from settings', count($r) == 1 && (float)$r[0]['rate'] == 0.75,
        var_export($r, TRUE));
});

section('removeDuplicateDefaultRates', function () use ($repo) {
    list($db, $set) = new_dbs($repo);
    $ins = $db->pdo->prepare("INSERT INTO rate(id,name,prefix,rate,rate_offset,trunk,estado,fecha_creacion,".
        "fecha_cierre,hided_digits,idParent) VALUES(?,?,?,?,?,?,?,?,?,?,?)");
    $t = '2026-12-01 10:00:00';
    $ins->execute(array(1, 'Default', '', 0.5, 1, '', 'activo', $t, NULL, 0, 0));       // original
    $ins->execute(array(2, 'Default', '', 0.5, 1, '', 'activo', $t, NULL, 0, 0));       // duplicado de la carrera
    $ins->execute(array(3, 'Local', '55', 0.5, 1, 'SIP/troncal', 'activo', $t, NULL, 0, 0)); // tarifa del usuario
    $ins->execute(array(4, 'Default', '*', 0.5, 1, '', 'activo', $t, NULL, 0, 0));      // usuario: prefijo «*»
    $ins->execute(array(5, 'Default', '', 0.9, 1, '', 'activo', $t, NULL, 0, 0));       // otros valores
    $ins->execute(array(6, 'Default', '', 0.5, 1, '', 'desactivo', $t, $t, 0, 1));      // historial
    $p = new paloSantoBillingRates($db);
    check('removeDuplicateDefaultRates exists', method_exists($p, 'removeDuplicateDefaultRates'));
    if (!method_exists($p, 'removeDuplicateDefaultRates')) return;
    check('cleanup reports success', $p->removeDuplicateDefaultRates() === TRUE, $p->errMsg);
    $ids = array_map(function ($r) { return (int)$r['id']; }, rows($db));
    check('exact duplicate removed, oldest default kept', !in_array(2, $ids) && in_array(1, $ids),
        implode(',', $ids));
    check('user rates, other-valued default and history untouched', $ids === array(1, 3, 4, 5, 6),
        implode(',', $ids));
    $before = rows($db);
    $p->removeDuplicateDefaultRates();
    check('running the cleanup twice is a no-op', rows($db) === $before, var_export(rows($db), TRUE));
});

section('removeDuplicateDefaultRates: duplicate with children kept', function () use ($repo) {
    list($db, $set) = new_dbs($repo);
    $db->pdo->exec("INSERT INTO rate(id,name,prefix,rate,rate_offset,trunk,estado,hided_digits,idParent) VALUES ".
        "(1,'Default','',0.5,1,'','activo',0,0), (2,'Default','',0.5,1,'','activo',0,0), ".
        "(3,'Default','',0.4,1,'','desactivo',0,2)");
    $p = new paloSantoBillingRates($db);
    if (!method_exists($p, 'removeDuplicateDefaultRates')) { check('removeDuplicateDefaultRates exists', FALSE); return; }
    $p->removeDuplicateDefaultRates();
    check('a default referenced by history (idParent) is not deleted', count(rows($db)) == 3,
        var_export(rows($db), TRUE));
});

section('index.php: listing runs the cleanup', function () use ($repo) {
    $src = (string)@file_get_contents("$repo/modules/billing_rates/index.php");
    $start = strpos($src, 'function reportBillingRates(');
    $body = $start === FALSE ? '' : substr($src, $start, 2500);
    check('reportBillingRates() calls removeDuplicateDefaultRates()',
        strpos($body, '->removeDuplicateDefaultRates()') !== FALSE);
});

exit($failures ? 1 : 0);
