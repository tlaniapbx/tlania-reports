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

check('no PHP warnings/notices/deprecations', empty($php_messages), implode("\n  ", array_unique($php_messages)));

echo ($failures == 0) ? "ALL PASS\n" : "$failures FAILED\n";
exit($failures == 0 ? 0 : 1);
