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
 * SPDX-FileCopyrightText: Copyright (c) 2006 Palosanto Solutions S. A.
 * SPDX-FileCopyrightText: The Initial Developer of the Original Code is PaloSanto Solutions
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-only
 */
/* vim: set expandtab tabstop=4 softtabstop=4 shiftwidth=4:
  Codificación: UTF-8
  +----------------------------------------------------------------------+
  | Issabel version 4.0.4                                                |
  | http://www.issabel.org                                               |
  +----------------------------------------------------------------------+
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
  $Id: puntosF_CDR.class.php,v 1.0 2011-03-31 09:55:00 Alberto Santos F.  asantos@palosanto.com Exp $*/

define('SOAP_DATETIME_FORMAT', 'Y-m-d\TH:i:sP');

$root = $_SERVER["DOCUMENT_ROOT"];
require_once("$root/libs/misc.lib.php");
require_once("$root/configs/default.conf.php");
require_once("$root/libs/paloSantoDB.class.php");
require_once("$root/libs/paloSantoACL.class.php");
require_once("$root/libs/paloSantoConfig.class.php");


class core_CDR
{
    /**
     * Mensaje de descripción del error
     *
     * @var array
     */
    private $errMsg;

    /**
     * DSN para la conexión a la base de datos cdr de asterisk
     *
     * @var string
     */
    private $_astcdrDSN;

    /**
     * Array que contiene un objeto paloDB, la clave es el DSN de una base de datos específica
     *
     * @var array
     */
    private $_dbCache;

    /**
     * Object paloACL
     *
     * @var object
     */
    private $_pACL;

    /**
     * ID de usuario ACL del usuario autenticado
     *
     * @var integer
     */
    private $_id_user;

    /**
     * Constructor
     *
     */
    public function __construct()
    {
        $this->_dbCache   = array();
        $this->_pACL      = NULL;
        $this->_id_user   = NULL;
        $this->_astcdrDSN = NULL;   // construido en el primer uso
        $this->errMsg = NULL;
    }

    /**
     * DSN de la base de datos asteriskcdrdb (credenciales de tlaniapbx.conf,
     * codificado como URL por generarDSNSistema)
     *
     * @return  string
     */
    private function _getCdrDSN()
    {
        if (is_null($this->_astcdrDSN)) {
            // El endpoint SOAP se ejecuta desde modules/cdrreport/scenarios, por lo que las
            // bibliotecas del framework necesitan una ruta base absoluta.
            $sBase = isset($_SERVER['DOCUMENT_ROOT']) ? (string)$_SERVER['DOCUMENT_ROOT'] : '';
            if ($sBase === '') {
                // modules/cdrreport/libs -> raíz web; si no, la ruta relativa heredada
                $sBase = dirname(__DIR__, 3);
                if (!is_file("$sBase/libs/paloSantoConfig.class.php")) $sBase = '';
            }
            if ($sBase !== '') $sBase = rtrim($sBase, '/').'/';
            $this->_astcdrDSN = generarDSNSistema('asteriskuser', 'asteriskcdrdb', $sBase);
        }
        return $this->_astcdrDSN;
    }

    /**
     * Establece el error devuelto por getError()
     */
    private function _fail($code, $message, $detail, $class = NULL)
    {
        $this->errMsg = array(
            'fc' => $code,
            'fm' => $message,
            'fd' => $detail,
            'cn' => is_null($class) ? get_class($this) : $class,
        );
    }

    /**
     * Función estática que crea un array con todos los puntos funcionales con los parámetros IN y OUT
     *
     * @return  array     Array con la definición de los puntos funcionales.
     */
    public static function getFP()
    {
        $arrData["listCDR"]["params_IN"] = array(
            "limit"      => array("type" => "positiveInteger",   "required" => false),
            "offset"     => array("type" => "positiveInteger",   "required" => false),
            "startdate"  => array("type" => "dateTime",          "required" => false),
            "enddate"    => array("type" => "dateTime",          "required" => false)
        );

        $arrData["listCDR"]["params_OUT"] = array(
            "totalcdrcount" => array("type" => "positiveInteger",   "required" => true),
            "cdrs"          => array("type" => "array",   "required" => true, "minOccurs"=>"0", "maxOccurs"=>"unbounded",
                "params" => array(
                    "calldate"       => array("type" => "dateTime",          "required" => true),
                    "src"            => array("type" => "string",            "required" => true),
                    "dst"            => array("type" => "string",            "required" => true),
                    "channel"        => array("type" => "string",            "required" => true),
                    "dstchannel"     => array("type" => "string",            "required" => true),
                    "disposition"    => array("type" => "string",            "required" => true),
                    "uniqueid"       => array("type" => "string",            "required" => true),
                    "duration"       => array("type" => "positiveInteger",   "required" => true),
                    "billsec"        => array("type" => "positiveInteger",   "required" => true),
                    "accountcode"    => array("type" => "string",            "required" => true),
                        )
                    )
            );

        return $arrData;
    }

