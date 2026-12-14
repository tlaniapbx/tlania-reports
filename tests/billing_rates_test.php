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
 * Prueba de regresión del port de los reportes: billing_rates.
 *
 * Cubierto:
 *  - libs/paloSantoBillingRates.class.php: id de tarifa e inyección en LIMIT/OFFSET
 *    rechazados (placeholders / enteros), dígitos ocultos enlazados.
 *  - index.php: token CSRF en crear/editar/eliminar/importar (rechazado antes de cualquier
 *    escritura en la base de datos), importación CSV con un argumento de escape explícito de fgetcsv()
 *    (RFC 4180) y validación por línea, validación de registros.
 *
 * Las funciones de los módulos se extraen con token_get_all() y se ejecutan contra un
 * paloDB falso que registra cada sentencia, de modo que no se necesita una instalación de Tlania.
 *
 * Uso: php tests/billing_rates_test.php
 *        REPORTS_REPO=<otro checkout> php tests/billing_rates_test.php
 *        REPORTS_FRAMEWORK=<framework html dir> php tests/billing_rates_test.php
 * Imprime una línea PASS/FAIL por aserción; sale con 1 cuando alguna aserción falla.
 * Los archivos temporales viven en un directorio nuevo bajo el directorio temporal del sistema y se
 * eliminan al salir.
 */

error_reporting(E_ALL);
$php_messages = array();
set_error_handler(function ($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) return true;
    $GLOBALS['php_messages'][] = "$errstr at ".basename($errfile).":$errline";
    return true;
});

$repo = getenv('REPORTS_REPO') ? rtrim(getenv('REPORTS_REPO'), '/') : dirname(__DIR__);
$framework = getenv('REPORTS_FRAMEWORK')
    ? rtrim(getenv('REPORTS_FRAMEWORK'), '/')
    : dirname(dirname(__DIR__)).'/tlania-framework/framework/html';

$failures = 0;
function check($name, $ok, $detail = '')
{
    global $failures;
    echo ($ok ? 'PASS' : 'FAIL').": $name".((!$ok && $detail !== '') ? "\n  $detail" : '')."\n";
    if (!$ok) $failures++;
}

/* Ejecuta un grupo de comprobaciones; un error no capturado hace fallar el grupo, no la ejecución. */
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

/* Código fuente de una función de nivel superior de $file (desde la palabra clave hasta la llave de cierre), o NULL. */
function extract_function($file, $name)
{
    if (!is_file($file)) return NULL;
    $tokens = token_get_all(file_get_contents($file));
    $n = count($tokens);
    for ($i = 0; $i < $n; $i++) {
        if (!is_array($tokens[$i]) || $tokens[$i][0] != T_FUNCTION) continue;
        $j = $i + 1;
        while ($j < $n && is_array($tokens[$j]) && $tokens[$j][0] == T_WHITESPACE) $j++;
        if (!is_array($tokens[$j]) || $tokens[$j][0] != T_STRING || $tokens[$j][1] !== $name) continue;
        $src = ''; $depth = 0; $opened = FALSE;
        for ($k = $i; $k < $n; $k++) {
            $t = $tokens[$k];
            $src .= is_array($t) ? $t[1] : $t;
            if ($t === '{' || (is_array($t) && in_array($t[0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES)))) {
                $depth++; $opened = TRUE;
            } elseif ($t === '}') {
                $depth--;
                if ($opened && $depth == 0) return $src;
            }
        }
    }
    return NULL;
}

/* Define en este proceso las funciones indicadas de $file; FALSE cuando falta alguna. */
function load_functions($file, array $names)
{
    $ok = TRUE;
    foreach ($names as $name) {
        if (function_exists($name)) continue;
        $src = extract_function($file, $name);
        if (is_null($src)) {
            check(basename(dirname($file)).'/'.basename($file)." defines $name()", FALSE);
            $ok = FALSE;
            continue;
        }
        eval($src);
    }
    return $ok;
}

/* Código fuente de la clase de $file sin la etiqueta de apertura, o NULL si no existe. */
function load_class_file($file, $class)
{
    if (class_exists($class, FALSE)) return TRUE;
    if (!is_file($file)) { check("$file exists", FALSE); return FALSE; }
    $src = file_get_contents($file);
    $src = preg_replace('/^\s*(require|include)(_once)?\b[^;]*;/m', '', $src);
    eval('?>'.$src);
    return class_exists($class, FALSE);
}

function src($file) { return is_file($file) ? file_get_contents($file) : ''; }

function _tr($s) { return $s; }

