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
  $Id: paloSantoCDR.class.php, Fri 09 Jul 2021 05:44:33 PM EDT, nicolas@issabel.com
*/
class paloSantoCDR
{
    var $_DB;
    var $errMsg;

    /* Columnas de CDR que un filtro field_name puede buscar (asteriskcdrdb.cdr) */
    private static $_searchableFields = array(
        'src', 'dst', 'channel', 'dstchannel', 'accountcode', 'userfield', 'did',
        'clid', 'dcontext', 'lastapp', 'lastdata', 'disposition', 'uniqueid',
        'recordingfile', 'cnum', 'cnam', 'outbound_cnum', 'outbound_cnam',
        'dst_cnam', 'linkedid', 'peeraccount',
    );

    /* Alternativa cuando no se puede leer asterisk.trunks: canales que parecen
       una troncal: spans DAHDI/ZAP, y pares PJSIP (Asterisk 24), SIP, IAX, IAX2 y
       H323 (filas de CDR antiguas) cuyo nombre contiene al menos una letra.
       Aquí las troncales con nombre totalmente numérico parecen extensiones y
       los nombres de extensión con letras parecen troncales. */
    const TRUNK_REGEXP = '^(ZAP/.+|DAHDI/.+|(PJSIP|SIP|IAX|IAX2|H323)/([[:alnum:]_.]*[[:alpha:]][[:alnum:]_.]*))-';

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

    /* Tablas del esquema asterisk unidas por listarCDRs(), NULL hasta que se lean */
    private $_asteriskTables = NULL;

    /**
     * Si el esquema asterisk contiene la tabla dada. Las tablas ringgroups y
     * queues_config pertenecen a módulos opcionales de tlaniaPBX; la lista se
     * lee una vez por objeto desde information_schema. Si no se puede leer se
     * asume que las tablas están presentes (comportamiento anterior).
     */
    private function _existeTablaAsterisk($sTabla)
    {
        if (is_null($this->_asteriskTables)) {
            $r = $this->_DB->fetchTable(
                'SELECT table_name FROM information_schema.tables '.
                "WHERE table_schema = 'asterisk' AND table_name IN ('ringgroups', 'queues_config')",
                FALSE, array());
            if (is_array($r)) {
                $this->_asteriskTables = array();
                foreach ($r as $tupla) $this->_asteriskTables[] = $tupla[0];
            } else {
                $this->_asteriskTables = array('ringgroups', 'queues_config');
            }
        }
        return in_array($sTabla, $this->_asteriskTables, TRUE);
    }

    private $_trunkChannels = NULL;

    /* Prefijos de canal (PJSIP/name, SIP/name, IAX2/name) de las troncales de
     * asterisk.trunks, más si existe una troncal DAHDI/ZAP, leído una vez por
     * objeto. NULL cuando no se puede leer la tabla o no lista ninguna troncal utilizable. */
    private function _trunkChannels()
    {
        if (is_null($this->_trunkChannels)) {
            $this->_trunkChannels = FALSE;
            $r = $this->_DB->fetchTable('SELECT tech, channelid FROM asterisk.trunks', TRUE);
            if (is_array($r)) {
                $techs = array('pjsip' => 'PJSIP', 'sip' => 'SIP', 'iax' => 'IAX2', 'iax2' => 'IAX2');
                $prefixes = array(); $dahdi = FALSE;
                foreach ($r as $tupla) {
                    $tech = strtolower(trim((string)$tupla['tech']));
                    $name = trim((string)$tupla['channelid']);
                    if ($tech == 'dahdi' || $tech == 'zap') {
                        $dahdi = TRUE;
                    } elseif (isset($techs[$tech]) && $name !== '') {
                        $prefixes[$techs[$tech].'/'.$name] = TRUE;
                    }
                }
                if (count($prefixes) > 0 || $dahdi)
                    $this->_trunkChannels = array(array_keys($prefixes), $dahdi);
            }
        }
        return ($this->_trunkChannels === FALSE) ? NULL : $this->_trunkChannels;
    }