    /**
     * Función que crea, si no existe en el atributo dbCache, un nuevo objeto paloDB para el DSN dado
     *
     * @param   string   $sDSN   DSN de una base de datos específica
     * @return  object   objeto paloDB para la base de datos indicada
     */
    private function & _getDB($sDSN)
    {
        if (!isset($this->_dbCache[$sDSN])) {
            $this->_dbCache[$sDSN] = new paloDB($sDSN);
        }
        return $this->_dbCache[$sDSN];
    }

    /**
     * Función que crea, si no existe en el atributo _pACL, un nuevo objeto paloACL
     *
     * @return  object   objeto paloACL
     */
    private function & _getACL()
    {
        global $arrConf;

        if (is_null($this->_pACL)) {
            $pDB_acl = $this->_getDB($arrConf['tlania_dsn']['acl']);
            $this->_pACL = new paloACL($pDB_acl);
        }
        return $this->_pACL;
    }

    /**
     * Función que lee el ID del usuario de login, que se asume que está en $_SERVER['PHP_AUTH_USER']
     *
     * @return  integer   ID de usuario ACL del usuario autenticado, o NULL si el usuario en $_SERVER['PHP_AUTH_USER'] no existe
     */
    private function _leerIdUser()
    {
        if (!is_null($this->_id_user)) return $this->_id_user;

        $sUser = isset($_SERVER['PHP_AUTH_USER']) ? (string)$_SERVER['PHP_AUTH_USER'] : '';
        if ($sUser === '') {
            $this->_fail('INTERNAL', 'User-ID not found', 'No authenticated user');
            return NULL;
        }
        $pACL = $this->_getACL();
        $id_user = $pACL->getIdUser($sUser);
        if ($id_user == FALSE) {
            $this->_fail('INTERNAL', 'User-ID not found', 'Could not find User-ID in ACL for user '.$sUser);
            return NULL;
        }
        $this->_id_user = $id_user;
        return $id_user;    
    }

    /**
     * Función que obtiene la extensión del usuario de login, que se asume que está en $_SERVER['PHP_AUTH_USER']
     *
     * @return  string   extensión del usuario de login, o NULL si el usuario en $_SERVER['PHP_AUTH_USER'] no tiene una extensión     *                   asignada
     */
    private function _leerExtension()
    {
        // Identificar el usuario para averiguar el número telefónico origen
        $id_user = $this->_leerIdUser();
        if (is_null($id_user)) return NULL;

        $pACL = $this->_getACL();
        $user = $pACL->getUsers($id_user);
        if (!is_array($user) || !isset($user[0])) {
            $this->errMsg["fc"] = 'ACL';
            $this->errMsg["fm"] = 'ACL lookup failed';
            $this->errMsg["fd"] = 'Unable to read information from ACL - '.$pACL->errMsg;
            $this->errMsg["cn"] = get_class($pACL);
            return NULL;
        }
        
        // Verificar si tiene una extensión
        $extension = isset($user[0][3]) ? (string)$user[0][3] : '';
        if ($extension == "") {
            $this->errMsg["fc"] = 'EXTENSION';
            $this->errMsg["fm"] = 'Extension lookup failed';
            $this->errMsg["fd"] = 'No extension has been set for user '.$_SERVER['PHP_AUTH_USER'];
            $this->errMsg["cn"] = get_class($pACL);
            return NULL;
        }

        return $extension;        
    }

