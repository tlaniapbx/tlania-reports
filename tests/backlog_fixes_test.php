<?php
/*
 * Regression tests for deferred backlog fixes (reports-el10.md "Deferred fixes"):
 *  - N71 paloSantoCDR: incoming/outgoing without an explicit trunk list matches
 *    the trunks configured in issabelPBX (asterisk.trunks) instead of the
 *    "has a letter" regular expression: letter-containing extension names
 *    (PJSIP/1001webrtc) are not trunks, all-numeric trunk names are. DAHDI/ZAP
 *    channels keep matching by technology. The regular expression stays as the
 *    fallback when the trunk list cannot be read.
 *  - N72 missed_calls: an array filter_value (?filter_value[]=x) is treated as
 *    empty instead of raising "Array to string conversion".
 *
 * Usage: php tests/backlog_fixes_test.php
 *        REPORTS_REPO=<other checkout> php tests/backlog_fixes_test.php
 * Prints one PASS/FAIL line per assertion; exits 1 when any assertion fails.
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

// paloDB stand-in: canned trunk rows, every statement recorded
class FakeDB
{
    public $errMsg = '';
    public $connStatus = FALSE;
    public $log = array();
    public $trunks = array();       // rows for the asterisk.trunks lookup, FALSE = error
    public $tables = array('ringgroups', 'queues_config');

    function genQuery($q, $p = NULL) { $this->log[] = array($q, $p); return TRUE; }
    function fetchTable($q, $assoc = FALSE, $p = NULL)
    {
        if (stripos($q, 'information_schema') !== FALSE)
            return array_map(function ($t) { return array($t); }, $this->tables);
        $this->log[] = array($q, $p);
        if (stripos($q, 'trunks') !== FALSE) return $this->trunks;
        return array();
    }
    function getFirstRowQuery($q, $assoc = FALSE, $p = NULL) { $this->log[] = array($q, $p); return array(0); }
}

require_once "$repo/setup/paloSantoCDR.class.php";

/* Evaluate the WHERE built for $param against one CDR row, by translating the
 * channel/dstchannel conditions (LIKE ?, REGEXP ?) to PHP. */
function cdr_matches(FakeDB $db, $field, $chan)
{
    $count = NULL;
    foreach ($db->log as $l) if (stripos($l[0], 'COUNT(') !== FALSE) $count = $l;
    if (is_null($count)) return NULL;
    list($sql, $params) = $count;
    if (!preg_match('/\(((?:'.$field.' (?:LIKE|REGEXP) \?(?: OR )?)+)\)|'.$field.' REGEXP \?/', $sql, $m)) return NULL;
    $conds = isset($m[1]) && $m[1] !== '' ? explode(' OR ', $m[1]) : array("$field REGEXP ?");
    // the channel parameters are the last ones (no other filter in these cases)
    $vals = array_slice($params, -count($conds));
    foreach ($conds as $i => $c) {
        if (strpos($c, 'REGEXP') !== FALSE) {
            if (preg_match('~'.str_replace('~', '\~', $vals[$i]).'~', $chan)) return TRUE;
        } else {
            $re = '/^'.str_replace(array('%', '_'), array('.*', '.'),
                preg_quote(str_replace(array('\\%', '\\_'), array("\x01", "\x02"), $vals[$i]), '/')).'$/s';
            $re = str_replace(array("\x01", "\x02"), array('%', '_'), $re);
            if (preg_match($re, $chan)) return TRUE;
        }
    }
    return FALSE;
}

$trunkRows = array(
    array('tech' => 'pjsip', 'channelid' => 'provider1'),
    array('tech' => 'pjsip', 'channelid' => '5551000'),     // all-numeric trunk name
    array('tech' => 'iax', 'channelid' => 'voipiax'),
    array('tech' => 'sip', 'channelid' => 'oldsip'),
    array('tech' => 'dahdi', 'channelid' => 'g0'),
    array('tech' => 'custom', 'channelid' => 'AMP:Local/123@x'),
);