    /* Condición SQL y parámetros que hacen coincidir $sCampo con las troncales
     * configuradas (spans DAHDI/ZAP por tecnología: el número de canal no es el
     * grupo de la troncal), o NULL cuando la lista de troncales no está disponible. */
    private function _trunkConditions($sCampo)
    {
        $trunks = $this->_trunkChannels();
        if (is_null($trunks)) return NULL;
        $cond = array(); $params = array();
        foreach ($trunks[0] as $prefix) {
            $cond[] = "$sCampo LIKE ?";
            $params[] = addcslashes($prefix, '\\%_').'-%';
        }
        if ($trunks[1]) {
            $cond[] = "$sCampo REGEXP ?";
            $params[] = '^(ZAP|DAHDI)/';
        }
        return array('('.implode(' OR ', $cond).')', $params);
    }

    private function _construirWhereCDR($param, $filterLocalChannel=false)
    {
        $condSQL = array();
        $paramSQL = array();

        if (!is_array($param)) {
            $this->errMsg = '(internal) invalid parameter array';
            return array(NULL, NULL);
        }
        $notEmpty = function ($x) { return !is_null($x) && $x !== '' && $x !== array(); };
        $param = array_filter($param, $notEmpty);

        // Fecha y hora de inicio y final del rango
        $sRegFecha = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D';
        if (isset($param['date_start'])) {
            if (is_string($param['date_start']) && preg_match($sRegFecha, $param['date_start'])) {
                $condSQL[] = 'calldate >= ?';
                $paramSQL[] = $param['date_start'];
            } else {
                $this->errMsg = '(internal) Invalid start date, must be yyyy-mm-dd hh:mm:ss';
                return array(NULL, NULL);
            }
        }
        if (isset($param['date_end'])) {
            if (is_string($param['date_end']) && preg_match($sRegFecha, $param['date_end'])) {
                $condSQL[] = 'calldate <= ?';
                $paramSQL[] = $param['date_end'];
            } else {
                $this->errMsg = '(internal) Invalid end date, must be yyyy-mm-dd hh:mm:ss';
                return array(NULL, NULL);
            }
        }

        // Lista de uniqueid separados por comas
        if (isset($param['uniqueid'])) {
            $uniques = array_values(array_filter(
                array_map('trim', explode(',', (string)$param['uniqueid'])),
                function ($x) { return $x !== ''; }));
            if (count($uniques) > 0) {
                $condSQL[] = 'uniqueid IN ('.implode(', ', array_fill(0, count($uniques), '?')).')';
                $paramSQL = array_merge($paramSQL, $uniques);
            } else {
                // Una lista sin ids no coincide con ningún CDR (nunca con todo el rango)
                $condSQL[] = '1 = 0';
            }
        }
        // Estado de la llamada
        if (isset($param['status']) && $param['status'] != 'ALL') {
            $condSQL[] = 'disposition = ?';
            $paramSQL[] = $param['status'];
        }

        // Extensión de fuente o destino
        if (isset($param['extension'])) {
            $condSQL[] = <<<SQL_COND_EXTENSION
(
       src = ?
    OR dst = ?
    OR SUBSTRING_INDEX(SUBSTRING_INDEX(channel,'-',1),'/',-1) = ?
    OR SUBSTRING_INDEX(SUBSTRING_INDEX(dstchannel,'-',1),'/',-1) = ?
)
SQL_COND_EXTENSION;
            array_push($paramSQL, $param['extension'], $param['extension'],
                $param['extension'], $param['extension']);
        }

        // Grupo de timbrado
        if (isset($param['ringgroup'])) {
            $condSQL[] = 'dst = ?';
            $paramSQL[] = $param['ringgroup'];
        }

        // Dirección de la llamada
        if (isset($param['calltype']) &&
            in_array($param['calltype'], array('incoming', 'outgoing'), TRUE)) {
            $sCampo = ($param['calltype'] == 'incoming') ? 'channel' : 'dstchannel';
            $listaTroncales = array();
            if (isset($param['troncales']) && is_array($param['troncales'])) {
                $listaTroncales = array_values(array_filter($param['troncales'], 'is_string'));
            }

            // TODO: expandir troncales al estilo DAHDI/g0

            if (count($listaTroncales) > 0) {
                /* Se asume que todo canal empieza con la troncal
                   correspondiente: PJSIP/trunk1 es PJSIP/trunk1-%. Los
                   comodines de LIKE en el nombre se buscan literalmente. */
                foreach ($listaTroncales as $sTroncal) {
                    $paramSQL[] = addcslashes($sTroncal, '\\%_').'-%';
                }
                $condSQL[] = '('.implode(' OR ', array_fill(0, count($listaTroncales), "$sCampo LIKE ?")).')';
            } else {
                /* Las troncales configuradas en tlaniaPBX; solo cuando no se pueden
                 * leer, todo lo que parezca una troncal */
                $trunkCond = $this->_trunkConditions($sCampo);
                if (!is_null($trunkCond)) {
                    $condSQL[] = $trunkCond[0];
                    $paramSQL = array_merge($paramSQL, $trunkCond[1]);
                } else {
                    $condSQL[] = "$sCampo REGEXP ?";
                    $paramSQL[] = self::TRUNK_REGEXP;
                }
            }
        }

        // field_name, field_pattern
        if (isset($param['field_name']) && isset($param['field_pattern'])) {
            /* No se intenta interpretar field_pattern. Únicamente se construye
               la condición LIKE para que el campo correspondiente contenga como
               subcadena el valor de field_pattern. */
            $sCampo = $param['field_name'];
            if (!is_string($sCampo) || !preg_match('/^[a-z_]+$/D', $sCampo)
                || !in_array($sCampo, self::$_searchableFields, TRUE)) {
                $this->errMsg = '(internal) Invalid field name';
                return array(NULL, NULL);
            }
            $listaPat = array_values(array_filter(
                array_map('trim',
                    is_array($param['field_pattern'])
                        ? array_map('strval', $param['field_pattern'])
                        : explode(',', trim((string)$param['field_pattern']))),
                function ($x) { return $x !== ''; }));

            if (count($listaPat) > 0) {
                $likes = array_map(function ($s) { return '%'.$s.'%'; }, $listaPat);
                $paramSQL = array_merge($paramSQL, $likes);
                $fieldSQL = array_fill(0, count($listaPat), "$sCampo LIKE ?");

                /* Caso especial: si se especifica field_pattern=src|dst, también
                 * debe buscarse si el canal fuente o destino contiene el patrón
                 * dentro de su especificación de canal. */
                if ($sCampo == 'src' || $sCampo == 'dst') {
                    $chanexpr = ($sCampo == 'src')
                        ? "SUBSTRING_INDEX(SUBSTRING_INDEX(channel,'-',1),'/',-1)"
                        : "SUBSTRING_INDEX(SUBSTRING_INDEX(dstchannel,'-',1),'/',-1)";
                    $paramSQL = array_merge($paramSQL, $likes);
                    $fieldSQL = array_merge($fieldSQL, array_fill(0, count($listaPat), "$chanexpr LIKE ?"));
                }

                $condSQL[] = '('.implode(' OR ', $fieldSQL).')';
            }
        }

        //Filtrar los canales locales ;2 del campo channel
        if ($filterLocalChannel) {
            $condSQL[] = "channel NOT LIKE 'Local/%;2'";
        }

        // Construir fragmento completo de sentencia SQL
        $where = array(implode(' AND ', $condSQL), $paramSQL);
        if ($where[0] != '') $where[0] = 'WHERE '.$where[0];

        return $where;
    }

