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
  | Issabel version 0.5                                                  |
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
  $Id: index.php,v 1.1.1.1 2007/07/06 21:31:56 gcarrillo Exp $ */

function _moduleContent(&$smarty, $module_name)
{
    include_once "libs/paloSantoGrid.class.php";
    include_once "libs/paloSantoDB.class.php";
    include_once "libs/paloSantoForm.class.php";
    include_once "libs/paloSantoConfig.class.php";
    include_once "libs/paloSantoCDR.class.php";
    require_once "libs/misc.lib.php";
    include_once "libs/paloSantoRate.class.php";
    include_once "libs/paloSantoTrunk.class.php";
    // El gráfico circular se dibuja en el cliente con Chart.js 4 (libs/js/chart.js, cargado por dest_distribution.tpl)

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


    $MAX_DAYS=60;

    $arrData = array();
    $smarty->assign("menu","dest_distribution");

    $smarty->assign("Filter",_tr('Filter'));




    $arrFormElements = array(
            "date_start"  => array(
                "LABEL"                  => _tr("Start Date"),
                "REQUIRED"               => "yes",
                "INPUT_TYPE"             => "DATE",
                "INPUT_EXTRA_PARAM"      => "",
                "VALIDATION_TYPE"        => "ereg",
                "VALIDATION_EXTRA_PARAM" => "^[[:digit:]]{1,2}[[:space:]]+[[:alnum:]]{3}[[:space:]]+[[:digit:]]{4}$"),
            "date_end"    => array(
                "LABEL"                  => _tr("End Date"),
                "REQUIRED"               => "yes",
                "INPUT_TYPE"             => "DATE",
                "INPUT_EXTRA_PARAM"      => "",
                "VALIDATION_TYPE"        => "ereg",
                "VALIDATION_EXTRA_PARAM" => "^[[:digit:]]{1,2}[[:space:]]+[[:alnum:]]{3}[[:space:]]+[[:digit:]]{4}$"),
            "criteria"  => array(
                "LABEL"                  => _tr("Criteria"),
                "REQUIRED"               => "yes",
                "INPUT_TYPE"             => "SELECT",
                "INPUT_EXTRA_PARAM"      => array(
                    "minutes"            => _tr("Distribution by Time"),
                    "num_calls"          => _tr("Distribution by Number of Calls"),
                    "charge"             => _tr("Distribution by Cost")),
                "VALIDATION_TYPE"        => "text",
                "VALIDATION_EXTRA_PARAM" => ""),
            );

    $oFilterForm = new paloForm($smarty, $arrFormElements);

    // Por omision las fechas toman el sgte. valor (la fecha de hoy)
    $date_start = date("Y-m-d") . " 00:00:00";
    $date_end   = date("Y-m-d") . " 23:59:59";
    $value_criteria ="minutes";


    if(isset($_POST['filter'])) {
        if($oFilterForm->validateForm($_POST)) {
            // Exito, puedo procesar los datos ahora.
            $date_start = translateDate($_POST['date_start']) . " 00:00:00";
            $date_end   = translateDate($_POST['date_end']) . " 23:59:59";
            //valido que no exista diferencia mayor de 31 dias entre las fechas
            $inicio=strtotime($date_start);
            $fin=strtotime($date_end);
            $num_dias=($fin-$inicio)/86400;
            if ($num_dias>$MAX_DAYS){
                $_POST['date_start']=date("d M Y");
                $_POST['date_end']=date("d M Y");
                $date_start = date("Y-m-d"). " 00:00:00";
                $date_end   = date("Y-m-d"). " 23:59:59";
                $smarty->assign("mb_title", _tr("Validation Error"));
                $smarty->assign("mb_message", ""._tr('Date Range spans maximum number of days').":$MAX_DAYS");
            }
            $value_criteria = destDistributionCriteria($_POST['criteria']);
            $arrFilterExtraVars = array("date_start" => $_POST['date_start'], "date_end" => $_POST['date_end'],"criteria"=>$_POST['criteria']);
        } else {
            // Error
            $smarty->assign("mb_title", _tr("Validation Error"));
            $arrErrores=$oFilterForm->arrErroresValidacion;
            $strErrorMsg = "<b>"._tr('The following fields contain errors').":</b><br>";
            foreach($arrErrores as $k=>$v) {
                $strErrorMsg .= "$k, ";
            }
            $strErrorMsg .= "";
            $smarty->assign("mb_message", $strErrorMsg);
        }
        $htmlFilter = $contenidoModulo=$oFilterForm->fetchForm("$local_templates_dir/dest_dist_filter.tpl", "", $_POST);

    } else if(isset($_GET['date_start']) && isset($_GET['date_end'])) {
        //valido que no exista diferencia mayor de 31 dias entre las fechas
        $date_start = destDistributionDate($_GET['date_start']) . " 00:00:00";
        $date_end   = destDistributionDate($_GET['date_end']) . " 23:59:59";

        $inicio=strtotime($date_start);
        $fin=strtotime($date_end);
        $num_dias=($fin-$inicio)/86400;
        if ($num_dias>$MAX_DAYS){
            $_GET['date_start']=date("d M Y");
            $_GET['date_end']=date("d M Y");
            $date_start = date("Y-m-d"). " 00:00:00";
            $date_end   = date("Y-m-d"). " 23:59:59";
            $smarty->assign("mb_title", _tr("Validation Error"));
            $smarty->assign("mb_message", ""._tr('Date Range spans maximum number of days').":$MAX_DAYS");
        }

        $value_criteria = destDistributionCriteria(isset($_GET['criteria']) ? $_GET['criteria'] : '');
        $arrFilterExtraVars = array("date_start" => $_GET['date_start'], "date_end" => $_GET['date_end'],"criteria"=>$_GET['criteria']);
        $htmlFilter = $contenidoModulo=$oFilterForm->fetchForm("$local_templates_dir/dest_dist_filter.tpl", "", $_GET);
    } else {
        $date_start = date("Y-m-d"). " 00:00:00";
        $date_end   = date("Y-m-d"). " 23:59:59";
        $htmlFilter = $contenidoModulo=$oFilterForm->fetchForm("$local_templates_dir/dest_dist_filter.tpl", "",
                array('date_start' => date("d M Y"), 'date_end' => date("d M Y"), 'criteria'=>'minutes'));
    }

    //obtener los datos a mostrar



    $type_graph=$value_criteria;
    $sRangeError = destDistributionDateRangeError($date_start, $date_end);
    if ($sRangeError !== '') {
        $smarty->assign(array('mb_title' => _tr('Validation Error'), 'mb_message' => $sRangeError));
    }

    //consulto cuales son los trunks de salida

    $data_graph = leerDatosGrafico($type_graph, $date_start, $date_end);
    $title_sumary = $data_graph['title_sumary'];

    // Datos de Chart.js, renderizados por themes/default/js/javascript.js
    $smarty->assign('CHART_DATA', destDistributionChartJson($data_graph));
    $smarty->assign('NO_RECORDS', _tr("No records found"));

    $results = array();
    if (count($data_graph["values"])>0){
        $mostrarSumario=TRUE;
        $total_valores=array_sum($data_graph["values"]);
        $resultados=$data_graph["values"];
        foreach ($resultados as $pos => $valor){
            $results[]=array(htmlspecialchars((string)$data_graph['legend'][$pos], ENT_QUOTES, 'UTF-8'),
                    destDistributionValue($valor, $type_graph),
                    number_format(($total_valores != 0) ? ($valor/$total_valores)*100 : 0, 2)
                    );
        }
        if (count($results)>1)
            $results[]=array("<b>Total<b>",
                    "<b>".destDistributionValue($total_valores, $type_graph)."<b>",
                    "<b>".number_format(100,2)."<b>"
                    );

        $smarty->assign("Rate_Name", _tr("Rate Name"));
        $smarty->assign("Title_Criteria", $title_sumary);
        $smarty->assign("results", $results);
    }else
        $mostrarSumario=FALSE;
    $smarty->assign("mostrarSumario", $mostrarSumario);
    $smarty->assign("contentFilter", $htmlFilter);
    $smarty->assign("title", _tr('Destination Distribution'));
    $smarty->assign("icon","images/bardoc.png");
    return $smarty->fetch("file:$local_templates_dir/dest_distribution.tpl");
}

