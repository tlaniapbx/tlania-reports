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
  | Issabel version 1.4-1                                                |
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
  $Id: index.php,v 1.1 2009-01-06 09:01:38 bmacias bmacias@palosanto.com Exp $ */
//incluir el framework de tlania
include_once "libs/paloSantoGrid.class.php";
include_once "libs/paloSantoForm.class.php";
include_once "libs/misc.lib.php";

function _moduleContent(&$smarty, $module_name)
{
    //incluir archivos del módulo
    include_once "modules/$module_name/configs/default.conf.php";
    include_once "modules/$module_name/libs/paloSantoReportCall.class.php";

    $base_dir=dirname($_SERVER['SCRIPT_FILENAME']);

    load_language_module($module_name);

    //variables globales
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de las plantillas personalizadas
    $templates_dir=(isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir="$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    //recurso de conexión
    $pDB_cdr = new paloDB(generarDSNSistema('asteriskuser', 'asteriskcdrdb')); //asteriskcdrdb -> CDR
    $pDB_billing = NULL;    // rate.db no se usa en este reporte

    //acciones
    $accion = getAction();
    $content = "";

    switch($accion){
        case 'graph':
            $content = graphLinks($smarty, $module_name, $local_templates_dir, $pDB_cdr);
            break;
        default:
            $content = reportReportCall($smarty, $module_name, $local_templates_dir, $pDB_cdr, $pDB_billing, $arrConf);
            break;
    }
    return $content;
}

function reportReportCall($smarty, $module_name, $local_templates_dir, &$pDB_cdr, &$pDB_billing , $arrConf)
{
    $pReportCall = new paloSantoReportCall($pDB_cdr, $pDB_billing);

    //PARÁMETROS
    $type          = getParameter("option_fil");
    $value_tmp     = getParameter("value_fil");
    $date_ini_tmp  = getParameter("date_from");
    $date_end_tmp  = getParameter("date_to");
    $order_by_tmp  = getParameter("order_by");
    $order_type_tmp= getParameter("order_type");
    $action = getParameter("nav");
    $start  = getParameter("start");

    if (!in_array($type, array('Ext', 'User'), TRUE)) $type = 'Ext';
    $value     = is_string($value_tmp) ? $value_tmp : "";
    $order_by  = (int)$order_by_tmp;
    if ($order_by < 1 || $order_by > 6) $order_by = 1;
    $order_type= ($order_type_tmp === 'desc') ? 'desc' : 'asc';
    $rxDate    = '/^\d{1,2}\s+[[:alnum:]]{3}\s+\d{4}$/';
    $date_from = (is_string($date_ini_tmp) && preg_match($rxDate, $date_ini_tmp)) ? $date_ini_tmp : date("d M Y");
    $date_to   = (is_string($date_end_tmp) && preg_match($rxDate, $date_end_tmp)) ? $date_end_tmp : date("d M Y");

    $date_ini  = translateDate($date_from)." 00:00:00";
    $date_end  = translateDate($date_to)." 23:59:59";
    $sRangeError = summaryByExtensionDateRangeError($date_ini, $date_end);
    if ($sRangeError !== '') {
        $smarty->assign(array('mb_title' => _tr('Validation Error'), 'mb_message' => $sRangeError));
    }

    //**********************************

    //inicio de los parámetros del grid
    $oGrid  = new paloSantoGrid($smarty);

    $limit  = 40;
    $total  = $pReportCall->ObtainNumberDevices($type,$value);
    $oGrid->setLimit($limit);
    $oGrid->setTotal($total);

    $oGrid->calculatePagination($action,$start);
    $offset = $oGrid->getOffsetValue();
    $end    = $oGrid->getEnd();
    $urlFields = array(
        'menu'          =>  $module_name,
        'option_fil'    =>  $type,
        'value_fil'     =>  $value,
        'date_from'     =>  $date_from,
        'date_to'       =>  $date_to,
    );
    $url = construirUrl($urlFields, array('nav', 'start'));
    $urlFields['order_by'] = $order_by;
    $urlFields['order_type'] = $order_type;

    $smarty->assign("order_by", $order_by);
    $smarty->assign("order_type", $order_type);

    $arrData = null;
    $arrResult = $pReportCall->ObtainReportCall($limit,$offset,$date_ini,$date_end,$type,$value,$order_by,$order_type);
    if ($pReportCall->errMsg != '') {
    	$smarty->assign('mb_message', $pReportCall->errMsg);
    }

    $order_type = ($order_type == "desc")?"asc":"desc";

    if(is_array($arrResult) && $total>0){
        foreach($arrResult as $key => $val){
            $ext = $val['extension'];
            $jsGraph = top10PopupHref($module_name, $ext, $date_ini, $date_end);

            $arrTmp = array();
            $arrTmp[0] = htmlspecialchars((string)$ext, ENT_QUOTES, 'UTF-8');
            $arrTmp[1] = htmlspecialchars((string)$val['user_name'], ENT_QUOTES, 'UTF-8');
            $arrTmp[2] = $val['num_incoming_call'];
            $arrTmp[3] = $val['num_outgoing_call'];
            $arrTmp[4] = "<label style='color: green;' title='{$val['duration_incoming_call']} "._tr('seconds')."'>".$pReportCall->Sec2HHMMSS($val['duration_incoming_call'])."</label>";
            $arrTmp[5] = "<label style='color: green;' title='{$val['duration_outgoing_call']} "._tr('seconds')."'>".$pReportCall->Sec2HHMMSS($val['duration_outgoing_call'])."</label>";
            $arrTmp[6] = "<a href=\"$jsGraph\">"._tr('Call Details')."</a>";

            $arrData[] = $arrTmp;
        }
    }
    $img = "<img src='images/flecha_$order_type.png' border='0' align='absmiddle'>";

    $leyend_1 = "<a class='link_summary_off' href='$url&amp;order_by=1&amp;order_type=asc'>"._tr("Extension")."</a>";
    $leyend_2 = "<a class='link_summary_off' href='$url&amp;order_by=2&amp;order_type=asc'>"._tr("User name")."</a>";
    $leyend_3 = "<a class='link_summary_off' href='$url&amp;order_by=3&amp;order_type=asc'>"._tr("Num. Incoming Calls")."</a>";
    $leyend_4 = "<a class='link_summary_off' href='$url&amp;order_by=4&amp;order_type=asc'>"._tr("Num. Outgoing Calls")."</a>";
    $leyend_5 = "<a class='link_summary_off' href='$url&amp;order_by=5&amp;order_type=asc'>"._tr("Sec. Incoming Calls")."</a>";
    $leyend_6 = "<a class='link_summary_off' href='$url&amp;order_by=6&amp;order_type=asc'>"._tr("Sec. Outgoing Calls")."</a>";


    if($order_by == 1)      $leyend_1 = "<a class='link_summary_on' href='$url&amp;order_by=1&amp;order_type=$order_type'>"._tr("Extension")."&nbsp;$img</a>";
    else if($order_by == 2) $leyend_2 = "<a class='link_summary_on' href='$url&amp;order_by=2&amp;order_type=$order_type'>"._tr("User name")."&nbsp;$img</a>";
    else if($order_by == 3) $leyend_3 = "<a class='link_summary_on' href='$url&amp;order_by=3&amp;order_type=$order_type'>"._tr("Num. Incoming Calls")."&nbsp;$img</a>";
    else if($order_by == 4) $leyend_4 = "<a class='link_summary_on' href='$url&amp;order_by=4&amp;order_type=$order_type'>"._tr("Num. Outgoing Calls")."&nbsp;$img</a>";
    else if($order_by == 5) $leyend_5 = "<a class='link_summary_on' href='$url&amp;order_by=5&amp;order_type=$order_type'>"._tr("Sec. Incoming Calls")."&nbsp;$img</a>";
    else if($order_by == 6) $leyend_6 = "<a class='link_summary_on' href='$url&amp;order_by=6&amp;order_type=$order_type'>"._tr("Sec. Outgoing Calls")."&nbsp;$img</a>";

    $arrGrid =
        array("title"    => _tr("Summary by Extension"),
              "icon"     => "images/list.png",
              "width"    => "100%",
              "start"    => ($total==0) ? 0 : $offset + 1,
              "end"      => $end,
              "total"    => $total,
              "url"      => $urlFields,
              "columns"  => array(
		            0 => array("name"      => $leyend_1,
                               "property1" => ""),
		            1 => array("name"      => $leyend_2,
                               "property1" => ""),
		            2 => array("name"      => $leyend_3,
                               "property1" => ""),
                    3 => array("name"      => $leyend_4,
                               "property1" => ""),
                    4 => array("name"      => $leyend_5,
                               "property1" => ""),
                    5 => array("name"      => $leyend_6,
                               "property1" => ""),
                    6 => array("name"      => _tr("Details"),
                               "property1" => ""),
                                        )
                    );

    //inicio de la sección de filtro
    $arrFormFilterReportCall = createFieldForm();
    $oFilterForm = new paloForm($smarty, $arrFormFilterReportCall);
    $_POST['option_fil'] = $type;
    $_POST['value_fil'] = $value;
    $_POST['date_from'] = $date_from;
    $_POST['date_to']   = $date_to;
    $smarty->assign("SHOW", _tr("Show"));

    if($_POST["date_from"]==="")
        $_POST["date_from"]  = " ";

    if($_POST['date_to']==="")
        $_POST['date_to']  = " ";

    $oGrid->addFilterControl(_tr("Filter applied: ")._tr("Start Date")." = ".summaryByExtensionFilterDate($date_from).", "._tr("End Date")." = ".
    summaryByExtensionFilterDate($date_to), $_POST, array("date_from" => date("d M Y"),"date_to" => date("d M Y")),true);

    $valueType = "";
    if(!is_null($type)){
        if($type=="Ext")
            $valueType=_tr("Extension");
        else
            $valueType=_tr("User");
    }
    $oGrid->addFilterControl(_tr("Filter applied: ").$valueType." = ".$value, $_POST, array("option_fil" => "Ext","value_fil" => ""));


    $htmlFilter = $oFilterForm->fetchForm("$local_templates_dir/filter.tpl","",$_POST);
    //fin de la sección de filtro

    $oGrid->showFilter(trim($htmlFilter));
    $contenidoModulo = $oGrid->fetchGrid($arrGrid, $arrData);

    return $contenidoModulo;
}

/**
 * Fecha del filtro ("d M Y", como la entrega el selector) para la línea «Filtro aplicado», con el
 * mes abreviado traducido por el catálogo de idioma (no depende del locale de PHP). Devuelve
 * HTML escapado; una fecha vacía o que no se puede leer se muestra tal cual, escapada.
 */
function summaryByExtensionFilterDate($value)
{
    $value = trim((string)$value);
    $ts = ($value === '') ? FALSE : strtotime($value);
    if ($ts === FALSE) return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return htmlspecialchars(date('d', $ts).' '._tr(date('M', $ts)).' '.date('Y', $ts), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function createFieldForm(){
    $arrFormElements = array(
            "option_fil"=> array( "LABEL"                  => _tr("Filter by"),
                                  "REQUIRED"               => "no",
                                  "INPUT_TYPE"             => "SELECT",
                                  "INPUT_EXTRA_PARAM"      => array("Ext"=>_tr("Extension"),"User"=>_tr("User")),
                                  "VALIDATION_TYPE"        => "text",
                                  "EDITABLE"               => "yes",
                                  "VALIDATION_EXTRA_PARAM" => ""),
            "value_fil" => array( "LABEL"                  => "",
                                  "REQUIRED"               => "no",
                                  "INPUT_TYPE"             => "TEXT",
                                  "INPUT_EXTRA_PARAM"      => "",
                                  "VALIDATION_TYPE"        => "numeric",
                                  "VALIDATION_EXTRA_PARAM" => ""),
            "date_from" => array( "LABEL"                  => _tr("Start date"),
                                  "REQUIRED"               => "yes",
                                  "INPUT_TYPE"             => "DATE",
                                  "INPUT_EXTRA_PARAM"      => array("FORMAT" => "%d %b %Y"),
                                  "VALIDATION_TYPE"        => "ereg",
                                  "VALIDATION_EXTRA_PARAM" => "^[[:digit:]]{1,2}[[:space:]]+[[:alnum:]]{3}[[:space:]]+[[:digit:]]{4}$"),
            "date_to"   => array( "LABEL"                  => _tr("End date"),
                                  "REQUIRED"               => "yes",
                                  "INPUT_TYPE"             => "DATE",
                                  "INPUT_EXTRA_PARAM"      => array("FORMAT" => "%d %b %Y"),
                                  "VALIDATION_TYPE"        => "ereg",
                                  "VALIDATION_EXTRA_PARAM" => "^[[:digit:]]{1,2}[[:space:]]+[[:alnum:]]{3}[[:space:]]+[[:digit:]]{4}$"),
                    );
    return $arrFormElements;
}

/**
 * href (escapado como HTML) del enlace que abre el popup Top 10. La URL se
 * construye con un '&' simple (construirURL() ya une con '&amp;', que
 * se escaparía dos veces) y solo lleva los parámetros del popup.
 */
function top10PopupHref($module_name, $ext, $date_ini, $date_end)
{
    $urlGraph = '?'.http_build_query(array(
        'menu'      =>  $module_name,
        'action'    =>  'graph',
        'rawmode'   =>  'yes',
        'ext'       =>  (string)$ext,
        'dini'      =>  $date_ini,
        'dfin'      =>  $date_end,
    ), '', '&', PHP_QUERY_RFC1738);
    return htmlspecialchars('javascript: popup_ventana('.
        json_encode($urlGraph, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE).');',
        ENT_QUOTES, 'UTF-8');
}

/**
 * Datasets de Chart.js para el popup Top 10, como una cadena JSON segura para incrustar
 * dentro de un elemento <script>.
 */
function top10ChartsJSON($pReportCall, $date_ini, $date_end, $ext)
{
    $charts = array(
        'incoming'  =>  $pReportCall->top10ChartData($date_ini, $date_end, $ext, 'dst'),
        'outgoing'  =>  $pReportCall->top10ChartData($date_ini, $date_end, $ext, 'src'),
        'nodata'    =>  _tr('No data to display'),
    );
    return json_encode($charts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        | JSON_INVALID_UTF8_SUBSTITUTE);
}

function graphLinks($smarty, $module_name, $local_templates_dir, &$pDB_cdr)
{
    $rxDate = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';
    $ext = (isset($_GET['ext']) && is_string($_GET['ext'])) ? trim($_GET['ext']) : '';
    $dini = (isset($_GET['dini']) && is_string($_GET['dini']) && preg_match($rxDate, $_GET['dini']))
        ? $_GET['dini'] : date('Y-m-d').' 00:00:00';
    $dfin = (isset($_GET['dfin']) && is_string($_GET['dfin']) && preg_match($rxDate, $_GET['dfin']))
        ? $_GET['dfin'] : date('Y-m-d').' 23:59:59';

    $pReportCall = new paloSantoReportCall($pDB_cdr);
    $sJSON = top10ChartsJSON($pReportCall, $dini, $dfin, $ext);
    // Chart.js 4 compartido por el framework (libs/js/chart.js)
    $sChartJS = 'libs/js/chart.js/chart.umd.min.js';

    $sPlantilla = <<<PLANTILLA_GRAPH
<!DOCTYPE html>
<html>
<head><meta charset="UTF-8"><title>Top 10</title>
<script type="text/javascript" src="$sChartJS"></script>
<style>.top10{width:700px;max-width:100%;margin:0 auto 20px auto;}</style>
</head>
<body>
<div class="top10"><canvas id="top10_incoming" width="700" height="300"></canvas></div>
<div class="top10"><canvas id="top10_outgoing" width="700" height="300"></canvas></div>
<script type="text/javascript">
(function () {
    var charts = $sJSON;
    var colors = ['#1f77b4','#d62728','#ffdd00','#8c564b','#2ca02c','#ff7f0e',
        '#e377c2','#9467bd','#7f7f7f','#bcbd22','#c5b0d5'];
    ['incoming', 'outgoing'].forEach(function (k) {
        var c = charts[k];
        var empty = (c.values.length == 0);
        new Chart(document.getElementById('top10_' + k).getContext('2d'), {
            type: 'pie',
            data: {
                labels: empty ? [charts.nodata] : c.labels,
                datasets: [{
                    data: empty ? [1] : c.values,
                    backgroundColor: empty ? ['#dddddd'] : colors.slice(0, c.values.length)
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    title: { display: true, text: c.title },
                    legend: { position: 'right' },
                    tooltip: { enabled: !empty }
                }
            }
        });
    });
})();
</script>
</body>
</html>
PLANTILLA_GRAPH;
    return $sPlantilla;
}

function getAction()
{
    if(getParameter("show")) //Parámetro recibido por POST (envío del formulario)
        return "show";
    else if(getParameter("action")=="show") //Parámetro recibido por GET (patrón de comandos, enlaces)
        return "show";
    else if(getParameter("action")=="graph") //Parámetro recibido por GET (patrón de comandos, enlaces)
        return "graph";
    else
        return "report";
}

/**
 * C-09: aviso cuando la fecha de inicio es posterior a la de fin. Devuelve el mensaje traducido,
 * o '' si el rango es válido o alguna fecha no se puede leer.
 */
function summaryByExtensionDateRangeError($start, $end)
{
    $tsStart = strtotime((string)$start);
    $tsEnd = strtotime((string)$end);
    if ($tsStart === FALSE || $tsEnd === FALSE || $tsStart <= $tsEnd) return '';
    return _tr('Start date cannot be later than end date');
}
?>