    /**
     * Procedimiento para listar los CDRs desde la tabla asterisk.cdr con varios
     * filtrados aplicados.
     *
     * @param   mixed   $param  Lista de parámetros de filtrado:
     *  date_start      Fecha y hora minima de la llamada, en formato 
     *                  yyyy-mm-dd hh:mm:ss. Si se omite, se lista desde la 
     *                  primera llamada.
     *  date_end        Fecha y hora máxima de la llamada, en formato 
     *                  yyyy-mm-dd hh:mm:ss. Si se omite, se lista hasta la 
     *                  última llamada.
     *  status          Estado de la llamada, guardado en el campo 'disposition'.
     *                  Si se especifica, puede ser uno de los valores siguientes:
     *                  ANSWERED, NO ANSWER, BUSY, FAILED
     *  calltype        Tipo de llamada. Se puede indicar "incoming" o "outgoing".
     *  troncales       Arreglo de troncales por el cual se debe filtrar las
     *                  llamadas según el valor almacenado en la columna 'channel'
     *                  o 'dstchannel', para calltype de tipo "incoming" o 
     *                  "outgoing", respectivamente. Se ignora si se omite un
     *                  valor para calltype.
     *  extension       Número de extensión para el cual filtrar los números. 
     *                  Este valor filtra por los campos 'src' y 'dst'.
     *  field_name
     *  field_pattern   Campo y subcadena para buscar dentro de los registros.
     *                  El valor de field_pattern puede ser un arreglo, o un
     *                  valor separado por comas, y buscará múltiples patrones.
     * @param   mixed   $limit  Máximo número de CDRs a leer, o NULL para todos
     * @param   mixed   $offset Inicio de lista de CDRs, si se especifica $limit
     *
     * @return  mixed   Estructura con los siguientes campos:
     *  total   integer     Número total de CDRs disponibles con los filtrados
     *  cdrs    mixed       Lista de los cdrs. Se devuelven los siguientes campos
     *                      en el orden en que se listan a continuación:
     *                      calldate, src, dst, channel, dstchannel, disposition, 
     *                      uniqueid, duration, billsec, accountcode
     */
    function listarCDRs($param,$limit = NULL, $offset = 0, $filterLocalChannel = false)
    {
        $resultado = array();
        list($sWhere, $paramSQL) = $this->_construirWhereCDR($param, $filterLocalChannel);
        if (is_null($sWhere)) return NULL;
        // Cuenta del total de registros recuperados
        $sPeticionSQL = 
            'SELECT COUNT(*) FROM cdr '.$sWhere;
        $r = $this->_DB->getFirstRowQuery($sPeticionSQL, FALSE, $paramSQL);
        if (!is_array($r)) {
            $this->errMsg = '(internal) Failed to count CDRs - '.$this->_DB->errMsg;
            return NULL;
        }
        //TODO: ESTO DEBERIA SER QUITADO EN UN FUTURO
        $resultado['total'] = $r[0];
        
        $resultado['cdrs'] = array();
        if ($resultado['total'] <= 0) return $resultado;

        // Nombre del ring group / cola, solo cuando existen sus tablas (opcionales)
        $bRG = $this->_existeTablaAsterisk('ringgroups');
        $bQueue = $this->_existeTablaAsterisk('queues_config');
        $sJoin = '';
        if ($bRG) $sJoin .=
            'LEFT JOIN asterisk.ringgroups '.
                'ON asteriskcdrdb.cdr.dst = asterisk.ringgroups.grpnum ';
        if ($bQueue) $sJoin .=
            'LEFT JOIN asterisk.queues_config '.
                'ON asteriskcdrdb.cdr.dst = asterisk.queues_config.extension ';
        if ($bRG && $bQueue)
            $sDescripcion = 'COALESCE(description, descr)';
        elseif ($bRG)
            $sDescripcion = 'description';
        elseif ($bQueue)
            $sDescripcion = 'descr';
        else
            $sDescripcion = 'NULL';

        // Los datos de los registros, respetando limit y offset
        $sPeticionSQL = 
            'SELECT calldate, IF(cnum<>src AND cnum <> "",cnum,src), dst, channel, dstchannel, disposition, '.
                'uniqueid, duration, billsec, accountcode, '.($bRG ? 'grpnum' : 'NULL').", $sDescripcion, ".
                'recordingfile, cnum, cnam, outbound_cnum, did, userfield '.
            'FROM cdr '.$sJoin.
            $sWhere.
            ' ORDER BY calldate DESC';
        if (!empty($limit)) {
            $sPeticionSQL .= " LIMIT ? OFFSET ?";
            array_push($paramSQL, $limit, $offset);
        }
        $resultado['cdrs'] = $this->_DB->fetchTable($sPeticionSQL, FALSE, $paramSQL);
        if (!is_array($resultado['cdrs'])) {
            $this->errMsg = '(internal) Failed to fetch CDRs - '.$this->_DB->errMsg;
            return NULL;
        }
        return $resultado;
    }