$db = new FakeDB();
$db->trunks = $trunkRows;
$cdr = new paloSantoCDR($db);
$cdr->contarCDRs(array('calltype' => 'outgoing'));
foreach (array('PJSIP/provider1-0000000a', 'PJSIP/5551000-00000001', 'IAX2/voipiax-1234', 'SIP/oldsip-00a',
               'DAHDI/1-1', 'DAHDI/i1/5551234-1') as $c) {
    check("N71: outgoing trunk channel $c counted", cdr_matches($db, 'dstchannel', $c) === TRUE,
        json_encode(end($db->log)));
}
foreach (array('PJSIP/1001webrtc-00000003', 'PJSIP/101-00000001', 'Local/100@from-internal-0001;1',
               'PJSIP/provider10-00000001', 'PJSIP/provider1') as $c) {
    check("N71: $c is not a trunk", cdr_matches($db, 'dstchannel', $c) === FALSE, json_encode(end($db->log)));
}
$db = new FakeDB();
$db->trunks = $trunkRows;
$cdr = new paloSantoCDR($db);
$cdr->contarCDRs(array('calltype' => 'incoming'));
check('N71: incoming filters channel by the trunk list', cdr_matches($db, 'channel', 'PJSIP/5551000-1') === TRUE
    && cdr_matches($db, 'channel', 'PJSIP/1001webrtc-1') === FALSE);
$db = new FakeDB();
$db->trunks = array(array('tech' => 'pjsip', 'channelid' => 'my_trunk%'));
$cdr = new paloSantoCDR($db);
$cdr->contarCDRs(array('calltype' => 'outgoing'));
check('N71: LIKE wildcards in a trunk name are literal', cdr_matches($db, 'dstchannel', 'PJSIP/my_trunk%-1') === TRUE
    && cdr_matches($db, 'dstchannel', 'PJSIP/myXtrunkABC-1') === FALSE);

// existing behavior: no trunk list readable -> regular expression fallback
$db = new FakeDB();
$db->trunks = FALSE;
$cdr = new paloSantoCDR($db);
$r = $cdr->contarCDRs(array('calltype' => 'outgoing'));
check('trunk list unreadable: regular expression fallback still used',
    !is_null($r) && cdr_matches($db, 'dstchannel', 'PJSIP/trunk1-0000000a') === TRUE
    && cdr_matches($db, 'dstchannel', 'PJSIP/101-00000001') === FALSE, json_encode(end($db->log)));
// existing behavior: explicit trunk list is used as given, no lookup
$db = new FakeDB();
$db->trunks = $trunkRows;
$cdr = new paloSantoCDR($db);
$cdr->contarCDRs(array('calltype' => 'incoming', 'troncales' => array('PJSIP/trunk1')));
$lookups = count(array_filter($db->log, function ($l) { return stripos($l[0], 'trunks') !== FALSE && stripos($l[0], 'COUNT(') === FALSE; }));
check('explicit trunk list: used as given, no trunk lookup', $lookups === 0
    && cdr_matches($db, 'channel', 'PJSIP/trunk1-1') === TRUE && cdr_matches($db, 'channel', 'PJSIP/provider1-1') === FALSE);

/* ------------------------------------------------------------------- N72 */

require_once "$repo/modules/missed_calls/libs/paloSantoMissedCalls.class.php";
check('N72: sanitizeFilterValue exists', method_exists('paloSantoMissedCalls', 'sanitizeFilterValue'));
if (method_exists('paloSantoMissedCalls', 'sanitizeFilterValue')) {
    check('N72: array filter value becomes empty', paloSantoMissedCalls::sanitizeFilterValue(array('x')) === '');
    check('N72: NULL filter value becomes empty', paloSantoMissedCalls::sanitizeFilterValue(NULL) === '');
    check('N72: string filter value kept', paloSantoMissedCalls::sanitizeFilterValue('100') === '100');
}
$idx = (string)@file_get_contents("$repo/modules/missed_calls/index.php");
check('N72: index.php no longer casts filter_value to string',
    strpos($idx, '(string)getParameter("filter_value")') === FALSE
    && strpos($idx, 'paloSantoMissedCalls::sanitizeFilterValue(getParameter("filter_value"))') !== FALSE);

