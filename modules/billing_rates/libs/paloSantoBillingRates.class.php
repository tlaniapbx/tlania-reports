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
  $Id: paloSantoBillingRates.class.php, Fri 09 Jul 2021 06:08:25 PM EDT, nicolas@issabel.com
*/
class paloSantoBillingRates {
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

    /*HERE YOUR FUNCTIONS*/

    function getNumBillingRates()
    {
        $query   = "SELECT COUNT(*) FROM rate WHERE estado = 'activo'";

        $result=$this->_DB->getFirstRowQuery($query);

        if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return 0;
        }
        return $result[0];
    }

    function getBillingRates($limit, $offset)
    {
        // LIMIT/OFFSET solo reciben enteros no negativos validados
        $limit  = (is_int($limit) || ctype_digit((string)$limit)) ? (int)$limit : 0;
        $offset = (is_int($offset) || ctype_digit((string)$offset)) ? (int)$offset : 0;
        $query   = "SELECT * FROM rate WHERE estado='activo' LIMIT $limit OFFSET $offset";

        $result=$this->_DB->fetchTable($query, true);

        if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return array();
        }
        return $result; 
    }

    function getBillingRatesById($id)
    {
        if (!(is_int($id) || (is_string($id) && ctype_digit($id)))) {
            $this->errMsg = 'Rate ID is not valid';
            return null;
        }
        $query = "SELECT * FROM rate WHERE id = ?";

        $result=$this->_DB->getFirstRowQuery($query, true, array((int)$id));

        if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return null;
        }
        return $result;
    }

	 function getBillingALLRates()
    {
        $query = "SELECT * FROM rate WHERE estado='activo'";

        $result=$this->_DB->fetchTable($query,true);

        if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return null;
        }
        return $result;
    }

    function getRatesPast($id)
    {
        $data = array($id, $id);
        $query = "SELECT name, prefix, rate, rate_offset, fecha_creacion, fecha_cierre, trunk, hided_digits, estado FROM rate where idParent=? or id = ? order by id desc";

        $result=$this->_DB->fetchTable($query,true,$data);

        if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return null;
        }
        return $result;
    }

    function updateIdParent($id_old, $idParent){
        $data = array($idParent, $id_old, $id_old);
        $query = "UPDATE rate SET idParent=?, estado='desactivo' WHERE idParent=? or id=?";
        $result = $this->_DB->genQuery($query, $data);

        if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return false;
        }
        return true;
     }

	 
	 function getTrunks($db){

		$query = "SELECT trunk FROM trunk_bill";
		$result2 = array();
        $result=$db->fetchTable($query, true);
        if(!is_array($result)){
            $this->errMsg = $db->errMsg;
            return null;
        }else{
				for($i=0; $i<count($result); $i++){
					$id = $result[$i]['trunk'];
					$result2[$id] = $result[$i]['trunk'];
				}
				return $result2;
		  }
	 }

	 function getCurrency($db){

		  $query = "SELECT value FROM settings WHERE key = 'currency'";
        $result=$db->getFirstRowQuery($query, true);
        if(!is_array($result) || !isset($result['value'])){
            $this->errMsg = $db->errMsg;
            return null;
        }
		  return $result['value'];
	 }

    function createRate($prefix_new,$name_new,$rate_new,$rate_offset_new,$trunk_new,$date_ini,$hidden_digits){
          $data = array($name_new, $prefix_new, $rate_new, $rate_offset_new, $trunk_new, $date_ini, $hidden_digits);
		  $query = "INSERT INTO rate(name,prefix,rate,rate_offset,trunk,estado,fecha_creacion,hided_digits) VALUES(?,?,?,?,?,'activo',?,?)";
		  $result = $this->_DB->genQuery($query, $data);

	     if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return false;
        }
        return true; 
	 }

	 function editRate($id,$name_new,$rate_new,$rate_offset_new,$trunk_new,$hidden_digits){
        $data = array($name_new,$rate_new,$rate_offset_new,$trunk_new,$hidden_digits,$id);
		$query = "UPDATE rate SET name=?, rate=?, rate_offset=?, trunk=?, hided_digits=? WHERE id=?";
		$result = $this->_DB->genQuery($query, $data);

	    if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return false;
        }
        return true;
	 }

	 function deleteRate($id){
		  $date_close = date("Y-m-d H:i:s");
          $data = array($date_close,$id);
		  $query = "UPDATE rate SET estado='desactivo', fecha_cierre=? where id = ?";
		  $result = $this->_DB->genQuery($query, $data);

	     if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return false;
        }
        return true;
	 }

	 function existsDefaultRate($db){
        $default_rate = $this->getDefaultRates($db);
        $rate_new = 0;
        $rate_offset_new = 0;
        $date_ini = date("Y-m-d H:i:s");
        if($default_rate != null){
            $rate_new = $default_rate['rate'];
            $rate_offset_new = $default_rate['rate_offset'];
        }
        // Crear la tarifa por defecto solo si no existe, en una sola sentencia: un SELECT
        // seguido de un INSERT dejaba que dos peticiones simultáneas crearan dos tarifas «*».
        $query = "INSERT INTO rate(name,prefix,rate,rate_offset,trunk,estado,fecha_creacion,hided_digits) ".
                 "SELECT 'Default','',?,?,'','activo',?,0 ".
                 "WHERE NOT EXISTS (SELECT 1 FROM rate WHERE name = 'Default')";
        $result = $this->_DB->genQuery($query, array($rate_new, $rate_offset_new, $date_ini));
        if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return false;
        }
        //actualizar tarifa por defecto
        return $this->updateDefaultRate($rate_new,$rate_offset_new,"");
	 }

     /**
      * Elimina las copias exactas de la tarifa por defecto «*» activa que dejó la
      * condición de carrera de existsDefaultRate(). Conserva la de id menor y solo borra
      * filas con nombre 'Default', sin prefijo ni troncal, activas, sin fecha de cierre,
      * sin tarifas hijas y con los mismos valores (tarifa, interconexión, dígitos ocultos,
      * idParent) que una más antigua. Las tarifas del usuario siempre tienen prefijo, por
      * lo que nunca se tocan. Es idempotente: sin duplicados no borra nada.
      */
     function removeDuplicateDefaultRates(){
        $isDefault = "%1\$s.name = 'Default' AND IFNULL(%1\$s.prefix,'') = '' AND IFNULL(%1\$s.trunk,'') = '' ".
                     "AND %1\$s.estado = 'activo' AND %1\$s.fecha_cierre IS NULL";
        $query = "DELETE FROM rate WHERE ".sprintf($isDefault, 'rate').
                 " AND NOT EXISTS (SELECT 1 FROM rate h WHERE h.idParent = rate.id)".
                 " AND EXISTS (SELECT 1 FROM rate k WHERE k.id < rate.id AND ".sprintf($isDefault, 'k').
                 " AND k.rate IS rate.rate AND k.rate_offset IS rate.rate_offset".
                 " AND k.hided_digits IS rate.hided_digits AND k.idParent IS rate.idParent)";
        $result = $this->_DB->genQuery($query);
        if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return false;
        }
        return true;
     }

     function updateDefaultRate($rate_new,$rate_offset_new,$hidden_digits){
        $set ="";
        $data = array($rate_new, $rate_offset_new);
        if($hidden_digits!=""){
            $set = ", hided_digits = ? ";
            $data[] = (int)$hidden_digits;
        }
        $query = "UPDATE rate SET rate=?, rate_offset=? $set WHERE name='Default'";

        $result = $this->_DB->genQuery($query,$data);

        if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return false;
        }
        return true;
     }

     function updateSettingRate($rate_new,$rate_offset_new, $db){
        $data1 = array($rate_new);
        $data2 = array($rate_offset_new);
        $query  = "UPDATE settings SET value=? WHERE key='default_rate'";
        $query2 = "UPDATE settings SET value=? WHERE key='default_rate_offset'";
        $result = $db->genQuery($query, $data1);
        $result2 = $db->genQuery($query2, $data2);
        if($result==FALSE && $result2==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return false;
        }
        return true;
     }

	 function getDefaultRates($db){
		$query = "SELECT * FROM settings";
		$sal = array();
        $result=$db->fetchTable($query, true);
        if($result==FALSE){
            $this->errMsg = $db->errMsg;
            return null;
        }else{
			for($i=0; $i<count($result); $i++){
				$key   = $result[$i]['key'];
				$value = $result[$i]['value'];
				if($key == 'default_rate'){
					$sal['rate'] = $value;
				}
				if($key == 'default_rate_offset'){
					$sal['rate_offset'] = $value;
				}
			}
            return $sal;
		}
		
	 }
	 
	 function contRates(){
        $query = "select count(*) as cant from rate";
        $result=$this->_DB->getFirstRowQuery($query,true);
        if($result==FALSE){
            $this->errMsg = $this->_DB->errMsg;
            return null;
        }
        return $result;
    }
}
?>