/* paloDB falso: registra cada sentencia y sus parámetros, responde desde una cola. */
class FakeDB
{
    public $log = array();
    public $errMsg = '';
    public $connStatus = FALSE;
    public $answers = array();   // regex => resultado
    function answer($sql)
    {
        foreach ($this->answers as $re => $res) if (preg_match($re, $sql)) return $res;
        return array();
    }
    function fetchTable($sql, $assoc = FALSE, $params = array())
    {
        $this->log[] = array($sql, $params);
        return $this->answer($sql);
    }
    function getFirstRowQuery($sql, $assoc = FALSE, $params = array())
    {
        $this->log[] = array($sql, $params);
        $r = $this->answer($sql);
        return (is_array($r) && isset($r[0])) ? $r[0] : $r;
    }
    function genQuery($sql, $params = array())
    {
        $this->log[] = array($sql, $params);
        return TRUE;
    }
    function beginTransaction() { $this->log[] = array('BEGIN', array()); }
    function commit() { $this->log[] = array('COMMIT', array()); }
    function rollBack() { $this->log[] = array('ROLLBACK', array()); }
    function getLastInsertId() { return 1; }
}

// Cargar translateDate() desde el checkout del framework
load_functions("$framework/libs/misc.lib.php", array('translateDate'));

$br = "$repo/modules/billing_rates";
$scratch = sys_get_temp_dir().'/billing_rates_'.bin2hex(random_bytes(4));
mkdir($scratch);
register_shutdown_function(function () use ($scratch) {
    foreach (glob("$scratch/*") as $f) unlink($f);
    rmdir($scratch);
});

$loaded = load_class_file("$br/libs/paloSantoBillingRates.class.php", 'paloSantoBillingRates');

section('billing rates lib: injection', function () use ($loaded) {
    if (!$loaded) return;
    $db = new FakeDB();
    $p = new paloSantoBillingRates($db);
    $r = $p->getBillingRatesById('1 OR 1=1');
    check('getBillingRatesById: non numeric id rejected without a query', is_null($r) && count($db->log) == 0);
    $p->getBillingRatesById("1'; DROP TABLE rate; --");
    check('getBillingRatesById: quote id rejected without a query', count($db->log) == 0);
    $db->answers = array('/FROM rate WHERE id/' => array(array('id' => 3, 'name' => 'Local')));
    $r = $p->getBillingRatesById('3');
    list($sql, $params) = end($db->log);
    check('getBillingRatesById: id bound as a parameter', strpos($sql, 'id = ?') !== FALSE && $params === array(3)
        && is_array($r) && $r['name'] === 'Local', $sql);

    $p->getBillingRates('5; DROP TABLE rate', '0 UNION SELECT 1');
    list($sql, ) = end($db->log);
    check('getBillingRates: LIMIT/OFFSET are integers only', preg_match('/LIMIT 0 OFFSET 0$/', $sql) === 1, $sql);
    $p->getBillingRates(20, '40');
    list($sql, ) = end($db->log);
    check('getBillingRates: valid paging kept', preg_match('/LIMIT 20 OFFSET 40$/', $sql) === 1, $sql);

    $p->updateDefaultRate('0.5', '0.1', '3 , name=1');
    list($sql, $params) = end($db->log);
    check('updateDefaultRate: hidden digits bound, not interpolated', strpos($sql, 'name=1') === FALSE
        && $params === array('0.5', '0.1', 3), $sql.' '.var_export($params, TRUE));
});

$fn = array('billingRatesEscape', 'billingRatesValidId', 'billingRatesCsrfToken', 'billingRatesCsrfValid',
    'billingRatesFormWrap', 'billingRatesValidateRecord', 'billingRatesParseCsv', 'obtainResultOperationRate',
    'getAction', 'create_rate', 'existPrefix', 'existName');

// Stubs de lo que obtainResultOperationRate() renderiza después
class FakeSmarty
{
    public $vars = array();
    function assign($k, $v = NULL) { if (is_array($k)) $this->vars = array_merge($this->vars, $k); else $this->vars[$k] = $v; }
}
function reportBillingRates($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf) { return 'REPORT'; }
function reportBillingNewRate($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf) { return 'NEW'; }
function reportBillingEditRate($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf) { return 'EDIT'; }
function reportBillingViewRate($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf) { return 'VIEW'; }
function reportBillingImportRate($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf) { return 'IMPORT'; }
function getParameter($k) { return isset($_POST[$k]) ? $_POST[$k] : (isset($_GET[$k]) ? $_GET[$k] : NULL); }

