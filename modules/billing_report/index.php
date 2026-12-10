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
  | Issabel version 4.0.0-12                                               |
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
  $Id: index.php,v 1.1 2010-01-15 01:01:20 Eduardo Cueva ecueva@palosanto.com Exp $ */
//incluir el framework de tlania
include_once "libs/paloSantoGrid.class.php";
include_once "libs/paloSantoForm.class.php";
include_once "libs/paloSantoDB.class.php";
include_once "libs/paloSantoConfig.class.php";
require_once "libs/misc.lib.php";
include_once "libs/paloSantoTrunk.class.php";

function _moduleContent(&$smarty, $module_name)
{
    //incluir archivos del módulo
    include_once "modules/$module_name/configs/default.conf.php";
    include_once "modules/$module_name/libs/paloSantobilling_report.class.php";

    $base_dir=dirname($_SERVER['SCRIPT_FILENAME']);

    load_language_module($module_name);

    //variables globales
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de las plantillas personalizadas
    $templates_dir=(isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir="$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    // asteriskcdrdb.cdr en MariaDB, rate.db y trunk.db (troncales de facturación), settings.db
    $pDB      = new paloDB(generarDSNSistema('asteriskuser', 'asteriskcdrdb'));
    $pDBRate  = new paloDB($arrConf['dsn_conn_database_2']);
    $pDBTrunk = new paloDB($arrConf['dsn_conn_database_1']);
    $pDBSet   = new paloDB($arrConf['tlania_dsn']['settings']);

    $pConfig = new paloConfig("/etc", "amportal.conf", "=", "[[:space:]]*=[[:space:]]*");
    $arrConfig = $pConfig->leer_configuracion(false);
    $sChanDahdi = (isset($arrConfig['ASTETCDIR']['valor']) ? $arrConfig['ASTETCDIR']['valor'] : '/etc/asterisk').'/chan_dahdi.conf';

    $smarty->assign("menu","billing_report");
    $smarty->assign("module",$module_name);
    $smarty->assign("horas",_tr('horas'));
    $smarty->assign("minutos",_tr('minutos'));
    $smarty->assign("segundos",_tr('segundos'));

    // Troncales con capacidad de facturación (Billing Setup), grupos DAHDI expandidos
    $grupos = NULL;
    $oTrunk = new paloTrunk($pDBTrunk);
    $troncales = $oTrunk->getExtendedTrunksBill($grupos, $sChanDahdi);
    $trunkMap = paloSantobilling_report::buildTrunkMap($troncales, $grupos);

    $rates = paloSantobilling_report::getRates($pDBRate);
    $defaultRate = array(
        'rate'        => get_key_settings($pDBSet, 'default_rate'),
        'rate_offset' => get_key_settings($pDBSet, 'default_rate_offset'),
    );

    return reportbilling_report($smarty, $module_name, $local_templates_dir, $pDB, $trunkMap, $rates, $defaultRate);
}

// Normaliza una fecha de filtro "d M Y" a yyyy-mm-dd, o NULL si es inválida
function billingReportDate($sDate)
{
    $sDate = translateDate(is_string($sDate) ? $sDate : '');
    if (is_string($sDate) && preg_match('/^(\d{4})-(\d{2})-(\d{1,2})$/D', $sDate, $regs) &&
        checkdate((int)$regs[2], (int)$regs[3], (int)$regs[1])) {
        return sprintf('%04d-%02d-%02d', $regs[1], $regs[2], $regs[3]);
    }
    return NULL;
}

// duración con estilo "75s (1m 15s)"
function billingReportDuration($seconds)
{
    $seconds = (int)$seconds;
    $iSec = $seconds % 60; $iDuracion = intdiv($seconds - $iSec, 60);
    $iMin = $iDuracion % 60; $iDuracion = intdiv($iDuracion - $iMin, 60);
    $sTiempo = $seconds."s";
    if ($seconds >= 60) {
        if ($iDuracion > 0) $sTiempo .= " ({$iDuracion}h {$iMin}m {$iSec}s)";
        elseif ($iMin > 0)  $sTiempo .= " ({$iMin}m {$iSec}s)";
    }
    return $sTiempo;
}

// Filas del grid para un trozo del reporte; el Summary Cost se acumula sobre el trozo
function billingReportGridRows($rows, $bEscape)
{
    $esc = function ($s) use ($bEscape) {
        return $bEscape ? htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8') : (string)$s;
    };
    $arrData = array();
    $sum_cost = 0;
    foreach ($rows as $value) {
        $cost = round($value['cost'], 3);
        $sum_cost += $cost;
        $arrData[] = array(
            $esc($value['Date']),
            $esc($value['Rate_applied']),
            $esc($value['Rate_value']),
            $esc($value['Src']),
            $esc($value['Destination']),
            $esc($value['Dst_channel']),
            $esc($value['accountcode']),
            billingReportDuration($value['duration']),
            number_format($cost, 3),
            number_format($sum_cost, 3),
        );
    }
    return $arrData;
}

function reportbilling_report($smarty, $module_name, $local_templates_dir, &$pDB, $trunkMap, $rates, $defaultRate)
{
    $pbilling_report = new paloSantobilling_report($pDB);
    $arrFormFilterbilling_report = createFieldFilter();
    $arrFilterFields = $arrFormFilterbilling_report['filter_field']["INPUT_EXTRA_PARAM"];

    $filter_field     = getParameter("filter_field"); //lista desplegable
    $filter_value     = getParameter("filter_value"); //campo de texto
    $start_date_tmp   = getParameter("date_start");
    $end_date_tmp     = getParameter("date_end");
    $horas            = getParameter("horas");
    $minutos          = getParameter("minutos");
    $segundos         = getParameter("segundos");

    if (!is_string($filter_field) || !isset($arrFilterFields[$filter_field])) $filter_field = NULL;
    $filter_value = is_string($filter_value) ? $filter_value : '';
    $time = 0;

    if($filter_field == 'duration'){
        $filter_value = "";
        $horas    = ctype_digit((string)$horas)    ? (int)$horas    : 0;
        $minutos  = ctype_digit((string)$minutos)  ? (int)$minutos  : 0;
        $segundos = ctype_digit((string)$segundos) ? (int)$segundos : 0;
        $_POST['horas']    = $horas;
        $_POST['minutos']  = $minutos;
        $_POST['segundos'] = $segundos;
        $time = $horas * 3600 + $minutos * 60 + $segundos;
        $style_time = "style='display: block;'";
        $style_text = "style='display: none;'";
    }else{
        $horas = $minutos = $segundos = "";
        $_POST['horas'] = $_POST['minutos'] = $_POST['segundos'] = "";
        $style_time = "style='display: none;'";
        $style_text = "style='display: block;'";
    }
    $_POST['filter_value'] = $filter_value;

    $start_day = billingReportDate($start_date_tmp);
    if (is_null($start_day)) {
        $start_day = date("Y-m-d");
        $start_date_tmp = date("d M Y");
    }
    $end_day = billingReportDate($end_date_tmp);
    if (is_null($end_day)) {
        $end_day = date("Y-m-d");
        $end_date_tmp = date("d M Y");
    }
    $_POST['date_start'] = $start_date_tmp;
    $_POST['date_end']   = $end_date_tmp;
    $sRangeError = billingReportDateRangeError($start_day, $end_day);
    if ($sRangeError !== '') {
        $smarty->assign(array('mb_title' => _tr('Validation Error'), 'mb_message' => $sRangeError));
    }

    $smarty->assign("style_time",$style_time);
    $smarty->assign("style_text",$style_text);

    $oGrid  = new paloSantoGrid($smarty);
    $url = array(
        'menu'          =>  $module_name,
        'filter_field'  =>  $filter_field,
        'filter_value'  =>  $filter_value,
        'date_start'    =>  $_POST['date_start'],
        'date_end'      =>  $_POST['date_end'],
        'horas'         =>  $horas,
        'minutos'       =>  $minutos,
        'segundos'      =>  $segundos,
    );
    $oGrid->enableExport();   // habilita la exportación a CSV.
    $oGrid->pagingShow(true); // mostrar la sección de paginación.
    $oGrid->setTitle(_tr("Billing Report"));
    $oGrid->setNameFile_Export("Billing_Report");
    $oGrid->setURL($url);

    $arrResult = $pbilling_report->obtainReport($start_day.' 00:00:00', $end_day.' 23:59:59',
        $filter_field, $filter_value, $time, $trunkMap, $rates, $defaultRate);
    if (!is_array($arrResult)) {
        $smarty->assign("mb_title", _tr("Error"));
        $smarty->assign("mb_message", htmlspecialchars((string)$pbilling_report->errMsg, ENT_QUOTES, 'UTF-8'));
        $arrResult = array();
    }
    $totalbilling_report = count($arrResult);

    if($oGrid->isExportAction()) {
        $arrData = billingReportGridRows($arrResult, FALSE);
    }else{
        $limit  = 20;
        $oGrid->setLimit($limit);
        $oGrid->setTotal($totalbilling_report);
        $offset = $oGrid->calculateOffset();
        $arrData = billingReportGridRows(array_slice($arrResult, $offset, $limit), TRUE);
    }
    $arrColumns  = array(_tr("Date"), _tr("Rate Applied"), _tr("Rate Value"), _tr("Source"), _tr("Destination"), _tr("Dst. Channel"),_tr("Account Code"),_tr("Duration"),_tr("Cost"),_tr("Summary Cost"));

    $oGrid->setColumns($arrColumns);
    $oGrid->setData($arrData);

    $esc = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
    $oGrid->addFilterControl(_tr("Filter applied: ")._tr("Start Date")." = ".billingReportFilterDate($_POST['date_start']).", "._tr("End Date")." = ".
        billingReportFilterDate($_POST['date_end']), $_POST, array('date_start' => date("d M Y"),'date_end' => date("d M Y")),true);

    if(!is_null($filter_field)){
        $valueFilterField = $arrFilterFields[$filter_field];
        if($filter_field=="duration"){
            $oGrid->addFilterControl(_tr("Filter applied: ").$valueFilterField." = ".$horas."H:".$minutos."M:".$segundos."S",$_POST, array('filter_field' => "dst",'horas' => "","minutos" => "","segundos" => ""));
        }else{
            $oGrid->addFilterControl(_tr("Filter applied: ").$valueFilterField." = ".$esc($filter_value),$_POST, array('filter_field' => "src",'filter_value' => ""));
        }
    }

    $oFilterForm = new paloForm($smarty, $arrFormFilterbilling_report);
    $smarty->assign("SHOW", _tr("Show"));

    $htmlFilter = $oFilterForm->fetchForm("$local_templates_dir/filter.tpl","",$_POST);
    $oGrid->showFilter(trim($htmlFilter));
    $content = $oGrid->fetchGrid();
    return $content;
}

/**
 * Fecha del filtro ("d M Y", como la entrega el selector) para la línea «Filtro aplicado», con el
 * mes abreviado traducido por el catálogo de idioma (no depende del locale de PHP). Devuelve
 * HTML escapado; una fecha vacía o que no se puede leer se muestra tal cual, escapada.
 */
function billingReportFilterDate($value)
{
    $value = trim((string)$value);
    $ts = ($value === '') ? FALSE : strtotime($value);
    if ($ts === FALSE) return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return htmlspecialchars(date('d', $ts).' '._tr(date('M', $ts)).' '.date('Y', $ts), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function createFieldFilter(){
    $arrFilter = array(
        "rate_applied"  => _tr("Rate Applied"),
        "duration"      => _tr("Duration"),
	    "rate_value"    => _tr("Rate Value"),
	    "src"           => _tr("Source"),
	    "dst"           => _tr("Destination"),
	    "dstchannel"    => _tr("Dst. Channel"),
	    //"cost"          => _tr("Cost"),
        "accountcode"   => _tr("Account Code"),
                    );

    $arrFormElements = array(
            "filter_field" => array("LABEL"                  => _tr("Search"),
                                    "REQUIRED"               => "no",
                                    "INPUT_TYPE"             => "SELECT",
                                    "INPUT_EXTRA_PARAM"      => $arrFilter,
                                    "VALIDATION_TYPE"        => "text",
                                    "VALIDATION_EXTRA_PARAM" => ""),
            "filter_value" => array("LABEL"                  => "",
                                    "REQUIRED"               => "no",
                                    "INPUT_TYPE"             => "TEXT",
                                    "INPUT_EXTRA_PARAM"      => "",
                                    "VALIDATION_TYPE"        => "text",
                                    "VALIDATION_EXTRA_PARAM" => ""),
            "date_start"  => array("LABEL"                  => _tr("Start Date"),
                                                    "REQUIRED"               => "yes",
                                                    "INPUT_TYPE"             => "DATE",
                                                    "INPUT_EXTRA_PARAM"      => "",
                                                    "VALIDATION_TYPE"        => "ereg",
                                                    "VALIDATION_EXTRA_PARAM" => "^[[:digit:]]{1,2}[[:space:]]+[[:alnum:]]{3}[[:space:]]+[[:digit:]]{4}$"),
            "date_end"    => array("LABEL"                  => _tr("End Date"),
                                   "REQUIRED"               => "yes",
                                   "INPUT_TYPE"             => "DATE",
                                   "INPUT_EXTRA_PARAM"      => "",
                                   "VALIDATION_TYPE"        => "ereg",
                                   "VALIDATION_EXTRA_PARAM" => "^[[:digit:]]{1,2}[[:space:]]+[[:alnum:]]{3}[[:space:]]+[[:digit:]]{4}$"),
                "horas"   => array("LABEL"                  => "",
                                    "REQUIRED"               => "no",
                                    "INPUT_TYPE"             => "TEXT",
                                    "INPUT_EXTRA_PARAM"      => array("size" => "2", "maxlength" => "2", "onkeypress" => "return onlyNumbers(event)"),
                                    "VALIDATION_TYPE"        => "text",),
                "minutos" => array("LABEL"                  => "",
                                    "REQUIRED"               => "no",
                                    "INPUT_TYPE"             => "TEXT",
                                    "INPUT_EXTRA_PARAM"      => array("size" => "2", "maxlength" => "2", "onkeypress" => "return onlyNumbers(event)"),
                                    "VALIDATION_TYPE"        => "text",),
                "segundos" => array("LABEL"                  => "",
                                    "REQUIRED"               => "no",
                                    "INPUT_TYPE"             => "TEXT",
                                    "INPUT_EXTRA_PARAM"      => array("size" => "2", "maxlength" => "2", "onkeypress" => "return onlyNumbers(event)"),
                                    "VALIDATION_TYPE"        => "text",),
                    );
    return $arrFormElements;
}

/**
 * C-09: aviso cuando la fecha de inicio es posterior a la de fin. Devuelve el mensaje traducido,
 * o '' si el rango es válido o alguna fecha no se puede leer.
 */
function billingReportDateRangeError($start, $end)
{
    $tsStart = strtotime((string)$start);
    $tsEnd = strtotime((string)$end);
    if ($tsStart === FALSE || $tsEnd === FALSE || $tsStart <= $tsEnd) return '';
    return _tr('Start date cannot be later than end date');
}
?>