    /**
     * Procedimiento para contar los CDRs desde la tabla asterisk.cdr con varios
     * filtrados aplicados. Véase listarCDRs para los parámetros conocidos.
     *
     * @param   mixed   $param  Lista de parámetros de filtrado.
     * 
     * @return  mixed   NULL en caso de error, o número de CDRs del filtrado
     */
    function contarCDRs($param)
    {
        list($sWhere, $paramSQL) = $this->_construirWhereCDR($param);
        if (is_null($sWhere)) return NULL;

        // Cuenta del total de registros recuperados
        $sPeticionSQL = 
            'SELECT COUNT(*) FROM cdr '.$sWhere;
        $r = $this->_DB->getFirstRowQuery($sPeticionSQL, FALSE, $paramSQL);
        if (!is_array($r)) {
            $this->errMsg = '(internal) Failed to count CDRs - '.$this->_DB->errMsg;
            return NULL;
        }
        return $r[0];
    }

    // Función de compatibilidad para código antiguo
    function getNumCDR($date_start="", $date_end="", $field_name="", $field_pattern="",$status="ALL",$calltype="",$troncales=NULL, $extension="")
    {
        $param = $this->getParam($date_start,$date_end,$field_name,$field_pattern,$status,$calltype,$troncales,$extension);
        return $this->contarCDRs($param);
    }
    
