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
  $Id: index.php, Thu 20 May 2021 03:38:21 PM EDT, nicolas@issabel.com
*/
function _moduleContent(&$smarty, $module_name)
{
    include_once "libs/paloSantoGrid.class.php";
    include_once "libs/paloSantoDB.class.php";
    include_once "libs/paloSantoForm.class.php";
    include_once "libs/paloSantoConfig.class.php";
    include_once "libs/paloSantoTrunk.class.php";
    require_once "libs/misc.lib.php";

    //incluir archivos del módulo
    include_once "modules/$module_name/configs/default.conf.php";

    load_language_module($module_name);

    //variables globales
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de las plantillas personalizadas
    $base_dir=dirname($_SERVER['SCRIPT_FILENAME']);
    $templates_dir=(isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir="$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];


    $contenido='';
    $msgError='';
    $pConfig = new paloConfig("/etc", "amportal.conf", "=", "[[:space:]]*=[[:space:]]*");
    $arrConfig = $pConfig->leer_configuracion(false);

    $pDB     = new paloDB(generarDSNSistema('asteriskuser', 'asterisk'));
    $bTokenValid = billingSetupCsrfValid(isset($_POST['billing_setup_csrf']) ? $_POST['billing_setup_csrf'] : NULL);
    $smarty->assign("billing_setup_csrf", billingSetupCsrfToken());
    $pDBSetting = new paloDB($arrConf['tlania_dsn']['settings']);
    $pDBTrunk = new paloDB($arrConfModule['dsn_conn_database_1']);
    $arrForm  = array("default_rate"       => array("LABEL"                   => _tr("Default Rate"),
                                                    "REQUIRED"               => "yes",
                                                    "INPUT_TYPE"             => "TEXT",
                                                    "INPUT_EXTRA_PARAM"      => "",
                                                    "VALIDATION_TYPE"        => "float",
                                                    "VALIDATION_EXTRA_PARAM" => ""),
                      "default_rate_offset"       => array("LABEL"                   => _tr("Default Rate Offset"),
                                                    "REQUIRED"               => "yes",
                                                    "INPUT_TYPE"             => "TEXT",
                                                    "INPUT_EXTRA_PARAM"      => "",
                                                    "VALIDATION_TYPE"        => "float",
                                                    "VALIDATION_EXTRA_PARAM" => ""));


    $oForm = new paloForm($smarty, $arrForm);
    $oForm->setViewMode();
    //obtener el valor de la tarifa por defecto
    $arrDefaultRate['default_rate']=get_key_settings($pDBSetting,"default_rate");
    $arrDefaultRate['default_rate_offset']=get_key_settings($pDBSetting,"default_rate_offset");
    $smarty->assign("EDIT", _tr("Edit"));
    $smarty->assign("REQUIRED_FIELD", _tr("Required field"));
    $strReturn = $oForm->fetchForm("$local_templates_dir/default_rate.tpl", _tr("Default Rate Configuration"), $arrDefaultRate);

    if(isset($_POST['edit_default'])) {
        $arrDefaultRate['default_rate']=get_key_settings($pDBSetting,"default_rate");
        $arrDefaultRate['default_rate_offset']=get_key_settings($pDBSetting,"default_rate_offset");
        $oForm = new paloForm($smarty, $arrForm);

        $smarty->assign("CANCEL", _tr("Cancel"));
        $smarty->assign("SAVE", _tr("Save"));
        $smarty->assign("REQUIRED_FIELD", _tr("Required field"));
        $strReturn = $oForm->fetchForm("$local_templates_dir/default_rate.tpl", _tr("Default Rate Configuration"), $arrDefaultRate);

    }
    else if(isset($_POST['save_default']) && !$bTokenValid) {
        $smarty->assign("mb_title", _tr("Validation Error"));
        $smarty->assign("mb_message", _tr("Invalid or expired form token, please try again"));
    }
    else if(isset($_POST['save_default'])) {
        $oForm = new paloForm($smarty, $arrForm);
        $arrDefaultRate['default_rate'] = $_POST['default_rate'];
        $arrDefaultRate['default_rate_offset'] = $_POST['default_rate_offset'];
        if($oForm->validateForm($_POST)) {
            $bValido=set_key_settings($pDBSetting,'default_rate',$arrDefaultRate['default_rate']);
            $bValido=set_key_settings($pDBSetting,'default_rate_offset',$arrDefaultRate['default_rate_offset']);
            if(!$bValido) {
                echo _tr("Error when saving default rate");
            } else {
                header("Location: index.php?menu=billing_setup");
            }
        } else {
            // Error
            $smarty->assign("mb_title", _tr("Validation Error"));
            $smarty->assign("mb_message", _tr("Value for rate is not valid"));
            $smarty->assign("CANCEL", _tr("Cancel"));
            $smarty->assign("SAVE", _tr("Save"));
            $smarty->assign("REQUIRED_FIELD", _tr("Required field"));
            $strReturn = $oForm->fetchForm("$local_templates_dir/default_rate.tpl", _tr("Default Rate Configuration"), $arrDefaultRate);
        }

    }
    $arrTrunks=array();
    $arrData=array();
    $arrTrunksBill=array();
    //obtener todos los trunks
    $oTrunk     = new paloTrunk($pDBTrunk);
    //obtener todos los trunks que son para billing
    //$arrTrunksBill=array("DAHDI/g0","DAHDI/g1");
    getTrunksBillFiltrado($pDB, $oTrunk, $arrConfig, $arrTrunks, $arrTrunksBill);
    if(isset($_POST['submit_bill_trunks']) && !$bTokenValid) {
        $smarty->assign("mb_title", _tr("Validation Error"));
        $smarty->assign("mb_message", _tr("Invalid or expired form token, please try again"));
    } else if(isset($_POST['submit_bill_trunks'])) {
        //obtengo las que estan guardadas y las que ahora no estan

        $selectedTrunks = (isset($_POST['trunksBills']) && is_array($_POST['trunksBills']))
            ? array_keys($_POST['trunksBills']) : array();
        $nuevaListaTrunks = billingSetupSelectedTrunks($selectedTrunks, $arrTrunks);

        $listaTrunksNuevos = array_diff($nuevaListaTrunks, $arrTrunksBill);
        $listaTrunksAusentes = array_diff($arrTrunksBill, $nuevaListaTrunks);
        //tengo que borrar los trunks ausentes
        //tengo que agregar los trunks nuevos
       // print_r($listaTrunksNuevos);
        //print_r($listaTrunksAusentes);
        if (count($listaTrunksAusentes)>0){
            $bExito=$oTrunk->deleteTrunksBill($listaTrunksAusentes);
            if (!$bExito)
               $msgError=$oTrunk->errMsg;
        }
        if (count($listaTrunksNuevos)>0){
            $bExito=$oTrunk->saveTrunksBill($listaTrunksNuevos);
            if (!$bExito)
               $msgError.=$oTrunk->errMsg;
        }
        if (!empty($msgError))
                $smarty->assign("mb_message", $msgError);
    }


    getTrunksBillFiltrado($pDB, $oTrunk, $arrConfig, $arrTrunks, $arrTrunksBill);

    $end = count($arrTrunks);
    if (is_array($arrTrunks)){
    	foreach($arrTrunks as $trunk) {
        	$arrTmp    = array();

        	$checked=(in_array($trunk[1],$arrTrunksBill))?"checked":"";
        	$arrTmp[0] = "<input type='checkbox' name='trunksBills[".base64_encode($trunk[1])."]' $checked>";
        	$arrTmp[1] = htmlspecialchars($trunk[1], ENT_QUOTES, 'UTF-8');
        	$arrData[] = $arrTmp;
    	}
    }


    $arrGrid = array("title"    => _tr("Trunk Bill Configuration"),
                     "icon"     => "/modules/$module_name/images/reports_billing_setup.png",
		     "width"    => "99%",
                     "start"    => ($end==0) ? 0 : 1,
                     "end"      => $end,
                     "total"    => $end,
                     "columns"  => array(0 => array("name"      => "",
                                                    "property1" => ""),
                                         1 => array("name"      => _tr("Trunk"),
                                                    "property1" => ""),
                                        )
                    );

    $oGrid = new paloSantoGrid($smarty);
    $oGrid->pagingShow(false);
    $oGrid->customAction('submit_bill_trunks',_tr('Billing Capable'));
    $trunk_config = $oGrid->fetchGrid($arrGrid, $arrData);
    if (strpos($trunk_config, '<form') === FALSE)
        $trunk_config =
            "<form style='margin-bottom:0;' method='POST' action='?menu=billing_setup'>$trunk_config</form>";
    $trunk_config = billingSetupInjectToken($trunk_config);
   //mostrar los dos formularios
    $contenido.=$strReturn.$trunk_config;
    return $contenido;
}

function getTrunksBillFiltrado(&$oDB, &$oTrunk, $arrConfig, &$arrTrunks, &$arrTrunksBill)
{
    $arrTrunks = getTrunks($oDB);
    $arrTrunksBill = $oTrunk->getTrunksBill();
    $grupos = NULL;
    $oTrunk->getExtendedTrunksBill($grupos, $arrConfig['ASTETCDIR']['valor'].'/chan_dahdi.conf');
    $arrTrunks = billingSetupFilterTrunks($arrTrunks);
}

/**
 * Troncales elegibles para facturación: toda troncal no DAHDI (PJSIP, SIP, IAX2,
 * custom) y grupos de puertos DAHDI (DAHDI/gN); los puertos DAHDI individuales se facturan
 * a través de su grupo.
 *
 * @param   mixed   $arrTrunks  resultado de getTrunks(): lista de (id, "TECH/name")
 * @return  array   Lista filtrada en el mismo formato
 */
function billingSetupFilterTrunks($arrTrunks)
{
    $t = array();
    if (is_array($arrTrunks)) {
        foreach ($arrTrunks as $tupla) {
            if (!isset($tupla[1]) || !is_string($tupla[1]) || $tupla[1] === '') continue;
            if (stripos($tupla[1], 'DAHDI/') !== 0 || preg_match('!^DAHDI/g\d+$!D', $tupla[1]))
                $t[] = $tupla;
        }
    }
    return $t;
}

/**
 * Decodifica las claves de checkbox enviadas (base64 del nombre de la troncal) y conserva solo las
 * troncales ofrecidas en la página.
 */
function billingSetupSelectedTrunks($selectedKeys, $arrTrunks)
{
    $allowed = array();
    if (is_array($arrTrunks)) foreach ($arrTrunks as $tupla) $allowed[] = $tupla[1];
    $lista = array();
    foreach ($selectedKeys as $key) {
        $trunk = base64_decode((string)$key, TRUE);
        if (is_string($trunk) && in_array($trunk, $allowed, TRUE) && !in_array($trunk, $lista, TRUE))
            $lista[] = $trunk;
    }
    return $lista;
}

// Token por sesión que toda escritura de billing setup debe devolver (protección CSRF)
function billingSetupCsrfToken()
{
    if (!isset($_SESSION['billing_setup_csrf']) || !is_string($_SESSION['billing_setup_csrf'])
        || strlen($_SESSION['billing_setup_csrf']) < 32) {
        $_SESSION['billing_setup_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['billing_setup_csrf'];
}

function billingSetupCsrfValid($token)
{
    return is_string($token) && $token !== ''
        && isset($_SESSION['billing_setup_csrf']) && is_string($_SESSION['billing_setup_csrf'])
        && $_SESSION['billing_setup_csrf'] !== ''
        && hash_equals($_SESSION['billing_setup_csrf'], $token);
}

// Agrega el token como campo oculto justo después de la primera etiqueta <form>
function billingSetupInjectToken($html)
{
    $token = htmlspecialchars(billingSetupCsrfToken(), ENT_QUOTES, 'UTF-8');
    return preg_replace('/(<form\b[^>]*>)/i',
        '$1<input type="hidden" name="billing_setup_csrf" value="'.$token.'" />', $html, 1);
}
?>