/* ------------------------------------------------- missed calls: member legs
 * A queue call rings every member through a Local channel: the caller's
 * channel gets one Queue CDR row per member (dstchannel Local/x@from-queue;1)
 * and each member leg its own row (channel Local/x@from-queue;2, empty src).
 * Ring groups with an external "#" member do the same through
 * Local/x@from-internal. One call must count once, from the caller's rows,
 * and the member legs must not be listed. Rows as seen live (Asterisk 24). */

if (!function_exists('_tr')) {
    function _tr($s) { return $s; }
}

// CDR table on SQLite; MySQL-only syntax of the report query mapped to SQLite
class SQLiteCDR
{
    public $errMsg = '';
    public $pdo;
    function __construct()
    {
        $this->pdo = method_exists('PDO', 'connect') ? PDO::connect('sqlite::memory:') : new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $ucase = function ($s) { return is_null($s) ? NULL : strtoupper($s); };
        if (method_exists($this->pdo, 'createFunction')) $this->pdo->createFunction('UCASE', $ucase, 1);
        else $this->pdo->sqliteCreateFunction('UCASE', $ucase, 1);
        // MariaDB IF(); built into SQLite only since 3.48 (AlmaLinux 10 ships older)
        $if = function ($c, $a, $b) { return $c ? $a : $b; };
        if (method_exists($this->pdo, 'createFunction')) $this->pdo->createFunction('IF', $if, 3);
        else $this->pdo->sqliteCreateFunction('IF', $if, 3);
        // MySQL SUBSTRING_INDEX(str, delim, count)
        $si = function ($s, $d, $n) {
            if (is_null($s)) return NULL;
            $parts = explode($d, $s);
            return implode($d, ($n >= 0) ? array_slice($parts, 0, $n) : array_slice($parts, $n));
        };
        if (method_exists($this->pdo, 'createFunction')) $this->pdo->createFunction('SUBSTRING_INDEX', $si, 3);
        else $this->pdo->sqliteCreateFunction('SUBSTRING_INDEX', $si, 3);
        $this->pdo->exec('CREATE TABLE cdr (calldate TEXT, src TEXT, dst TEXT, lastapp TEXT, lastdata TEXT,
            billsec INTEGER, disposition TEXT, channel TEXT, dstchannel TEXT)');
    }
    function add(array $rows)
    {
        $st = $this->pdo->prepare('INSERT INTO cdr VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($rows as $r) $st->execute($r);
    }
    function fetchTable($sql, $assoc = FALSE, $param = array())
    {
        $sql = preg_replace('/^\s*\(\s*SELECT/', 'SELECT', $sql);
        $sql = preg_replace('/\)\s*UNION\s*\(/', ' UNION ', $sql);
        $sql = preg_replace('/\)\s*ORDER BY calldate DESC\s*$/', ' ORDER BY calldate DESC', $sql);
        $st = $this->pdo->prepare($sql);
        $st->execute($param);
        return $st->fetchAll($assoc ? PDO::FETCH_ASSOC : PDO::FETCH_NUM);
    }
    function getFirstRowQuery($sql, $assoc = FALSE, $param = array())
    {
        $st = $this->pdo->prepare($sql);
        $st->execute($param);
        return $st->fetch($assoc ? PDO::FETCH_ASSOC : PDO::FETCH_NUM);
    }
}

$ds = '2026-11-18 00:00:00';
$de = '2026-11-18 23:59:59';
// calldate, src, dst, lastapp, lastdata, billsec, disposition, channel, dstchannel
$queueAnswered = array(
    array('2026-11-18 06:50:49', '', '7700', 'Queue', '7700,t,,,,,,,', 7, 'ANSWERED', 'PJSIP/sipp-0000000c', 'Local/7655@from-queue-0000000e;1'),
    array('2026-11-18 06:50:49', '', '7700', 'Queue', '7700,t,,,,,,,', 0, 'NO ANSWER', 'PJSIP/sipp-0000000c', 'Local/7101@from-queue-0000000f;1'),
    array('2026-11-18 06:50:49', '', '7655', 'Dial', 'PJSIP/sipp/sip:7655@172.31.0.50:5070,20', 7, 'ANSWERED', 'Local/7655@from-queue-0000000e;2', 'PJSIP/sipp-0000000d'),
);
$queueAbandoned = array(
    array('2026-11-18 06:51:02', '', '7700', 'Queue', '7700,t,,,,,,,', 7, 'NO ANSWER', 'PJSIP/sipp-0000000e', 'Local/7655@from-queue-00000010;1'),
    array('2026-11-18 06:51:02', '', '7700', 'Queue', '7700,t,,,,,,,', 7, 'NO ANSWER', 'PJSIP/sipp-0000000e', 'Local/7101@from-queue-00000011;1'),
    array('2026-11-18 06:51:02', '', '7655', 'Dial', 'PJSIP/sipp/sip:7655@172.31.0.50:5070,20', 0, 'NO ANSWER', 'Local/7655@from-queue-00000010;2', 'PJSIP/sipp-0000000f'),
    array('2026-11-18 06:51:02', '', '7101', 'Dial', 'PJSIP/7101/sip:7101@172.31.0.50:5072,15,trU(macro-auto-blkvm)', 0, 'NO ANSWER', 'Local/7101@from-queue-00000011;2', 'PJSIP/7101-00000010'),
);
$ringGroupHash = array(
    array('2026-11-18 06:51:16', '', '7600', 'Dial', 'PJSIP/7101/sip:7101@172.31.0.50:5072&Local/7655@from-internal/n,10', 7, 'NO ANSWER', 'PJSIP/sipp-00000011', 'PJSIP/7101-00000012'),
    array('2026-11-18 06:51:16', '', '7600', 'Dial', 'PJSIP/7101/sip:7101@172.31.0.50:5072&Local/7655@from-internal/n,10', 6, 'NO ANSWER', 'PJSIP/sipp-00000011', 'Local/7655@from-internal-00000012;1'),
    array('2026-11-18 06:51:16', '', '7655', 'Dial', 'PJSIP/sipp/sip:7655@172.31.0.50:5070,20', 0, 'NO ANSWER', 'Local/7655@from-internal-00000012;2', 'PJSIP/sipp-00000013'),
);

/* Report rows keyed "src>dst" => array(attempts, cause), and the row count */
function missed_report(array $rows, $ds, $de, $filter_field = '', $filter_value = '', $ext = '')
{
    $db = new SQLiteCDR();
    $db->add($rows);
    $m = new paloSantoMissedCalls($db);
    $out = array();
    $rows = $m->getCallingReport($ds, $de, $filter_field, $filter_value, $ext);   // showDataReport takes a reference
    foreach ($m->showDataReport($rows) as $r)
        $out[$r[1].'>'.$r[2]] = array($r[4], $r[5]);
    ksort($out);
    return array($out, $m->getNumCallingReport($ds, $de, $filter_field, $filter_value, $ext));
}

list($rep, $num) = missed_report($queueAbandoned, $ds, $de);
check('abandoned queue call listed once, from the caller', $rep === array('UNKNOWN>7700' => array(1, 'NO ANSWER')),
    json_encode($rep));
check('abandoned queue call counted once by getNumCallingReport', $num === 1, var_export($num, TRUE));
list($rep, $num) = missed_report($queueAnswered, $ds, $de);
check('queue call answered by one member: nothing listed', $rep === array(), json_encode($rep));
list($rep, $num) = missed_report($ringGroupHash, $ds, $de);
check('ring group with a # member: listed once, from the caller', $rep === array('UNKNOWN>7600' => array(1, 'NO ANSWER')),
    json_encode($rep));
check('ring group with a # member counted once by getNumCallingReport', $num === 1, var_export($num, TRUE));
list($rep, $num) = missed_report(array_merge($queueAnswered, $queueAbandoned, $ringGroupHash), $ds, $de);
check('all three calls: one row per caller destination',
    $rep === array('UNKNOWN>7600' => array(1, 'NO ANSWER'), 'UNKNOWN>7700' => array(1, 'NO ANSWER')), json_encode($rep));

// Existing behavior sharing the query: plain calls keep their classification
$plain = array(
    array('2026-11-18 10:00:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 0, 'NO ANSWER', 'PJSIP/1001-00000001', 'PJSIP/1002-00000002'),
    array('2026-11-18 10:01:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 0, 'BUSY', 'PJSIP/1001-00000003', 'PJSIP/1002-00000004'),
    array('2026-11-18 10:02:00', '1001', '1002', 'Dial', 'PJSIP/1002,30', 14, 'ANSWERED', 'PJSIP/1001-00000005', ''),
    array('2026-11-18 10:03:00', '1003', '1004', 'VoiceMail', 'u1004', 9, 'ANSWERED', 'PJSIP/1003-00000006', ''),
    array('2026-11-18 10:04:00', '1005', '1006', 'Hangup', '', 0, 'FAILED', 'PJSIP/1005-00000007', ''),
    array('2026-11-18 10:05:00', '1007', '7700', 'Queue', '7700,t', 20, 'ANSWERED', 'PJSIP/1007-00000008', ''),
);
list($rep, $num) = missed_report($plain, $ds, $de);
check('existing: failures before a voicemail answer counted, newest cause shown',
    isset($rep['1001>1002']) && $rep['1001>1002'] === array(3, 'NO ANSWER - VOICEMAIL'), json_encode($rep));
check('existing: VoiceMail answered is NO ANSWER - VOICEMAIL',
    isset($rep['1003>1004']) && $rep['1003>1004'] === array(1, 'NO ANSWER - VOICEMAIL'));
check('existing: FAILED Hangup kept as FAILED', isset($rep['1005>1006']) && $rep['1005>1006'] === array(1, 'FAILED'));
check('existing: queue answered by MoH but no agent is NO ANSWER', isset($rep['1007>7700']) && $rep['1007>7700'] === array(1, 'NO ANSWER'));
check('existing: getNumCallingReport counts every plain CDR row', $num === 6, var_export($num, TRUE));
// a Local ;2 leg nobody in the range dialed (Originate of a Local channel) is a caller
$orig = array(array('2026-11-18 11:00:00', '1010', '1011', 'Dial', 'PJSIP/1011,30', 0, 'NO ANSWER',
    'Local/1010@from-internal-00000020;2', 'PJSIP/1011-00000021'));
list($rep, $num) = missed_report($orig, $ds, $de);
check('existing: an originated Local ;2 caller is still listed', $rep === array('1010>1011' => array(1, 'NO ANSWER')) && $num === 1,
    json_encode($rep));
// extension restriction still applies with the member-leg exclusion
list($rep, $num) = missed_report(array_merge($queueAbandoned, $plain), $ds, $de, '', '', '1001');
check('existing: extension restriction keeps only that extension\'s calls', array_keys($rep) === array('1001>1002'), json_encode($rep));

check('no PHP warnings/notices/deprecations', empty($php_messages), implode("\n  ", array_unique($php_messages)));

echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures == 0 ? 0 : 1);
