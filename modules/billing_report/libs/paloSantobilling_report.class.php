<?php
  /* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 4.0                                                  |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
  | Copyright (c) 2021 Issabel Foundation                                |
  | Copyright (c) 2006 Palosanto Solutions S. A.                         |
  +----------------------------------------------------------------------+
  | The contents of this file are subject to the General Public License  |
  | (GPL) Version 2 (the "License"); you may not use this file except in |
  | compliance with the License. You may obtain a copy of the License at |
  | http://www.opensource.org/licenses/gpl-license.php                   |
  |                                                                      |
  | Software distributed under the License is distributed on an "AS IS"  |
  | basis, WITHOUT WARRANTY OF ANY KIND, either express or implied. See  |
  | the License for the specific language governing rights and           |
  | limitations under the License.                                       |
  +----------------------------------------------------------------------+
  | The Initial Developer of the Original Code is PaloSanto Solutions    |
  +----------------------------------------------------------------------+
  $Id: paloSantobilling_report.class.php, Thu 20 May 2021 03:37:42 PM EDT, nicolas@issabel.com
*/

/**
 * Billing report data source.
 *
 * CDRs are read from the MariaDB table asteriskcdrdb.cdr (the connection given
 * to the constructor); rates come from rate.db and are applied in PHP, so the
 * report no longer depends on the cdr_sqlite3_custom SQLite CDR copy that
 * issabelPBX does not configure. Outgoing calls are the answered calls whose
 * dstchannel belongs to a billing capable trunk (Billing Setup), for example
 * "PJSIP/<trunk>-0000002a", "SIP/<trunk>-…", "IAX2/<trunk>-…" or "DAHDI/<n>-…".
 */
class paloSantobilling_report {
    var $_DB;
    var $errMsg;

    // Filter fields applied in SQL, with their comparison
    private static $sqlFilters = array(
        'src'         => array('src = ?', FALSE),
        'dst'         => array('dst LIKE ?', TRUE),
        'dstchannel'  => array('dstchannel LIKE ?', TRUE),
        'accountcode' => array('accountcode = ?', FALSE),
    );

    function __construct(&$pDB)
    {
        // Se recibe como parámetro una referencia a una conexión paloDB
        if (is_object($pDB)) {
            $this->_DB =& $pDB;
            $this->errMsg = $this->_DB->errMsg;
        } else {
            $dsn = (string)$pDB;
            $this->_DB = new paloDB($dsn);
            if (!$this->_DB->connStatus) {
                $this->errMsg = $this->_DB->errMsg;
            }
        }
    }

    /**
     * Map the billing trunks to the channel prefixes that identify them.
     *
     * @param   array   $troncales  paloTrunk::getExtendedTrunksBill() result
     *                              (DAHDI groups already expanded to DAHDI/<n>)
     * @param   mixed   $grupos     DAHDI channel => group, filled by the same call
     *
     * @return  array   channel prefix ("PJSIP/trunk") => trunk name used by the
     *                  rates ("PJSIP/trunk", or "DAHDI/g<group>" for DAHDI ports)
     */
    static function buildTrunkMap($troncales, $grupos)
    {
        $map = array();
        if (!is_array($troncales)) return $map;
        foreach ($troncales as $troncal) {
            if (!is_string($troncal) || $troncal === '') continue;
            $rateTrunk = $troncal;
            if (preg_match('!^DAHDI/(\d+)$!D', $troncal, $regs) &&
                is_array($grupos) && isset($grupos[(int)$regs[1]])) {
                $rateTrunk = 'DAHDI/g'.$grupos[(int)$regs[1]];
            }
            $map[$troncal] = $rateTrunk;
        }
        return $map;
    }

    /**
     * Billing trunk (rate trunk name) of a CDR dstchannel, or NULL. A channel
     * belongs to a trunk when it is "<trunk>-<suffix>"; the longest trunk wins.
     */
    static function rateTrunkForChannel($dstchannel, $trunkMap)
    {
        $best = NULL; $bestLen = -1;
        foreach ($trunkMap as $prefix => $rateTrunk) {
            $prefix = (string)$prefix;
            $len = strlen($prefix);
            if ($len > $bestLen && strncasecmp((string)$dstchannel, $prefix.'-', $len + 1) == 0) {
                $best = $rateTrunk; $bestLen = $len;
            }
        }
        return $best;
    }