function leerDatosGrafico($type_graph, $date_start, $date_end)
{
    global $arrConf;
    global $arrConfModule;

    $MAX_SLICES=10;

    $pConfig = new paloConfig("/etc", "amportal.conf", "=", "[[:space:]]*=[[:space:]]*");
    $arrConfig = $pConfig->leer_configuracion(false);

    $pDBSQLite = new paloDB($arrConfModule['dsn_conn_database_2']);
    if(!empty($pDBSQLite->errMsg)) {
        echo ""._tr('ERROR').": ".htmlspecialchars($pDBSQLite->errMsg, ENT_QUOTES, 'UTF-8')." <br>";
    }
    $pRate = new paloRate($pDBSQLite);
    if(!empty($pRate->errMsg)) {
        echo ""._tr('ERROR').": ".htmlspecialchars($pRate->errMsg, ENT_QUOTES, 'UTF-8')." <br>";
    }

    $pDBSet = new paloDB($arrConf['tlania_dsn']['settings']);
    $pDBTrunk = new paloDB($arrConfModule['dsn_conn_database_1']);
    $oTrunk    = new paloTrunk($pDBTrunk);
    $grupos = NULL;
    $troncales = $oTrunk->getExtendedTrunksBill($grupos, $arrConfig['ASTETCDIR']['valor'].'/chan_dahdi.conf');//ej array("DAHDI/1","DAHDI/2");

    $pDB     = new paloDB(generarDSNSistema('asteriskuser', 'asteriskcdrdb'));
    $oCDR    = new paloSantoCDR($pDB);
    $arrCDR  = $oCDR->obtenerCDRs("", 0, $date_start,$date_end, "", "","ANSWERED","outgoing",$troncales);

    $total = is_array($arrCDR) ? $arrCDR['NumRecords'][0] : 0;
    $num_calls=array();
    $minutos=array();
    $val_charge=array();
    $nombre_rate=array();
    $title_sumary = NULL;
    $nombres_tarifas = array();
    $data = array();

    if ($total>0){
        foreach($arrCDR['Data'] as $cdr) {
            $trunk = destDistributionTrunk($cdr[4], $grupos);
            //tengo que buscar la tarifa para el numero de telefono
            $numero=$cdr[2];
            $tarifa=array();
            $rate_name="";
            $charge=0;
            $bExito=$pRate->buscarTarifa($numero,$tarifa,$trunk);
            if (!count($tarifa)>0 && ($bExito)) $bExito=$pRate->buscarTarifa($numero,$tarifa,'None');
            if (!$bExito)
            {
                echo ""._tr('ERROR').": ".htmlspecialchars($pRate->errMsg, ENT_QUOTES, 'UTF-8')." <br>";
            }else
            {

                //verificar si tiene tarifa
                if (count($tarifa)>0)
                {
                    foreach ($tarifa as $id_tarifa=>$datos_tarifa)
                    {
                        $rate_name=$datos_tarifa['name'];
                        $id_rate=$datos_tarifa['id'];
                        $charge=(($cdr[8]/60)*$datos_tarifa['rate'])+$datos_tarifa['offset'];
                    }
                }else
                {
                    $rate_name=_tr("default");
                    $id_rate=0;
                    //no tiene tarifa buscar tarifa por omision
                    //por ahora para probar $1 el minuto
                    $rate=get_key_settings($pDBSet,"default_rate");
                    $rate_offset=get_key_settings($pDBSet,"default_rate_offset");
                    $charge=(($cdr[8]/60)*$rate)+$rate_offset;
                }
                $nombre_rate[$id_rate]=$rate_name;
                if (!isset($minutos[$id_rate])) $minutos[$id_rate]=0;
                if (!isset($num_calls[$id_rate])) $num_calls[$id_rate]=0;
                if (!isset($val_charge[$id_rate])) $val_charge[$id_rate]=0;
                $minutos[$id_rate]+=($cdr[8]/60);
                $num_calls[$id_rate]++;
                $val_charge[$id_rate]+=$charge;
            }
        }

        //ordenar los valores a mostrar
        arsort($num_calls);
        arsort($minutos);
        arsort($val_charge);

        //verificar que los valores no excedan el numero de slices del pie
        //numero de llamadas

        if (count($num_calls)>$MAX_SLICES){
            $i=1;
            foreach($num_calls as $id_rate=>$valor)
            {

                if ($i>$MAX_SLICES-1){
                    if (!isset($valores_num_calls['otros'])) $valores_num_calls['otros']=0;
                    $valores_num_calls['otros']+=$valor;
                }
                else
                    $valores_num_calls[$id_rate]=$valor;
                $i++;
            }
        }else
            $valores_num_calls=$num_calls;

        //minutos
        if (count($minutos)>$MAX_SLICES){
            $i=1;
            foreach($minutos as $id_rate=>$valor)
            {
                if ($i>$MAX_SLICES-1){
                    if (!isset($valores_minutos['otros'])) $valores_minutos['otros']=0;
                    $valores_minutos['otros']+=$valor;
                }
                else
                    $valores_minutos[$id_rate]=$valor;
                $i++;
            }
        }else
            $valores_minutos=$minutos;


        //cargo
        if (count($val_charge)>$MAX_SLICES){
            $i=1;
            foreach($val_charge as $id_rate=>$valor)
            {
                if ($i>$MAX_SLICES-1){
                    if (!isset($valores_charge['otros'])) $valores_charge['otros']=0;
                    $valores_charge['otros']+=$valor;
                }
                else
                    $valores_charge[$id_rate]=$valor;
                $i++;
            }
        }else
            $valores_charge=$val_charge;

        if ($type_graph=="minutes"){
            $titulo=_tr("Distribution by Time");
            $valores_grafico=$valores_minutos;
            $title_sumary=_tr("Minutes");
        }elseif ($type_graph=="charge"){
            $titulo=_tr("Distribution by Cost");
            $valores_grafico=$valores_charge;
            $title_sumary=_tr("Cost");
        }
        else{
            $titulo=_tr("Distribution by Number of Calls");
            $valores_grafico=$valores_num_calls;
            $title_sumary=_tr("Number of Calls");
        }

        //nombres de tarifas para leyenda
        foreach ($valores_grafico as $id=>$valor)
        {
            $nombres_tarifas[]=isset($nombre_rate[$id])?$nombre_rate[$id]:_tr("others");
        }

        $data=array_values($valores_grafico);
    }else
    {
        if ($type_graph=="minutes"){
            $titulo=_tr("Distribution by Time");
        }elseif ($type_graph=="charge"){
            $titulo=_tr("Distribution by Cost");
        }
        else{
            $titulo=_tr("Distribution by Number of Calls");
        }
        $nombres_tarifas=$data=array();
    }
    //formar la estructura a pasar al pie

    $data_graph=array(
            "values"=>$data,
            "legend"=>$nombres_tarifas,
            "title"=>$titulo,
            "title_sumary"=>$title_sumary,
            );
    return $data_graph;
}