section('billing_rates: CSRF', function () use ($br, $fn, $loaded) {
    if (!$loaded || !load_functions("$br/index.php", $fn)) return;
    $_SESSION = array();
    $t1 = billingRatesCsrfToken();
    check('token: at least 32 hex characters', preg_match('/^[0-9a-f]{32,}$/D', $t1) === 1);
    check('token: stable within the session', billingRatesCsrfToken() === $t1);
    check('valid: the session token', billingRatesCsrfValid($t1) === TRUE);
    check('valid: missing/empty/wrong/array token rejected', !billingRatesCsrfValid(NULL) && !billingRatesCsrfValid('')
        && !billingRatesCsrfValid(str_repeat('0', strlen($t1))) && !billingRatesCsrfValid(array($t1)));
    $html = billingRatesFormWrap("?menu=billing_rates&id=3&namerate=a'b", '<p>f</p>', TRUE);
    check('form: hidden token, escaped action, multipart', strpos($html, "name='billing_rates_csrf' value='$t1'") !== FALSE
        && strpos($html, "namerate=a&#039;b") !== FALSE && strpos($html, "enctype='multipart/form-data'") !== FALSE, $html);

    foreach (array('submit_save_rate' => 'create', 'submit_apply_changes' => 'edit',
                   'delete' => 'delete', 'submit_import_changes' => 'import') as $button => $label) {
        foreach (array('missing' => NULL, 'wrong' => 'deadbeef') as $tl => $tv) {
            $_POST = array($button => '1', 'id' => '3', 'Prefix' => '593', 'Name' => 'x', 'Rate' => '1',
                'Rate_offset' => '0', 'Trunk' => 'PJSIP/t1', 'Hidden_Digits' => '0');
            if (!is_null($tv)) $_POST['billing_rates_csrf'] = $tv;
            $db = new FakeDB(); $db2 = new FakeDB(); $db3 = new FakeDB();
            $sm = new FakeSmarty();
            $out = obtainResultOperationRate($sm, 'billing_rates', '', $db, $db2, $db3, array());
            check("$label with a $tl token: rejected before any database access",
                $out === 'REPORT' && count($db->log) == 0 && count($db3->log) == 0 && !empty($sm->vars['mb_message']),
                var_export($db->log, TRUE));
        }
    }
    // Eliminar con el token llega a la base de datos (tarifa cerrada, no borrada)
    $_POST = array('delete' => '1', 'id' => '3', 'billing_rates_csrf' => $t1);
    $db = new FakeDB(); $db2 = new FakeDB(); $db3 = new FakeDB();
    $out = obtainResultOperationRate(new FakeSmarty(), 'billing_rates', '', $db, $db2, $db3, array());
    $closed = FALSE;
    foreach ($db->log as $q) if (strpos($q[0], "estado='desactivo', fecha_cierre=?") !== FALSE && end($q[1]) === '3') $closed = TRUE;
    check('delete with the session token: closes rate 3', $out === 'REPORT' && $closed, var_export($db->log, TRUE));
    // Id inválido con un token válido: sin escritura
    $_POST = array('delete' => '1', 'id' => '3 OR 1=1', 'billing_rates_csrf' => $t1);
    $db = new FakeDB();
    obtainResultOperationRate(new FakeSmarty(), 'billing_rates', '', $db, $db2, $db3, array());
    check('delete with an invalid id: no database write', count($db->log) == 0, var_export($db->log, TRUE));
    $_POST = array();
});

section('billing_rates: record validation', function () use ($br, $fn) {
    if (!load_functions("$br/index.php", $fn)) return;
    $trunks = array('PJSIP/t1' => 'PJSIP/t1', 'DAHDI/g0' => 'DAHDI/g0');
    $ok = array('Prefix' => '593', 'Name' => 'Ecuador', 'Rate' => '0.25', 'Rate_offset' => '0',
        'Hidden_Digits' => '2', 'Trunk' => 'PJSIP/t1');
    check('valid record', billingRatesValidateRecord($ok, $trunks) === array());
    $e = billingRatesValidateRecord(array_merge($ok, array('Prefix' => "59'3", 'Rate' => '1e3', 'Rate_offset' => '-1',
        'Hidden_Digits' => '11', 'Trunk' => 'SIP/other', 'Name' => '')), $trunks);
    check('invalid record: every field reported', array_keys($e) == array('Prefix', 'Name', 'Rate', 'Rate_offset', 'Hidden_Digits', 'Trunk'),
        var_export($e, TRUE));
    check('billingRatesValidId', billingRatesValidId('12') && !billingRatesValidId('0') && !billingRatesValidId('1 OR 1')
        && !billingRatesValidId(array('1')) && !billingRatesValidId(NULL));
});