    /**
     * Función que verifica si el parámetro puede analizarse como fecha, y devuelve el valor canónico de la fecha
     * como yyyy-mm-dd hh:mm:ss en hora local.
     *
     * @param   string   $sDateString   cadena de fecha a analizar como fecha y hora
     * @return  date     fecha analizada, o NULL si $sDateString no puede analizarse
     */
    private function _checkDateTimeFormat($sDateString)
    {
        $sTimestamp = is_scalar($sDateString) ? strtotime((string)$sDateString) : FALSE;
        if ($sTimestamp === FALSE) {
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Invalid format';
            $this->errMsg["fd"] = 'Unrecognized date format, expected yyyy-mm-dd hh:mm:ss';
            $this->errMsg["cn"] = get_class($this);
            return NULL;
        }
        return date('Y-m-d H:i:s', $sTimestamp);
    }

    /**
     * Función que verifica los parámetros offset y limit; si offset no está definido se establece en 0
     *
     * @param   integer   $offset   valor de offset pasado por referencia
     * @param   integer   $limit    valor de limit pasado por referencia
     * @return  mixed    true si ambos parámetros son correctos, o NULL si existe un error
     */
    private function _checkOffsetLimit(&$offset, &$limit)
    {
        // Validar los parámetros de offset y limit
        if (!isset($offset)) $offset = 0;
        if (!is_scalar($offset) || !preg_match('/^\d+$/D', (string)$offset)) {
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Invalid format';
            $this->errMsg["fd"] = 'Invalid offset, must be numeric and positive';
            $this->errMsg["cn"] = get_class($this);
            return NULL;
        }
        if (isset($limit) && (!is_scalar($limit) || !preg_match('/^\d+$/D', (string)$limit))) {
            $this->errMsg["fc"] = 'PARAMERROR';
            $this->errMsg["fm"] = 'Invalid format';
            $this->errMsg["fd"] = 'Invalid limit, must be numeric and positive';
            $this->errMsg["cn"] = get_class($this);
            return NULL;
        }
        $offset = (int)$offset;
        if (isset($limit)) $limit = (int)$limit;
        return TRUE;
    }

