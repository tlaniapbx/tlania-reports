<?php
/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Modifications Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * Modified for Tlania: first modification 2026-11-15, last modification 2026-11-19.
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
  $Id: SOAP_CDR.class.php,v 1.0 2011-03-31 12:50:00 Alberto Santos F.  asantos@palosanto.com Exp $*/

$root = $_SERVER["DOCUMENT_ROOT"];
require_once("$root/modules/cdrreport/libs/core.class.php");

class SOAP_CDR extends core_CDR
{
    /**
     * Objeto del servidor SOAP
     *
     * @var object
     */
    private $objSOAPServer;

    /**
     * Constructor
     *
     * @param  object   $objSOAPServer     Objeto del servidor SOAP
     */
    public function __construct($objSOAPServer)
    {
        parent::__construct();
        $this->objSOAPServer = $objSOAPServer;
    }

    // Un miembro de la solicitud, o NULL cuando el cliente no lo envió
    private static function _param($request, $name)
    {
        return (is_object($request) && isset($request->$name)) ? $request->$name : NULL;
    }

    /**
     * Función estática que llama a la función getFP de su padre
     *
     * @return  array     Array con la definición de los puntos funcionales.
     */
    public static function getFP()
    {
        return parent::getFP();
    }

    /**
     * Función que implementa la llamada SOAP para listar los CDR que fueron originados o recibidos por la extensión del usuario en el 
     * rango de fechas especificado por la solicitud. Si existe un error se lanza un SOAP fault
     * 
     * @param mixed request:
     *                  startdate:  (datetime,opcional) fecha y hora iniciales del reporte, o todo si se omite
     *                  enddate:    (datetime, opcional) fecha y hora finales del reporte, o todo si se omite
     *                  offset:     (positiveInteger,opcional) inicio de registros o 0 si se omite
     *                  limit:      (positiveInteger, opcional) límite de registros o todos si se omite
     * @return  mixed   Array con la información de los CDR
     */
    public function listCDR($request)
    {
        $return = $this->queryCDRs(self::_param($request, 'startdate'), self::_param($request, 'enddate'),
            self::_param($request, 'offset'), self::_param($request, 'limit'));
        if(!$return){
            $eMSG = parent::getError();
            if (!is_array($eMSG)) $eMSG = array();
            $eMSG = array_merge(array('fc' => 'ERROR', 'fm' => 'Unknown error', 'cn' => get_class($this), 'fd' => ''), $eMSG);
            $this->objSOAPServer->fault($eMSG['fc'],$eMSG['fm'],$eMSG['cn'],$eMSG['fd'],'fault');
        }
        return $return;
    }
}
?>