section('billing_rates: CSV import', function () use ($br, $fn, $scratch) {
    if (!load_functions("$br/index.php", $fn)) return;
    $trunks = array('PJSIP/t1' => 'PJSIP/t1');
    $csv = "\"Prefix\",\"Name\",\"Rate\",\"Rate Offset\",\"Hidden Digits\",\"Trunk\"\n".
           "\"593\",\"Ecuador \"\"mobile\"\"\",\"0.25\",\"0\",\"2\",\"PJSIP/t1\"\n".
           "\"1\",\"Back\\\\\",\"0.10\",\"\",\"\",\"PJSIP/t1\"\n".
           "\n";
    file_put_contents("$scratch/ok.csv", $csv);
    $r = billingRatesParseCsv("$scratch/ok.csv", $trunks);
    check('import: two records, no errors', count($r['records']) == 2 && count($r['errors']) == 0, var_export($r, TRUE));
    check('import: doubled quotes unescaped (RFC 4180)', isset($r['records'][0]) && $r['records'][0]['Name'] === 'Ecuador "mobile"');
    check('import: backslash before the closing quote is literal (escape "")', isset($r['records'][1]) && $r['records'][1]['Name'] === 'Back\\\\');
    check('import: empty offset and hidden digits default to 0', isset($r['records'][1])
        && $r['records'][1]['Rate_offset'] === '0' && $r['records'][1]['Hidden_Digits'] === 0);

    file_put_contents("$scratch/bad.csv", "h\n\"593\",\"A\",\"x\",\"0\",\"0\",\"PJSIP/t1\"\n\"1\",\"B\"\n\"2\",\"C\",\"1\",\"0\",\"0\",\"SIP/evil\"\n");
    $r = billingRatesParseCsv("$scratch/bad.csv", $trunks);
    check('import: invalid lines reported by line number', array_keys($r['errors']) === array(2, 3, 4) && count($r['records']) == 0,
        var_export($r, TRUE));
    $s = src("$br/index.php");
    check('index.php: every fgetcsv() passes the escape argument', preg_match_all('/fgetcsv\(/', $s) > 0
        && preg_match_all('/fgetcsv\(/', $s) === preg_match_all("/fgetcsv\([^;]*,\s*'\"',\s*''\)/", $s));
});

section('billing_rates: templates escape rate data', function () use ($br) {
    $v = src("$br/themes/default/view_rate.tpl");
    check('view_rate.tpl: name/prefix/trunk escaped', strpos($v, "{\$name|escape:'html'}") !== FALSE
        && strpos($v, "{\$prefix|escape:'html'}") !== FALSE && strpos($v, "{\$trunk|escape:'html'}") !== FALSE);
    $e = src("$br/themes/default/edit_rate.tpl");
    check('edit_rate.tpl: history cells escaped', strpos($e, "{\$rate2}") === FALSE && strpos($e, "{\$rate2|escape:'html'}") !== FALSE);
});

section('billing_rates: no billing trunks', function () use ($br, $fn) {
    if (!load_functions("$br/index.php", $fn)) return;
    $ok = array('Prefix' => '593', 'Name' => 'Ecuador', 'Rate' => '0.25', 'Rate_offset' => '0',
        'Hidden_Digits' => '2', 'Trunk' => '');
    $e = billingRatesValidateRecord($ok, array());
    check('empty trunk list: the error says why and where to enable a trunk', isset($e['Trunk'])
        && $e['Trunk'] === 'No trunk is enabled for billing: enable one in Reports > Billing > Billing Setup', var_export($e, TRUE));
    $e = billingRatesValidateRecord(array_merge($ok, array('Trunk' => 'SIP/other')), array('PJSIP/t1' => 'PJSIP/t1'));
    check('unknown trunk with a trunk list: previous message kept', isset($e['Trunk'])
        && $e['Trunk'] === 'Trunk is not a billing capable trunk', var_export($e, TRUE));
    check('NULL trunk list still skips the trunk check', !isset(billingRatesValidateRecord($ok, NULL)['Trunk']));
    $arrLangModule = array();
    include "$br/lang/es.lang";
    foreach (array('No trunk is enabled for billing: enable one in Reports > Billing > Billing Setup',
                   'No trunk is enabled for billing, so the Trunk list is empty. Enable a trunk first in',
                   'Billing Setup') as $k)
        check("es.lang translates \"$k\"", isset($arrLangModule[$k]) && $arrLangModule[$k] !== $k);
    $src = extract_function("$br/index.php", 'reportBillingNewRate');
    check('new rate form: notice assigned when the trunk list is empty', is_string($src)
        && preg_match('/is_array\(\$arrTrunks\)\s*&&\s*count\(\$arrTrunks\)\s*==\s*0/', $src)
        && strpos($src, "_tr('No trunk is enabled for billing, so the Trunk list is empty. Enable a trunk first in')") !== FALSE);
    $tpl = src("$br/themes/default/new_rate.tpl");
    check('new_rate.tpl: notice escaped and linked to billing_setup', strpos($tpl, "{\$NO_TRUNKS_NOTICE|escape:'html'}") !== FALSE
        && strpos($tpl, '<a href="?menu=billing_setup">{$BILLING_SETUP|escape:\'html\'}</a>') !== FALSE);
});

echo $failures ? "FAILED: $failures\n" : "ALL PASS\n";
exit($failures ? 1 : 0);