// Criterios de gráfico permitidos; cualquier otro recurre a "minutes"
function destDistributionCriteria($criteria)
{
    return (is_string($criteria) && in_array($criteria, array('minutes', 'num_calls', 'charge'), TRUE))
        ? $criteria : 'minutes';
}

// C-15: el número de llamadas se muestra sin decimales; minutos y costo con dos
function destDistributionValue($valor, $type_graph)
{
    return number_format($valor, ($type_graph == 'num_calls') ? 0 : 2);
}

// "d M Y" (o yyyy-mm-dd) a yyyy-mm-dd; hoy cuando es inválido
function destDistributionDate($sDate)
{
    $sDate = is_string($sDate) ? $sDate : '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $sDate)) {
        $sDate = translateDate($sDate);
        $sDate = is_string($sDate) ? $sDate : '';
    }
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/D', $sDate, $regs) &&
        checkdate((int)$regs[2], (int)$regs[3], (int)$regs[1])) {
        return sprintf('%04d-%02d-%02d', $regs[1], $regs[2], $regs[3]);
    }
    return date('Y-m-d');
}

/**
 * Troncal con la que se busca una tarifa, a partir del dstchannel del CDR: los puertos DAHDI se asignan a
 * su grupo ("DAHDI/3-1" -> "DAHDI/g<group>"), cualquier otro canal pierde su
 * "-<suffix>" ("PJSIP/my-trunk-0000002a" -> "PJSIP/my-trunk").
 */
