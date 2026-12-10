<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-21.
 *
 * SPDX-FileCopyrightText: Copyright (c) 2021 Issabel Foundation
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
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
  $Id: paloSantoMissedCalls.class.php, Thu 20 May 2021 08:16:12 AM EDT, nicolas@issabel.com
*/
class paloSantoMissedCalls{
    var $_DB;
    var $errMsg;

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
                // debo llenar alguna variable de error
            } else {
                // debo llenar alguna variable de error
            }
        }
    }

    /* Columnas aceptadas por el filtro de origen/destino. El valor nunca se
     * interpola a menos que esté en esta lista. */
    static $allowedFilterFields = array('src', 'dst');

    /* Aplicaciones (en mayúsculas) cuyas filas de CDR participan en el reporte. Con
     * el dialplan de tlaniaPBX basado en Gosub, el CDR con puente conserva lastapp Dial;
     * los ring groups marcan canales Local (lastapp Dial); las colas conservan Queue. Una llamada a
     * una extensión ocupada o inalcanzable termina en Busy o Congestion (T5-02). */
    static $reportApps = array('DIAL', 'HANGUP', 'VOICEMAIL', 'QUEUE', 'BUSY', 'CONGESTION');

    /**
     * Devuelve el campo de filtro si es un nombre de columna permitido, NULL en otro caso.
     */
    static function sanitizeFilterField($filter_field)
    {
        $filter_field = is_string($filter_field) ? trim($filter_field) : '';
        return in_array($filter_field, self::$allowedFilterFields, TRUE) ? $filter_field : NULL;
    }

    /**
     * El valor del filtro como cadena; cualquier otra cosa (un array de
     * filter_value[]=x, NULL) es un filtro vacío.
     */
    static function sanitizeFilterValue($filter_value)
    {
        return is_string($filter_value) ? $filter_value : '';
    }

    /**
     * Construye el fragmento WHERE y los parámetros del filtro de origen/destino
     * y la restricción viewany. El alias de la tabla prefija las columnas.
     */
    private function _buildConditions($alias, $filter_field, $filter_value, $sExtension, $withFilter = TRUE)
    {
        $cond = array();
        $param = array();
        $p = ($alias == '') ? '' : "$alias.";
        $filter_field = self::sanitizeFilterField($filter_field);
        if ($withFilter && !is_null($filter_field) && "$filter_value" !== '') {
            $cond[] = "{$p}{$filter_field} LIKE ?";
            $param[] = "$filter_value%";
        }
        $sExtension = trim((string)$sExtension);
        if ($sExtension !== '') {
            $cond[] = "({$p}src = ? OR {$p}dst = ?".
                " OR SUBSTRING_INDEX(SUBSTRING_INDEX({$p}channel,'-',1),'/',-1) = ?".
                " OR SUBSTRING_INDEX(SUBSTRING_INDEX({$p}dstchannel,'-',1),'/',-1) = ?)";
            array_push($param, $sExtension, $sExtension, $sExtension, $sExtension);
        }
        return array($cond, $param);
    }

    /* Además excluye las llamadas a códigos de función (*30, *31, *60...): las contesta el propio
     * PBX en un contexto app-* y el CDR guarda como destino la tecla marcada en el menú, así que no
     * son llamadas perdidas a una extensión (T5-05). COALESCE conserva las filas sin dcontext.
     * Los códigos que el dialplan incluye en from-internal (Jefe-Secretaria *153/*154) guardan
     * dcontext from-internal: un destino que empieza con «*» es un código de función en cualquier
     * contexto. */
    private function _appCondition($alias)
    {
        $p = ($alias == '') ? '' : "$alias.";
        return "UPPER(TRIM({$p}lastapp)) IN ('".implode("','", self::$reportApps)."')".
            " AND COALESCE({$p}dcontext, '') NOT LIKE 'app-%'".
            " AND TRIM(COALESCE({$p}dst, '')) NOT LIKE '*%'";
    }

    /* Condición SQL para una llamada que contestó una persona: Dial o Queue
     * contestado con tiempo facturable y con puente a un canal (dstchannel definido).
     * Un Dial contestado por el buzón de voz no tiene dstchannel y no es un éxito.
     * COALESCE mantiene la condición TRUE/FALSE (nunca NULL) para que NOT() funcione. */
    private function _successCondition($alias)
    {
        $p = ($alias == '') ? '' : "$alias.";
        return "({$p}disposition = 'ANSWERED' AND {$p}billsec > 0".
            " AND UPPER(TRIM({$p}lastapp)) IN ('DIAL', 'QUEUE') AND COALESCE({$p}dstchannel, '') <> '')";
    }

    /* Condición SQL que excluye las patas de miembros de una llamada: un canal Local/...;2
     * cuyo lado ;1 fue marcado por otra fila de CDR en el rango (miembros de cola
     * mediante Local/x@from-queue, miembros de ring group "#" mediante
     * Local/x@from-internal). Las filas propias del llamante ya representan la
     * llamada. Un Local ;2 que nadie marcó (Originate) es un llamante real.
     * Parámetros: el rango de fechas, dos veces. */
    private function _notMemberLegCondition($alias)
    {
        $p = ($alias == '') ? 'cdr.' : "$alias.";
        // IN sin correlación: MariaDB materializa una sola vez los ;1 marcados en el rango. Con un
        // EXISTS correlacionado (dstchannel no tiene índice) cada Local ;2 recorría el rango completo,
        // y un mes con decenas de miles de filas excedía el tiempo de espera del servidor web (REP-017).
        // COALESCE mantiene la condición TRUE/FALSE con un channel NULL, como el EXISTS: NULL IN (...)
        // es NULL y NOT() descartaría la fila.
        return "NOT (COALESCE({$p}channel, '') LIKE 'Local/%;2' AND CONCAT(SUBSTR({$p}channel, 1, LENGTH({$p}channel) - 2), ';1')".
            " IN (SELECT leg.dstchannel FROM cdr leg WHERE leg.calldate BETWEEN ? AND ?".
            " AND leg.dstchannel LIKE 'Local/%;1'))";
    }

    /* Columnas que identifican un intento de llamada: una llamada que suena en varios
     * miembros (cola, ring group) deja una fila por miembro en el canal del
     * llamante; cuentan una sola vez. */
    private function _attemptGroup($alias)
    {
        $p = ($alias == '') ? '' : "$alias.";
        return "{$p}calldate, {$p}src, {$p}dst, {$p}lastapp, {$p}channel";
    }

    function getNumCallingReport($date_start, $date_end, $filter_field, $filter_value, $sExtension)
    {
        list($cond, $param) = $this->_buildConditions('', $filter_field, $filter_value, $sExtension);
        array_unshift($param, $date_start, $date_end);
        array_push($param, $date_start, $date_end);
        $where = (count($cond) > 0) ? ' AND '.implode(' AND ', $cond) : '';
        $query = 'SELECT COUNT(*) FROM (SELECT 1 FROM cdr WHERE '.$this->_appCondition('').
            " AND calldate >= ? AND calldate <= ?$where AND ".$this->_notMemberLegCondition('').
            ' GROUP BY '.$this->_attemptGroup('').') attempts';
        $result = $this->_DB->getFirstRowQuery($query, FALSE, $param);

        if (!is_array($result)) {
            $this->errMsg = $this->_DB->errMsg;
            return 0;
        }
        return (int)$result[0];
    }

    function getCallingReport($date_start, $date_end, $filter_field, $filter_value, $sExtension)
    {
        // Las llamadas exitosas se restringen solo por extensión: un éxito en
        // cualquier dirección reinicia el conteo de fallos del par.
        list($succCond, $succParam) = $this->_buildConditions('', $filter_field, $filter_value, $sExtension, FALSE);
        list($mainCond, $mainParam) = $this->_buildConditions('cdr', $filter_field, $filter_value, $sExtension);
        $succWhere = (count($succCond) > 0) ? ' AND '.implode(' AND ', $succCond) : '';
        $mainWhere = (count($mainCond) > 0) ? implode(' AND ', $mainCond) : '1';
        $succ = $this->_successCondition('');
        $mainSucc = $this->_successCondition('cdr');
        $apps = $this->_appCondition('cdr');
        $notLeg = $this->_notMemberLegCondition('cdr');
        $attempt = $this->_attemptGroup('cdr');

        $paramSQL = array_merge(
            array($date_start, $date_end), $succParam,
            $mainParam, array($date_start, $date_end), array($date_start, $date_end),
            array($date_start, $date_end), $succParam);

        // succ_cdr: la última llamada exitosa de cada par sin orden (A->B y B->A son el mismo par,
        // como en showDataReport), unida por igualdad sobre LEAST/GREATEST. Con un ON con OR MariaDB
        // comparaba cada intento con cada par (block nested loop) y un mes de CDR tardaba más de un
        // minuto (REP-017); con la igualdad busca el par por llave en la tabla derivada.
        // UNION es necesario porque MySQL carece de FULL OUTER JOIN
        $sql = <<<SQL_MISSING_CALLS
(SELECT
    cdr.calldate,
    IF(TRIM(cdr.src) = '', 'UNKNOWN', TRIM(cdr.src)) AS src,
    IF(TRIM(cdr.dst) = '', 'UNKNOWN', TRIM(cdr.dst)) AS dst,
    UCASE(TRIM(cdr.lastapp)) AS lastapp,
    MAX(UCASE(TRIM(cdr.lastdata))) AS lastdata,
    MAX(cdr.billsec) AS billsec,
    MAX(UCASE(TRIM(cdr.disposition))) AS disposition,
    MAX(cdr.dstchannel) AS dstchannel,
    MAX(succ_cdr.maxcalldate) AS maxcalldate
FROM cdr
LEFT JOIN (
    SELECT LEAST(src, dst) AS pair_a, GREATEST(src, dst) AS pair_b, MAX(calldate) AS maxcalldate
    FROM cdr
    WHERE $succ AND calldate BETWEEN ? AND ?$succWhere
    GROUP BY LEAST(src, dst), GREATEST(src, dst)
) succ_cdr ON succ_cdr.pair_a = LEAST(cdr.src, cdr.dst) AND succ_cdr.pair_b = GREATEST(cdr.src, cdr.dst)
WHERE $mainWhere
    AND cdr.calldate BETWEEN ? AND ?
    AND $apps
    AND $notLeg
    AND (NOT $mainSucc)
    AND (succ_cdr.maxcalldate IS NULL OR cdr.calldate > succ_cdr.maxcalldate)
GROUP BY $attempt
)
UNION
(
SELECT
    NULL AS calldate,
    IF(TRIM(cdr.src) = '', 'UNKNOWN', TRIM(cdr.src)) AS src,
    IF(TRIM(cdr.dst) = '', 'UNKNOWN', TRIM(cdr.dst)) AS dst,
    NULL,
    NULL,
    NULL,
    NULL,
    NULL,
    MAX(calldate) AS maxcalldate
FROM cdr
WHERE $succ AND calldate BETWEEN ? AND ?$succWhere
GROUP BY src, dst
)
ORDER BY calldate DESC
SQL_MISSING_CALLS;
        $result = $this->_DB->fetchTable($sql, TRUE, $paramSQL);

        if (!is_array($result)) {
            $this->errMsg = $this->_DB->errMsg;
            return array();
        }

        return $result;
    }

    /**
     * Clasifica una fila de CDR. Devuelve NULL cuando la llamada fue contestada por una
     * persona, en otro caso la causa de fallo sin traducir. Las comparaciones de aplicación y
     * disposición no distinguen mayúsculas.
     */
    static function classifyCall($lastapp, $disposition, $billsec, $dstchannel = '')
    {
        $lastapp = strtoupper(trim((string)$lastapp));
        $disposition = strtoupper(trim((string)$disposition));
        $billsec = (int)$billsec;
        $dstchannel = trim((string)$dstchannel);

        if ($disposition == 'ANSWERED' && $billsec > 0 && $dstchannel != '' &&
            ($lastapp == 'DIAL' || $lastapp == 'QUEUE')) {
            return NULL;
        }
        if ($disposition == 'BUSY') {
            // La extensión estaba ocupada (aplicación Busy o Dial que devolvió BUSY)
            return 'BUSY';
        }
        if ($lastapp == 'DIAL' && $billsec == 0 && in_array($disposition, array('NO ANSWER', 'ANSWERED'))) {
            return 'NO ANSWER';
        }
        if ($lastapp == 'QUEUE') {
            // La cola contestó al llamante (música en espera) pero ningún agente la tomó
            return 'NO ANSWER';
        }
        if (($lastapp == 'HANGUP' || $lastapp == 'VOICEMAIL' || $lastapp == 'DIAL') && $billsec > 0 && $disposition == 'ANSWERED') {
            // Dial contestado sin canal con puente: atendido por el buzón de voz
            return 'NO ANSWER - VOICEMAIL';
        }
        return ($disposition == '') ? 'UNKNOWN' : $disposition;
    }

    /**********************************************************************************/
    /*    Manejo de estados:
	  1)    ext1 => call => ext2   
			* lastapp = Dial
			* billsec != 0
			* disposition = ANSWERED
			* status = CONTESTADA
	  2)	ext1 => call => ext2
			* lastapp = Dial
			* billsec = 0
			* disposition = NO ANSWER
			* status = NO CONTESTADA SIN DEJAR VOICEMAIL
	  3)	ext1 => call => ext2
			* lastapp = Hangup
			* billsec <> 0
			* disposition = ANSWERED
			* status = NO CONTESTADA Y DEJANDO VOICEMAIL
	  4)	ext1 => call => ext2
			* lastapp = VoiceMail
			* billsec <> 0
			* disposition = ANSWERED
			* status = NO CONTESTADA Y COLGANDO CUANDO ENTRA EN EL VOICEMAIL
	  5)    ext1 => call => ext2
			* lastapp = Dial
			* billsec = 0
			* disposition = ANSWERED
			* status = SE CONTESTA UNAS MILESIMAS DE SEGUNDOS ANTES DE CERRAR
	  6)	ext1 => call => ext2
			* lastapp = Hangup
			* billsec = 0
			* disposition = BUSY
			* status = SE CONTESTA UNAS MILESIMAS DE SEGUNDOS ANTES DE CERRAR
    /*
    /* funcion que recibe el arreglo de datos de llamadas y retorna el arreglo con los
    /* datos que seran mostrados en el reporte
    /**********************************************************************************/

    function showDataReport(&$arrData)
    {
     	/* El recordset en $arrData contiene los CDRs de interés, en orden de
         * fecha de CDR descendente. El reporte a producir debe de tener una
         * fila por cada combinación de número fuente y número destino para el
         * cual, posterior a la última llamada exitosa entre los dos números
         * (en cualquier sentido), la fuente haya intentado llamar al destino
         * y fallado. Se lleva la cuenta del número de intentos, así como la
         * fecha y razón de fallo del último intento. */
        
        /* PASO 1: se recolecta la fecha de la llamada exitosa más reciente 
         * entre una fuente y un destino. Para este paso A-->B y B-->A son 
         * igualmente válidos. Se asume que calldate está en formato 
         * yyyy-mm-dd hh:mm:ss y que por lo tanto la comparación de cadena es
         * idéntica a la comparación cronológica. */
        $llamadasExitosas = array();
        foreach ($arrData as $tupla) {
            
        	// Esto asume ordenamiento descendiente por calldate
            if ($tupla['src'] < $tupla['dst']) {
            	$k1 = $tupla['src'];
                $k2 = $tupla['dst'];
            } else {
                $k1 = $tupla['dst'];
                $k2 = $tupla['src'];
            }
            if (!is_null($tupla['maxcalldate'])) {
                if (!(isset($llamadasExitosas[$k1]) && isset($llamadasExitosas[$k1][$k2]) && $tupla['maxcalldate'] < $llamadasExitosas[$k1][$k2])) {
                    $llamadasExitosas[$k1][$k2] = $tupla['maxcalldate'];
                }
            }
        }
        
        /* PASO 2: se buscan todas las llamadas fallidas posteriores a la última
         * llamada exitosa anotada, o que no hayan tenido llamada exitosa en el
         * intervalo. */
        $reportPos = array();
        $report = array();
        foreach ($arrData as $tupla) if (!is_null($tupla['calldate'])) {
            $cause = self::classifyCall($tupla['lastapp'], $tupla['disposition'],
                $tupla['billsec'], isset($tupla['dstchannel']) ? $tupla['dstchannel'] : '');
            if (!is_null($cause)) {
        		// Buscar fecha de la última llamada exitosa, si existe
                $src = $tupla['src'];
                $dst = $tupla['dst'];
                if ($src < $dst) {
                    $k1 = $src;
                    $k2 = $dst;
                } else {
                    $k1 = $dst;
                    $k2 = $src;
                }
                $llamada_exitosa = NULL;
                if (isset($llamadasExitosas[$k1]) && isset($llamadasExitosas[$k1][$k2]))
                    $llamada_exitosa = $llamadasExitosas[$k1][$k2];
                
                if (is_null($llamada_exitosa) || $llamada_exitosa < $tupla['calldate']) {
                	// Este CDR debe contribuir al reporte de llamadas fallidas
                    if (!isset($reportPos[$src]) || !isset($reportPos[$src][$dst])) {
                        $failcause = _tr($cause);
                    	$reportPos[$src][$dst] = count($report);
                        $report[] = array(
                            date('Y-m-d H:i:s', strtotime($tupla['calldate'])),
                            (($src == 'UNKNOWN') ? _tr('UNKNOWN') : $src),
                            (($dst == 'UNKNOWN') ? _tr('UNKNOWN') : $dst),
                            $this->getTimeToLastCall($tupla['calldate']),   // tiempo desde fallo más reciente hasta ahora
                            0,      // Número de fallas
                            $failcause,
                        );
                    }
                    $report[$reportPos[$src][$dst]][4]++;   // Contador de fallas
                }
        	}
        }
        return $report;
    }

    /**********************************************************************************/
    /* Escala de tiempos en seguntos:
    /*		1 minuto => 60 segundos
    /*		1 hora   => 3600 segundos
    /*		1 dia    => 86400 segundos
    /*		1 mes	 => 2592000 segundos
    /*		1 año	 => 31104000 segundos
    /**********************************************************************************/
    private function getTimeToLastCall($time)
    {
	$anios    = "";
	$meses    = "";
	$dias     = "";
	$horas    = "";
	$minutos  = "";
	$segundos = "";
	$result   = "";
	$now = strtotime(date('Y-m-d H:i:s'));
	$time = $now - strtotime($time);
	if($time >= 31104000){//esta en años
	    //convirtiendo segundos en años
	    $anios    = ($time/31104000);
	    //convirtiendo años decimales a meses
	    $meses    = ($anios - floor($anios)) * 12;
	    //convirtiendo meses decimales a dias
	    $dias     = ($meses - floor($meses)) * 30;
	    //convirtiendo dias decimales a horas
	    $horas    = ($dias - floor($dias)) * 24;
	    //convirtiendo horas decimales a minutos
	    $minutos  = ($horas - floor($horas)) * 60;
	    //convirtiendo minutos decimales a segundos
	    $segundos = ($minutos - floor($minutos)) * 60;
	    $result   = floor($anios)." "._tr("year(s)")." ".floor($meses)." "._tr("month(s)")." ".floor($dias)." "._tr("day(s)")." ".floor($horas)." "._tr("hour(s)")." ".floor($minutos)." "._tr("minute(s)")." ".floor($segundos)." "._tr("second(s)");
	}elseif($time < 31104000 && $time >= 2592000){//esta en meses
	    //convirtiendo segundos a meses
	    $meses    = ($time/2592000);
	    //convirtiendo meses decimales a dias
	    $dias     = ($meses - floor($meses)) * 30;
	    //convirtiendo dias decimales a horas
	    $horas    = ($dias - floor($dias)) * 24;
	    //convirtiendo horas decimales a minutos
	    $minutos  = ($horas - floor($horas)) * 60;
	    //convirtiendo minutos decimales a segundos
	    $segundos = ($minutos - floor($minutos)) * 60;
	    $result   = floor($meses)." "._tr("month(s)")." ".floor($dias)." "._tr("day(s)")." ".floor($horas)." "._tr("hour(s)")." ".floor($minutos)." "._tr("minute(s)")." ".floor($segundos)." "._tr("second(s)");
	}elseif($time < 2592000 && $time >= 86400){//esta en dias
	    //convirtiendo segundos a dias
	    $dias     = ($time/86400);
	    //convirtiendo dias decimales a horas
	    $horas    = ($dias - floor($dias)) * 24;
	    //convirtiendo horas decimales a minutos
	    $minutos  = ($horas - floor($horas)) * 60;
	    //convirtiendo minutos decimales a segundos
	    $segundos = ($minutos - floor($minutos)) * 60;
	    $result   = floor($dias)." "._tr("day(s)")." ".floor($horas)." "._tr("hour(s)")." ".floor($minutos)." "._tr("minute(s)")." ".floor($segundos)." "._tr("second(s)");
	}elseif($time < 86400 && $time >= 3600){//esta en horas
	    //convirtiendo segundos a horas
	    $horas    = ($time/3600);
	    //convirtiendo horas decimales a minutos
	    $minutos  = ($horas - floor($horas)) * 60;
	    //convirtiendo minutos decimales a segundos
	    $segundos = ($minutos - floor($minutos)) * 60;
	    $result   = floor($horas)." "._tr("hour(s)")." ".floor($minutos)." "._tr("minute(s)")." ".floor($segundos)." "._tr("second(s)");
	}elseif($time < 3600 && $time >= 60){//esta en minutos
	    //convirtiendo segundos a minutos
	    $minutos  = ($time/60);
	    //convirtiendo minutos decimales a segundos
	    $segundos = ($minutos - floor($minutos)) * 60;
	    $result   = floor($minutos)." "._tr("minute(s)")." ".floor($segundos)." "._tr("second(s)");
	}else{//esta en segundo
	    $result   = floor($time)." "._tr("second(s)");
	}
	return $result;
    }

    function getDataByPagination($arrData, $limit, $offset)
    {
        $limit = max(0, (int)$limit);
        $offset = max(0, (int)$offset);
        return array_slice(array_values($arrData), $offset, $limit);
    }
}
?>