    // Escape LIKE wildcards; MariaDB uses backslash as the default LIKE escape
    static function escapeLike($s)
    {
        return str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), (string)$s);
    }

    /**
     * Build the WHERE clause and its parameters for answered outgoing calls.
     *
     * @param   string  $start_date yyyy-mm-dd hh:mm:ss
     * @param   string  $end_date   yyyy-mm-dd hh:mm:ss
     * @param   string  $filter_field   src, dst, dstchannel, accountcode or duration
     * @param   string  $filter_value   value for the text filters
     * @param   int     $time       billsec for the duration filter
     * @param   array   $trunkMap   buildTrunkMap() result
     *
     * @return  mixed   array(sql, params), or NULL on invalid input
     */
    function buildWhere($start_date, $end_date, $filter_field, $filter_value, $time, $trunkMap)
    {
        $sRegFecha = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D';
        if (!is_string($start_date) || !preg_match($sRegFecha, $start_date) ||
            !is_string($end_date) || !preg_match($sRegFecha, $end_date)) {
            $this->errMsg = '(internal) Invalid date, must be yyyy-mm-dd hh:mm:ss';
            return NULL;
        }
        if (!is_array($trunkMap) || count($trunkMap) == 0) {
            $this->errMsg = _tr('No billing capable trunks are configured');
            return NULL;
        }
        $cond = array("disposition = 'ANSWERED'", 'calldate >= ?', 'calldate <= ?');
        $param = array($start_date, $end_date);

        $trunkCond = array();
        foreach (array_keys($trunkMap) as $prefix) {
            $trunkCond[] = 'dstchannel LIKE ?';
            $param[] = self::escapeLike($prefix).'-%';
        }
        $cond[] = '('.implode(' OR ', $trunkCond).')';

        if ($filter_field == 'duration') {
            if (is_int($time) || ctype_digit((string)$time)) {
                $cond[] = 'billsec = ?';
                $param[] = (int)$time;
            }
        } elseif (is_string($filter_field) && isset(self::$sqlFilters[$filter_field]) && is_string($filter_value) && $filter_value !== '') {
            list($sql, $bLike) = self::$sqlFilters[$filter_field];
            $cond[] = $sql;
            $param[] = $bLike ? '%'.self::escapeLike($filter_value).'%' : $filter_value;
        }
        return array('WHERE '.implode(' AND ', $cond), $param);
    }

    /**
     * Answered outgoing CDRs, oldest first.
     *
     * @return  mixed   NULL on error, or list of rows with keys calldate, src,
     *                  dst, dstchannel, billsec, accountcode
     */
    function getOutgoingCDRs($start_date, $end_date, $filter_field, $filter_value, $time, $trunkMap)
    {
        $where = $this->buildWhere($start_date, $end_date, $filter_field, $filter_value, $time, $trunkMap);
        if (is_null($where)) return NULL;
        $sql = 'SELECT calldate, src, dst, dstchannel, billsec, accountcode FROM cdr '.
            $where[0].' ORDER BY calldate';
        $result = $this->_DB->fetchTable($sql, TRUE, $where[1]);
        if (!is_array($result)) {
            $this->errMsg = $this->_DB->errMsg;
            return NULL;
        }
        return $result;
    }

    /**
     * Every rate of rate.db, including closed ones (needed for rate history).
     */
    static function getRates($pDBRate)
    {
        $result = $pDBRate->fetchTable(
            'SELECT id, name, prefix, rate, rate_offset, trunk, estado, '.
            'fecha_creacion, fecha_cierre, hided_digits FROM rate', TRUE);
        return is_array($result) ? $result : array();
    }

    // Rate row in force at $calldate (yyyy-mm-dd hh:mm:ss)
    private static function rateValidAt($rate, $calldate)
    {
        $ini = isset($rate['fecha_creacion']) ? (string)$rate['fecha_creacion'] : '';
        $fin = isset($rate['fecha_cierre']) ? (string)$rate['fecha_cierre'] : '';
        if ($ini !== '' && strcmp($calldate, $ini) < 0) return FALSE;
        if ($fin !== '') return strcmp($calldate, $fin) < 0;
        // A deactivated rate without a closing date is no longer in force
        return !isset($rate['estado']) || $rate['estado'] == '' || $rate['estado'] == 'activo';
    }

    /**
     * Rate to apply to a call: the longest prefix of $number defined for
     * $trunk and in force at $calldate; the most recent one on ties.
     * Falls back to the Default rate in force at $calldate, then to
     * $defaultRate (settings default_rate/default_rate_offset).
     *
     * @return  array   name, rate, offset, digits, default (bool)
     */
    static function findRate($rates, $number, $trunk, $calldate, $defaultRate)
    {
        $best = NULL;
        $default = NULL;
        $number = (string)$number;
        foreach ($rates as $rate) {
            if (!self::rateValidAt($rate, $calldate)) continue;
            $prefix = (string)$rate['prefix'];
            if ($rate['name'] == 'Default' && $prefix === '') {
                if (is_null($default) || strcmp((string)$rate['fecha_creacion'], (string)$default['fecha_creacion']) > 0)
                    $default = $rate;
                continue;
            }
            if ($prefix === '' || is_null($trunk) || (string)$rate['trunk'] !== $trunk) continue;
            if (strncmp($number, $prefix, strlen($prefix)) != 0) continue;
            if (is_null($best) || strlen($prefix) > strlen($best['prefix']) ||
                (strlen($prefix) == strlen($best['prefix']) &&
                 strcmp((string)$rate['fecha_creacion'], (string)$best['fecha_creacion']) > 0)) {
                $best = $rate;
            }
        }
        if (!is_null($best)) {
            return array('name' => $best['name'], 'rate' => (float)$best['rate'],
                'offset' => (float)$best['rate_offset'], 'digits' => (int)$best['hided_digits'],
                'default' => FALSE);
        }
        if (!is_null($default)) {
            return array('name' => _tr('default'), 'rate' => (float)$default['rate'],
                'offset' => (float)$default['rate_offset'], 'digits' => (int)$default['hided_digits'],
                'default' => TRUE);
        }
        return array('name' => _tr('default'),
            'rate' => isset($defaultRate['rate']) ? (float)$defaultRate['rate'] : 0.0,
            'offset' => isset($defaultRate['rate_offset']) ? (float)$defaultRate['rate_offset'] : 0.0,
            'digits' => 0, 'default' => TRUE);
    }

    // Replace the last $digits characters of $number with '*'
    static function hideDigits($number, $digits)
    {
        $number = (string)$number;
        $digits = (int)$digits;
        if ($digits <= 0) return $number;
        $len = strlen($number);
        if ($digits >= $len) return str_repeat('*', $len);
        return substr($number, 0, $len - $digits).str_repeat('*', $digits);
    }

    /**
     * Apply the rates to the CDR rows.
     *
     * @return  array   One row per call: Date, Rate_applied, Rate_value, Offset,
     *                  Src, Destination (digits hidden), Dst_channel,
     *                  accountcode, duration, cost
     */
    static function applyRates($cdrs, $rates, $trunkMap, $defaultRate)
    {
        $rows = array();
        foreach ($cdrs as $cdr) {
            $trunk = self::rateTrunkForChannel($cdr['dstchannel'], $trunkMap);
            $rate = self::findRate($rates, $cdr['dst'], $trunk, (string)$cdr['calldate'], $defaultRate);
            $billsec = (int)$cdr['billsec'];
            $rows[] = array(
                'Date'          => $cdr['calldate'],
                'Rate_applied'  => $rate['name'],
                'Rate_value'    => $rate['rate'],
                'Offset'        => $rate['offset'],
                'Src'           => $cdr['src'],
                'Destination'   => self::hideDigits($cdr['dst'], $rate['digits']),
                'Dst_channel'   => $cdr['dstchannel'],
                'accountcode'   => $cdr['accountcode'],
                'duration'      => $billsec,
                'cost'          => (($billsec / 60) * $rate['rate']) + $rate['offset'],
            );
        }
        return $rows;
    }

    // Filters that depend on the applied rate (rate_applied, rate_value)
    static function filterByRate($rows, $filter_field, $filter_value)
    {
        if (!is_string($filter_value) || $filter_value === '') return $rows;
        if ($filter_field == 'rate_applied') {
            return array_values(array_filter($rows, function ($r) use ($filter_value) {
                return stripos((string)$r['Rate_applied'], $filter_value) !== FALSE;
            }));
        }
        if ($filter_field == 'rate_value') {
            if (!is_numeric($filter_value)) return array();
            return array_values(array_filter($rows, function ($r) use ($filter_value) {
                return abs((float)$r['Rate_value'] - (float)$filter_value) < 0.0000001;
            }));
        }
        return $rows;
    }

    /**
     * Complete report: CDRs with the rates applied and every filter done.
     *
     * @return  mixed   NULL on error, or list of rows (see applyRates)
     */
    function obtainReport($start_date, $end_date, $filter_field, $filter_value, $time,
        $trunkMap, $rates, $defaultRate)
    {
        $cdrs = $this->getOutgoingCDRs($start_date, $end_date, $filter_field, $filter_value, $time, $trunkMap);
        if (!is_array($cdrs)) return NULL;
        $rows = self::applyRates($cdrs, $rates, $trunkMap, $defaultRate);
        return self::filterByRate($rows, $filter_field, $filter_value);
    }
}
?>