function destDistributionTrunk($channel, $grupos)
{
    $channel = (string)$channel;
    if (preg_match('!^DAHDI/([[:digit:]]+)!i', $channel, $regs) &&
        is_array($grupos) && isset($grupos[(int)$regs[1]])) {
        return 'DAHDI/g'.$grupos[(int)$regs[1]];
    }
    return preg_replace('/-[^-\/]*$/', '', $channel);
}

// Datos del gráfico como JSON seguro para imprimir dentro de un elemento <script>
function destDistributionChartJson($data_graph)
{
    $legend = array();
    foreach ($data_graph['legend'] as $l) $legend[] = (string)$l;
    $values = array();
    foreach ($data_graph['values'] as $v) $values[] = round((float)$v, 2);
    return json_encode(array(
        'title'  => (string)$data_graph['title'],
        'labels' => $legend,
        'values' => $values,
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
}

/**
 * C-09: aviso cuando la fecha de inicio es posterior a la de fin. Devuelve el mensaje traducido,
 * o '' si el rango es válido o alguna fecha no se puede leer.
 */
function destDistributionDateRangeError($start, $end)
{
    $tsStart = strtotime((string)$start);
    $tsEnd = strtotime((string)$end);
    if ($tsStart === FALSE || $tsEnd === FALSE || $tsStart <= $tsEnd) return '';
    return _tr('Start date cannot be later than end date');
}
?>