    /**
     * Punto funcional que lista los CDR originados o recibidos por la extensión del usuario autenticado en el rango de fechas indicado  * por la petición.
     *
     * @param   date      $startdate   (opcional) fecha y hora iniciales del reporte, o todo si se omite
     * @param   date      $enddate     (opcional) fecha y hora finales del reporte, o todo si se omite
     * @param   integer   $offset      (opcional) inicio de registros o 0 si se omite
     * @param   integer   $limit       (opcional) límite de registros o todos si se omite
     * @return  array     Array de CDR con la siguiente información:
     *                      totalcdrcount (positiveInteger) Número total de registros
     *                      cdrs: (array) Conjunto de CDR con la siguiente información:
     *                          calldate (datetime) Fecha y hora de la llamada
     *                          src (string) Origen de la llamada
     *                          dst (string) Destino de la llamada
     *                          channel (string) canal que originó la llamada
     *                          dstchannel (string) canal destino de la llamada
     *                          disposition (string) Descripción del estado de la llamada
     *                          uniqueid (string) ID único de la llamada realizada
     *                          duration (positiveInteger) Duración de la llamada en segundos
     *                          billsec (positiveInteger)
     *                          accountcode (string)
     *                    o false si existe un error
     */
    protected function queryCDRs($startdate = NULL, $enddate = NULL, $offset = NULL, $limit = NULL)
    {
        /* La verificación siguiente se desactiva porque normalmente cdrreport 
         * sólo se puede consultar por administrador. */
        //if (!$this->_checkUserAuthorized('cdrreport')) return NULL;

        if (!$this->_checkOffsetLimit($offset,$limit)) return NULL;

        // Validación de instantes de inicio y final
        $sFechaInicio = isset($startdate) ? $this->_checkDateTimeFormat($startdate) : NULL;
        if (isset($startdate) && is_null($sFechaInicio)) return NULL;
        $sFechaFinal  = isset($enddate) ? $this->_checkDateTimeFormat($enddate) : NULL;
        if (isset($enddate) && is_null($sFechaFinal)) return NULL;
        if (!(is_null($sFechaInicio) || is_null($sFechaFinal)) && $sFechaFinal < $sFechaInicio) {
            $t = $sFechaFinal; $sFechaFinal = $sFechaInicio; $sFechaInicio = $t;
        }

        // Se prepara la expresión regular para filtrar por extensión
        $sExtUsuario = $this->_leerExtension();

	// nuevo realizado por eduardo cueva
        $id_user = $this->_leerIdUser();
        if (is_null($id_user)) return FALSE;

        $pACL = $this->_getACL();
        $user = $pACL->getUsers($id_user);
        $isUserAdmin = (is_array($user) && isset($user[0][1]))
            ? ($pACL->isUserAdministratorGroup($user[0][1]) !== FALSE) : FALSE;

	if((!isset($sExtUsuario) || $sExtUsuario == "")  && !$isUserAdmin){
	    $this->errMsg["fc"] = 'Not data found';
            $this->errMsg["fm"] = 'Username does not have any extension assigned.';
            $this->errMsg["fd"] = 'Unable to get CDRs';
            $this->errMsg["cn"] = get_class($this);
            return false;
	}
	// nuevo realizado por eduardo cueva



        // Extensión como literal dentro del REGEXP (PJSIP/100-xxx, SIP/100-xxx)
        $sRegExp = "^[[:alnum:]]+/".preg_replace('/[^[:alnum:]]/', '\\\\$0', (string)$sExtUsuario)."[^[:digit:]]+";
        // Se construye la condición WHERE
        $sFromWhere = "FROM cdr ";
	$paramSQL = array();

	if(!$isUserAdmin){
	    $sWhere = "WHERE (channel REGEXP ? OR dstchannel REGEXP ?)";
	    $paramSQL = array($sRegExp, $sRegExp);
	}
        
        if (!is_null($sFechaInicio)) {
	    if(isset($sWhere))
		$sWhere .= " AND calldate >= ?";
	    else
		$sWhere = " WHERE calldate >= ?";
            array_push($paramSQL, $sFechaInicio);
        }
        if (!is_null($sFechaFinal)) {
	    if(isset($sWhere))
		$sWhere .= " AND calldate <= ?";
	    else
		$sWhere = " WHERE calldate <= ?";
            array_push($paramSQL, $sFechaFinal);
        }
	if(isset($sWhere))
	    $sFromWhere .= $sWhere;
        
        // Cuenta de registros que cumplen con las condiciones
        $pDB_AstCDR = $this->_getDB($this->_getCdrDSN());
        $sql = 'SELECT COUNT(*) '.$sFromWhere;
        $tupla = $pDB_AstCDR->getFirstRowQuery($sql, FALSE, $paramSQL);
        if (!is_array($tupla)) {
            $this->errMsg["fc"] = 'DBERROR';
            $this->errMsg["fm"] = 'Database operation failed';
            $this->errMsg["fd"] = 'Unable to count CDRs - '.$pDB_AstCDR->errMsg;
            $this->errMsg["cn"] = get_class($this);
            return false;
        }
        $infoCDRs = array(
            'totalcdrcount' =>  $tupla[0],
            'cdrs'          =>  array(),
        );

        if ($infoCDRs['totalcdrcount'] > 0) {
            $sql = 
                'SELECT calldate, src, dst, channel, dstchannel, disposition, '.
                'uniqueid, duration, billsec, accountcode '.$sFromWhere.
                ' ORDER BY calldate DESC';
            if (isset($offset) && !isset($limit)) {
                $limit = $infoCDRs['totalcdrcount']; 
            }
            if (isset($limit)) {
                $sql .= ' LIMIT ?';
                array_push($paramSQL, $limit);
            }
            if (isset($offset) && $offset > 0) {
                $sql .= ' OFFSET ?';
                array_push($paramSQL, $offset);
            }
            $infoCDRs['cdrs'] = $pDB_AstCDR->fetchTable($sql, TRUE, $paramSQL);
            if (!is_array($infoCDRs['cdrs'])) {
                $this->errMsg["fc"] = 'DBERROR';
                $this->errMsg["fm"] = 'Database operation failed';
                $this->errMsg["fd"] = 'Unable to fetch CDRs - '.$pDB_AstCDR->errMsg;
                $this->errMsg["cn"] = get_class($this);
                return false;
            }

            // Formatear fechas como formato SOAP
            for ($i = 0; $i < count($infoCDRs['cdrs']); $i++) {
                $infoCDRs['cdrs'][$i]['calldate'] = date(
                    SOAP_DATETIME_FORMAT, 
                    strtotime($infoCDRs['cdrs'][$i]['calldate']));
            }
        }

        return $infoCDRs;
    }

    /**
     * 
     * Función que devuelve el mensaje de error
     *
     * @return  string   Mensaje de error si hubo un error.
     */
    public function getError()
    {
        return $this->errMsg;
    }

}
?>