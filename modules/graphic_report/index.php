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
  | Issabel version 1.2-3                                               |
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
  $Id: default.conf.php,v 1.1 2008-09-01 10:09:57 jjvega Exp $ 
  $Id: default.conf.php,v 1.1 2015-02-23 11:05:27 achuto, dpanchana Exp $ */
// Los gráficos se renderizan en el cliente con Chart.js; este módulo ya no usa JpGraph.
require_once "libs/paloSantoDB.class.php";
require_once "libs/paloSantoTrunk.class.php";

function _moduleContent(&$smarty, $module_name)
{
    //incluir el framework de tlania
    include_once "libs/paloSantoGrid.class.php";
    include_once "libs/paloSantoForm.class.php";
    include_once "libs/paloSantoConfig.class.php";
    include_once "libs/paloSantoQueue.class.php";

    //incluir archivos del módulo
    include_once "modules/$module_name/configs/default.conf.php";
    include_once "modules/$module_name/libs/paloSantoExtention.class.php";
    
    load_language_module($module_name);

    //variables globales
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de las plantillas personalizadas
    $base_dir=dirname($_SERVER['SCRIPT_FILENAME']);
    $templates_dir=(isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir="$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    
    $pDB_cdr = new paloDB(generarDSNSistema('asteriskuser', 'asteriskcdrdb')); // CDR
    $pDB_ext = new paloDB(generarDSNSistema('asteriskuser', 'asterisk'));      // dispositivos
    $accion = getAction();

    $content = "";
    switch($accion)
    {
        case "show":
            $_POST['nav'] = null; $_POST['start'] = null;
            $content = report_Extention($smarty, $module_name, $local_templates_dir, $pDB_cdr, $pDB_ext);
            break;
        default:
            $content = report_Extention($smarty, $module_name, $local_templates_dir, $pDB_cdr, $pDB_ext);
            break;
    }

    return $content;
}

function report_Extention($smarty, $module_name, $local_templates_dir, $pDB_cdr, $pDB_ext)
{
    $arrFormElements = array(
        "date_from"         => array(
            "LABEL"                  => _tr("Start date"),
            "REQUIRED"               => "yes",
            "INPUT_TYPE"             => "DATE",
            "INPUT_EXTRA_PARAM"      => "",
            "VALIDATION_TYPE"        => "text",
            "VALIDATION_EXTRA_PARAM" => ""),
        "date_to"           => array(
            "LABEL"                  => _tr("End date"),
            "REQUIRED"               => "no",
            "INPUT_TYPE"             => "DATE",
            "INPUT_EXTRA_PARAM"      => "",
            "VALIDATION_TYPE"        => "text",
            "VALIDATION_EXTRA_PARAM" => ""),
        "extensions"        => array(
            "LABEL"                  => _tr("Number"),
            "REQUIRED"               => "no",
            "INPUT_TYPE"             => "SELECT",
            "INPUT_EXTRA_PARAM"      => loadExtentions($pDB_ext),
            "VALIDATION_TYPE"        => "text",
            "EDITABLE"               => "yes",
            "VALIDATION_EXTRA_PARAM" => ""),
        "classify_by"       => array(
            "LABEL"                  => "",
            "REQUIRED"               => "no",
            "INPUT_TYPE"             => "SELECT",
            "INPUT_EXTRA_PARAM"      => array("Number"=>_tr('Extension (Number)'),"Queue"=>_tr('Queue'),"Trunk"=>_tr('Trunk')),
            "VALIDATION_TYPE"        => "text",
            "EDITABLE"               => "yes",
            "VALIDATION_EXTRA_PARAM" => "",
            'ONCHANGE'               => 'show_elements();'),
        "call_to"           => array(
            "LABEL"                  => _tr("Number"),
            "REQUIRED"               => "yes",
            "INPUT_TYPE"             => "TEXT",
            "INPUT_EXTRA_PARAM"      => array("id" => 'call_to'),
            "VALIDATION_TYPE"        => "text",
            "EDITABLE"               => "yes",
            "VALIDATION_EXTRA_PARAM" => ""),
        "trunks"            => array(
            "LABEL"                  => "Trunk",
            "REQUIRED"               => "no",
            "INPUT_TYPE"             => "SELECT",
            "INPUT_EXTRA_PARAM"      => loadTrunks($pDB_ext),
            "VALIDATION_TYPE"        => "text",
            "EDITABLE"               => "yes",
            "VALIDATION_EXTRA_PARAM" => ""),
    );

    $oFilterForm = new paloForm($smarty, $arrFormElements);
    $smarty->assign("SHOW", _tr("Show"));
    $smarty->assign("HERE", _tr("Here"));

    $date_ini = getParameter("date_from");
    $date_fin = getParameter("date_to");
    $ext = getParameter("call_to");

    $ext2 = $ext;

    $option = "";
    if( isset($_POST["classify_by"]) ){
        $option = $_POST["classify_by"];
        $smarty->assign("classify_by",$option);
    }

    if( getAction() == "show" ){
        $smarty->assign("date_from", $date_ini);
        $smarty->assign("date_1", $date_ini);

        $smarty->assign("date_to", $date_fin);
        $smarty->assign("date_2", $date_fin);

    }
    else{
        $_POST["date_from"] = date("d M Y");
        $_POST["date_to"] = date("d M Y");
        $date_ini = date("d M Y");
        $date_fin = date("d M Y");
    }
    $date_ini2 = graphic_report_normalize_date($date_ini);
    $date_fin2 = graphic_report_normalize_date($date_fin);

    $_POST["extensions"] = $ext;

    $smarty->assign("value_2", $date_ini);
    $smarty->assign("module_name", $module_name);

    $pExtention = new paloSantoExtention($pDB_cdr);

    $error = false;
    $smarty->assign("chartData2", "");
    $smarty->assign("chartTitle2", "");
    if ($option == "Number") {
    	if (!preg_match('/^[1-9][[:digit:]]*$/D', (string)$ext)) {
    	    $error = true;
    	    $smarty->assign("mb_title",_tr("Validation Error"));
    	    $smarty->assign("mb_message",_tr("The extension must be numeric and can not start with zero"));
    	}
        $smarty->assign("SELECTED_1","selected");
        $smarty->assign("SELECTED_2","");
        $smarty->assign("SELECTED_3","");

        $numIn = 0; $numOut = 0; $numTot = 0;
        $result = $error ? NULL : $pExtention->countCallsByExtension($date_ini2, $date_fin2, $ext);
        if (is_array($result)) {
            $numIn = (int)$result['num_incoming_call'];
            $numOut = (int)$result['num_outgoing_call'];
            $numTot = $numIn + $numOut;
        }
        if ($numTot != 0) {
            $noData = "";
        } else {
            $noData = _tr("There are no data to present");
        }

        $chartLabels = _tr("Incoming Calls").', '._tr("Outcoming Calls");
        $chartData = $numIn.', '.$numOut;
        $smarty->assign("chartTitle",_tr("Number of calls extension").' '.$ext2);
        $smarty->assign("chartLabels", $chartLabels);
        $smarty->assign("chartData", $chartData);
        $smarty->assign("Chart","extension");
        $smarty->assign("noData",$noData);
    } else if($option == "Queue") {
        $smarty->assign("SELECTED_1","");
        $smarty->assign("SELECTED_2","selected");
        $smarty->assign("SELECTED_3","");
        $objPalo_AST_CDR = new paloSantoExtention($pDB_cdr);
        $paloQueue = new paloQueue($pDB_ext);
        $arrQueues = $paloQueue->getQueue();
        $arrQueueName = array();
        $arrValue = array();
        if (is_array($arrQueues)) foreach($arrQueues as $k => $arrMuestra){
            $arrQueueName[$k] = $arrMuestra[1];
            $arr = $objPalo_AST_CDR->countQueue( $arrMuestra[0], $date_ini2, $date_fin2);
            $arrValue[$k] = is_array($arr) ? (int)$arr[0] : 0; /* Y */
        }
        $smarty->assign("chartTitle",_tr("Number Calls vs Queues"));
        $smarty->assign("chartLabels",implode(",",$arrQueueName));
        $smarty->assign("chartData",implode(",",$arrValue));
        $smarty->assign("Chart","queue");
        $smarty->assign("noData","");
    } else if($option == "Trunk") {
        $smarty->assign("SELECTED_1","");
        $smarty->assign("SELECTED_2","");
        $smarty->assign("SELECTED_3","selected");
        $trunkT = (string)getParameter("trunks");
        // Solo las troncales configuradas en este sistema pueden graficarse
        if (!in_array($trunkT, loadTrunks($pDB_ext), TRUE)) $trunkT = '';
        $smarty->assign("trunks", $trunkT);
        $trunkName = $trunkT;
        
        $regs = NULL;
        if (preg_match('!^DAHDI/(g|r)(\d+)$!i', $trunkT, $regs)) {
             $iGrupoTrunk = (int)$regs[2];
             $gruposTrunk = getTrunkGroupsDAHDI();
             if (is_array($gruposTrunk) && isset($gruposTrunk[$iGrupoTrunk])) {
                 $trunkT = $gruposTrunk[$iGrupoTrunk];
             }
        }
        $objPalo_AST_CDR_Trunk = new paloSantoExtention($pDB_cdr);

        //total de minutos de llamadas entrantes y salientes
        $chartTitle = $trunkName.': '._tr("Total Time");
        $chartLabels = _tr("Incoming Calls").", "._tr("Outcoming Calls");
        $arrayTemp = $objPalo_AST_CDR_Trunk->loadTrunks($trunkT, "min", $date_ini2, $date_fin2);
        $arrTrunkMin = isset($arrayTemp[0]) ? $arrayTemp[0] : array(0, 0);
        //total de llamadas entrantes y salientes
        $chartTitle2 = $trunkName.': '._tr("Number of Calls");
        $arrayTemp = $objPalo_AST_CDR_Trunk->loadTrunks($trunkT, "numcall", $date_ini2, $date_fin2);
        $arrTrunkNum = isset($arrayTemp[0]) ? $arrayTemp[0] : array(0, 0);

        $numTot = $arrTrunkNum[0] + $arrTrunkNum[1];
        if ($numTot != 0) {
            $noData = "0";
        } else {
            $noData = _tr("There are no data to present");
        }
        

        $smarty->assign("chartTitle",$chartTitle);
        $smarty->assign("chartTitle2",$chartTitle2);
        $smarty->assign("chartLabels",$chartLabels);
        $smarty->assign("chartData",implode(",",$arrTrunkMin));
        $smarty->assign("chartData2",implode(",",$arrTrunkNum));
        $smarty->assign("Chart","trunk");
        $smarty->assign("noData",$noData);
    }

    $smarty->assign("icon","modules/$module_name/images/reports_graphic_reports.png");
    $htmlForm = $oFilterForm->fetchForm("$local_templates_dir/filter.tpl", _tr("Graphic Report"), $_POST);

    $contenidoModulo = "<form  method='POST' style='margin-bottom:0;' action='?menu=$module_name'>".$htmlForm."</form>";

    //$chartLabels = '"'._tr("Incoming Calls").'"'.', '.'"'._tr("Outcoming Calls").'"';
    //$chartData = $numIn.', '.$numOut;
    //$smarty->assign("chartLabels", $chartLabels);
    //$smarty->assign("chartData", $chartData);
    
    $contenidoModulo .= $smarty->fetch("$local_templates_dir/extension.tpl");

    return $contenidoModulo;
}

function loadExtentions($pDB_ext)
{
    $pExtention = new paloSantoExtention($pDB_ext);
    $arrayExt = $pExtention->loadExtentions();

    $arrayR = array();
    foreach($arrayExt as $key => $value){
        $arrayR[$value['id']] = $value['id'];
    }

    return $arrayR; 
}

function loadTrunks($pDB_ext)
{
    include_once "libs/paloSantoTrunk.class.php";

    $arrTrunksTemp = getTrunks($pDB_ext);
    $arrTrunk = array();
    foreach($arrTrunksTemp as $key => $arr){
        $arrTrunk[ $arr[1] ] = $arr[1]; 
    }

    return $arrTrunk;
}

function getAction()
{
    foreach (array('show', 'new') as $key)
        if (getParameter($key)) return $key;
    $action = getParameter('action');
    if ($action == 'show') return $action;
    return 'report';
}

/**
 * Normaliza una fecha producida por translateDate() ("yyyy-mm-d" o
 * "yyyy-mm-dd") en una cadena "yyyy-mm-dd" validada. Cualquier otra cosa recurre
 * a hoy, de modo que ningún texto del usuario llegue nunca a la capa SQL.
 */
function graphic_report_normalize_date($sDate)
{
    $sDate = is_string($sDate) ? $sDate : '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $sDate)) {
        $sTranslated = translateDate($sDate);
        $sDate = is_string($sTranslated) ? $sTranslated : '';
    }
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/D', $sDate, $regs) &&
        checkdate((int)$regs[2], (int)$regs[3], (int)$regs[1])) {
        return sprintf('%04d-%02d-%02d', $regs[1], $regs[2], $regs[3]);
    }
    return date('Y-m-d');
}