    /**
     * Procedimiento para borrar los CDRs en la tabla asterisk.cdr que coincidan
     * con los filtros indicados.
     * @param   mixed   $param  Lista de parámetros de filtrado. Véase listarCDRs
     *                          para los parámetros permitidos.
     *
     * @return  bool    VERDADERO en caso de éxito, FALSO en caso de error.
     */
    function borrarCDRs($param)
    {
        list($sWhere, $paramSQL) = $this->_construirWhereCDR($param);
        if (is_null($sWhere)) return NULL;
        
        //return $sWhere . ' ' . var_dump($paramSQL); 
        // Borrado de los registros seleccionados
        $sPeticionSQL = 
            'DELETE cdr FROM cdr '.$sWhere;
        $r = $this->_DB->genQuery($sPeticionSQL, $paramSQL);
        if (!$r) {
            $this->errMsg = '(internal) Failed to delete CDRs - '.$this->_DB->errMsg;
        }
        return $r;
    }
    
    /* Procedimiento que ayuda a empaquetar los parámetros de las funciones 
     * viejas para compatibilidad */
    private function getParam($date_start="", $date_end="", $field_name="", $field_pattern="",$status="ALL",$calltype="",$troncales=NULL, $extension="")
    {
        $param = array();
        if (!empty($date_start)) $param['date_start'] = $date_start;
        if (!empty($date_end)) $param['date_end'] = $date_end;
        if (!empty($field_name)) $param['field_name'] = $field_name;
        if (!empty($field_pattern)) $param['field_pattern'] = $field_pattern;
        if (!empty($status) && $status != 'ALL') $param['status'] = $status;
        if (!empty($calltype)) $param['calltype'] = $calltype;
        if (!empty($troncales)) $param['troncales'] = $troncales;
        if (!empty($extension)) $param['extension'] = $extension;
        return $param;
    }

    // Función de compatibilidad para código antiguo
    function obtenerCDRs($limit, $offset, $date_start="", $date_end="", $field_name="", $field_pattern="",$status="ALL",$calltype="",$troncales=NULL, $extension="")
    {
        $param = $this->getParam($date_start, $date_end, $field_name, $field_pattern,$status,$calltype,$troncales, $extension);
        $r = $this->listarCDRs($param, $limit, $offset);
        return is_array($r) 
            ? array(
                'NumRecords'    =>  array($r['total']),
                'Data'          =>  $r['cdrs'],
                )
            : NULL;
    }

    // Función de compatibilidad para código antiguo
    function Delete_All_CDRs($date_start="", $date_end="", $field_name="", $field_pattern="",$status="ALL",$calltype="",$troncales=NULL, $extension="")
    {
        $param = $this->getParam($date_start, $date_end, $field_name, $field_pattern,$status,$calltype,$troncales, $extension);
        return $this->borrarCDRs($param);
    }
}
?>
