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
  $Id: index.php, Mon 17 Jun 2024 10:33:20 AM EDT, nicolas@issabel.com
*/
include_once "libs/paloSantoGrid.class.php";
include_once "libs/paloSantoDB.class.php";
include_once "libs/paloSantoForm.class.php";
include_once "libs/paloSantoConfig.class.php";
include_once "libs/paloSantoCDR.class.php";
include_once "libs/paloSantoJSON.class.php";
require_once "libs/misc.lib.php";

function _moduleContent(&$smarty, $module_name)
{
    require_once "modules/$module_name/libs/ringgroup.php";
    require_once "modules/$module_name/libs/queues.php";

    //incluir archivos del módulo
    include_once "modules/$module_name/configs/default.conf.php";

    load_language_module($module_name);

    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de las plantillas personalizadas
    $base_dir=dirname($_SERVER['SCRIPT_FILENAME']);
    $templates_dir=(isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir="$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];
    
    //Filtrar los canales locales ;2 del campo channel
    $filterLocalChannel = true;

    // DSN para consulta de cdrs
    $dsn  = generarDSNSistema('asteriskuser', 'asteriskcdrdb');
    $pDB  = new paloDB($dsn);
    $oCDR = new paloSantoCDR($pDB);

    $pDBACL = new paloDB($arrConf['tlania_dsn']['acl']);
    if (!empty($pDBACL->errMsg)) {
        return "ERROR DE DB: $pDBACL->errMsg";
    }
    $pACL = new paloACL($pDBACL);
    if (!empty($pACL->errMsg)) {
        return "ERROR DE ACL: $pACL->errMsg";
    }
    $user = $_SESSION['tlania_user'];
    $extension = $pACL->getUserExtension($user);
    if ($extension == '') $extension = NULL;

    $bPuedeVerTodos = hasModulePrivilege($user, $module_name, 'reportany');

    // Sólo el administrador puede consultar con $extension == NULL
    if (is_null($extension)) {
        if ($bPuedeVerTodos)
            $smarty->assign("mb_message", "<b>"._tr("no_extension")."</b>");
        else{
            $smarty->assign("mb_message", "<b>"._tr("contact_admin")."</b>");
            return "";
        }
    }

    $bPuedeBorrar = hasModulePrivilege($user, $module_name, 'deleteany');

    // DSN para consulta de ringgroups
    $dsn_asterisk = generarDSNSistema('asteriskuser', 'asterisk');
    $pDB_asterisk = new paloDB($dsn_asterisk);
    $oRG          = new RingGroup($pDB_asterisk);
    $dataRG       = $oRG->getRingGroup();
    $oQueue       = new Queue($pDB_asterisk);
    $dataQueue    = $oQueue->getQueue();
    $dataRG       = $dataRG + $dataQueue;
    $dataRG['']  = _tr('(Any ringgroup)');

    $disableCel = false;
    $query      = "DESC asteriskcdrdb.cel";
    $result     = $pDB->genQuery($query);
    if ($result === false) {
        $disableCel=true;
    }

    // Cadenas estáticas en la plantilla
    $smarty->assign(array(
        "Filter"    =>  _tr("Filter"),
    ));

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
        "field_name"  => array(
                            "LABEL"                  => _tr("Field Name"),
                            "REQUIRED"               => "no",
                            "INPUT_TYPE"             => "SELECT",
                            "INPUT_EXTRA_PARAM"      => array( "dst"         => _tr("Destination"),
                                                               "src"         => _tr("Source"),
                                                               "channel"     => _tr("Src. Channel"),
                                                               "accountcode" => _tr("Account Code"),
                                                               "dstchannel"  => _tr("Dst. Channel"),
                                                               "did"         => _tr("DID"),
                                                               "userfield"   => _tr("User Field")),
                            "VALIDATION_TYPE"        => "ereg",
                            "VALIDATION_EXTRA_PARAM" => "^(dst|src|channel|dstchannel|accountcode|userfield|did)$"),
        "field_pattern" => array(
                            "LABEL"                  => _tr("Field"),
                            "REQUIRED"               => "no",
                            "INPUT_TYPE"             => "TEXT",
                            "INPUT_EXTRA_PARAM"      => "",
                            "VALIDATION_TYPE"        => "ereg",
                            "VALIDATION_EXTRA_PARAM" => "^[\*|[:alnum:]@_\.,\/\-]+$"),
        "status"  => array(
                            "LABEL"                  => _tr("Status"),
                            "REQUIRED"               => "no",
                            "INPUT_TYPE"             => "SELECT",
                            "INPUT_EXTRA_PARAM"      => array(
                                                        "ALL"         => _tr("ALL"),
                                                        "ANSWERED"    => _tr("ANSWERED"),
                                                        "BUSY"        => _tr("BUSY"),
                                                        "FAILED"      => _tr("FAILED"),
                                                        "NO ANSWER"  => _tr("NO ANSWER"),
                                                        "CONGESTION" => _tr("CONGESTION")),
                            "VALIDATION_TYPE"        => "text",
                            "VALIDATION_EXTRA_PARAM" => ""),
        "ringgroup"  => array(
                            "LABEL"                  => _tr("Ring Group"),
                            "REQUIRED"               => "no",
                            "INPUT_TYPE"             => "SELECT",
                            "INPUT_EXTRA_PARAM"      => $dataRG ,
                            "VALIDATION_TYPE"        => "text",
                            "VALIDATION_EXTRA_PARAM" => ""),
         "queue"  => array(
                            "LABEL"                  => _tr("Queue"),
                            "REQUIRED"               => "no",
                            "INPUT_TYPE"             => "SELECT",
                            "INPUT_EXTRA_PARAM"      => $dataQueue ,
                            "VALIDATION_TYPE"        => "text",
                            "VALIDATION_EXTRA_PARAM" => ""),
        "limit"  => array(  
                            "LABEL"                  => _tr("Limit"),
                            "REQUIRED"               => "no",
                            "INPUT_TYPE"             => "SELECT",
                            "INPUT_EXTRA_PARAM"      => array(
                                                        "100000" => _tr("100.000"),
                                                        "50000"  => _tr("50.000"),
                                                        "20000"  => _tr("20.000"),
                                                        "10000"  => _tr("10.000"),
                                                        "1000"   => _tr("1.000")),
                            "VALIDATION_TYPE"        => "text",
                            "VALIDATION_EXTRA_PARAM" => ""),
        "timeInSecs"     => array( 
                            "LABEL"                  => _tr("Show time in Secs"),
                            "REQUIRED"               => "no",
                            "INPUT_TYPE"             => "CHECKBOX",
                            "INPUT_EXTRA_PARAM"      => "",
                            "VALIDATION_TYPE"        => "text",
                            "VALIDATION_EXTRA_PARAM" => "",
                            "EDITABLE"               => "yes"),
        );

    $oFilterForm = new paloForm($smarty, $arrFormElements);

    // Parámetros base y validación de parámetros
    $url = array('menu' => $module_name);
    $paramFiltroBase = $paramFiltro = array(
        'date_start'    => date("d M Y"),
        'date_end'      => date("d M Y"),
        'field_name'    => 'dst',
        'field_pattern' => '',
        'status'        => 'ALL',
        'ringgroup'     =>  '',
        'limit'         => '100000',
        'timeInSecs'    => 'off',
    );
    foreach (array_keys($paramFiltro) as $k) {
        if (!is_null(getParameter($k))){
            $paramFiltro[$k] = getParameter($k);
        }
    }

    $oGrid  = new paloSantoGrid($smarty);

    if(isset($_REQUEST['loading'])) {
        $content="<html><body><div style='margin:auto; text-align:center'><img src='/modules/$module_name/images/loading.svg'></div>";
        return $content;
    }

    if(isset($_REQUEST['uniqueid'])) {
        $oGrid->setTitle(_tr("CDR Events"));
        $arrColumns =array('eventtime', 'eventtype', 'cid_name', 'cid_num', 'cid_dnid', 'exten', 'appname', 'uniqueid');
        $columnas = implode(",",$arrColumns);

        $arrData = array();
        if (cdrreportCanViewCall($oCDR, $_REQUEST['uniqueid'], $bPuedeVerTodos, $extension)) {
            $sPeticionSQL = "SELECT linkedid FROM cel WHERE uniqueid=? LIMIT 1";
            $tupla = $pDB->fetchTable($sPeticionSQL, FALSE, array($_REQUEST['uniqueid']));
            if (is_array($tupla) && isset($tupla[0][0])) {
                $sPeticionSQL = "SELECT $columnas FROM cel WHERE linkedid=?";
                $arrData = cdrreportCelRows($pDB->fetchTable($sPeticionSQL, FALSE, array($tupla[0][0])));
            }
        }
        $oGrid->setColumns($arrColumns);
        $oGrid->setData($arrData);
        $content = $smarty->fetch("$local_templates_dir/cel.tpl");
        $content.= $oGrid->fetchGrid();
        return $content;
    }

    if($paramFiltro['date_start']==="") {
        $paramFiltro['date_start']  = " ";
    }

    if($paramFiltro['date_end']==="") {
        $paramFiltro['date_end']  = " ";
    }

    if (!$oFilterForm->validateForm($paramFiltro)) {
        $smarty->assign(array(
            'mb_title'      =>  _tr('Validation Error'),
            'mb_message'    =>  '<b>'._tr('The following fields contain errors').':</b><br/>'.
                                implode(', ', array_keys($oFilterForm->arrErroresValidacion)),
        ));
        $paramFiltro = $paramFiltroBase;
        unset($_POST['delete']);    // Se aborta el intento de borrar CDRs, si había uno.
    }
    $valueFieldName = $arrFormElements['field_name']["INPUT_EXTRA_PARAM"][$paramFiltro['field_name']] ?? '';
    $valueStatus    = $arrFormElements['status']["INPUT_EXTRA_PARAM"][$paramFiltro['status']] ?? '';
    $valueRingGRoup = $arrFormElements['ringgroup']["INPUT_EXTRA_PARAM"][$paramFiltro['ringgroup']] ?? '';

    // Tradudir fechas a formato ISO para comparación y para API de CDRs.
    $url = array_merge($url, $paramFiltro);
    $paramFiltro['date_start'] = translateDate($paramFiltro['date_start']).' 00:00:00';
    $paramFiltro['date_end']   = translateDate($paramFiltro['date_end']).' 23:59:59';
    $sRangeError = cdrreportDateRangeError($paramFiltro['date_start'], $paramFiltro['date_end']);
    if ($sRangeError !== '') {
        $smarty->assign(array('mb_title' => _tr('Validation Error'), 'mb_message' => $sRangeError));
    }

    // Valores de filtrado que no se seleccionan mediante filtro
    if (!$bPuedeVerTodos) $paramFiltro['extension'] = $extension;

    // Ejecutar el borrado, si se ha validado. El cuerpo de la respuesta está vacío si hay
    // éxito y es el mensaje de error en otro caso (javascript.js lo muestra).
    if (isset($_POST['delete'])) {
        die(cdrreportDeleteCDRs($oCDR, $paramFiltro, $bPuedeBorrar, $_POST));
    }

    $limit     = $paramFiltro['limit'];
    $timeInSecs = $paramFiltro['timeInSecs'];
    $arrResult = $oCDR->listarCDRs($paramFiltro, $limit, 0, $filterLocalChannel);
    if (!is_array($arrResult)) {
        $smarty->assign(array(
            'mb_title'      =>  _tr('ERROR'),
            'mb_message'    =>  htmlspecialchars((string)$oCDR->errMsg, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
        ));
        $arrResult = array('total' => 0, 'cdrs' => array());
    }
    $total     = count($arrResult['cdrs']);
    $arrData   = cdrreportFormatRows($arrResult['cdrs'], $timeInSecs, !$disableCel);
    $smarty->assign('modalClass','modal-lg');
    $smarty->assign('modalContent','<iframe id="celdetails" onLoad="celFrameLoaded();" src="index.php?menu='.$module_name.'&rawmode=yes&loading=yes" frameborder=0 width="100%" height="100px"></iframe>');

    $cel_code = "
        function showCel(uniqueid) {
            $('#celdetails').attr('src','index.php?menu=".$module_name."&rawmode=yes&uniqueid='+uniqueid);
            $('#gridModal').modal();
            alto = parent.document.body.clientHeight - 150;
            $('#gridModal').css('maxHeight',alto);
            $('#gridModal').css('overflow','scroll');
        }

        function celFrameLoaded() {
            fh = $('#celdetails').contents().find('html').height();
            if(fh==0) {fh=100;}
            $('#celdetails').height(fh);
            $('#gridModal').find('.modal-body').css({
              height: fh, 
            });
            $('.modal-dialog').css('top',$(window).scrollTop());
        }

        $('#gridModal').on('hidden.bs.modal', function () {
            $('#celdetails').attr('src','index.php?menu=".$module_name."&rawmode=yes&loading=yes');
        })
        $('#gridModal').on('shown.bs.modal', function () {
            $('#myInput').trigger('focus')
        })
    ";

    $smarty->assign('customJS',$cel_code);

    $valueLimit = $arrFormElements['limit']["INPUT_EXTRA_PARAM"][$paramFiltro['limit']] ?? '';
    if ($total == $paramFiltro['limit']) {
        $msgLimit =    '<font color=red>'.
                       '<span class="glyphicon glyphicon-info-sign" aria-hidden="true"></span>'." ".
                       _tr("Limit")." = ".$valueLimit.
                       '</font>';
    } else {
        $msgLimit =    '<font color=green>'.
                       '<span class="glyphicon glyphicon-info-sign" aria-hidden="true"></span>'." ".
                       _tr("Limit")." = ".$valueLimit.
                       '</font>';
    }

    $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
    $MsgFilter = "<b>"._tr("Filter applied: ")."</b>".
    '<span class="glyphicon glyphicon-calendar" aria-hidden="true"></span>'." ".
    _tr("Start Date")." = ".cdrreportFilterDate($url['date_start']).", "._tr("End Date")." = ".
    cdrreportFilterDate($url['date_end'])." - ".
    '<span class="glyphicon glyphicon-phone-alt" aria-hidden="true"></span>'." ".
    $h($valueFieldName)." = ".htmlspecialchars($paramFiltro['field_pattern'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'). " - ".
    '<span class="glyphicon glyphicon-tag" aria-hidden="true"></span>'." ".
    _tr("Status")." = ".$h($valueStatus)." - ".
    '<span class="glyphicon glyphicon-list" aria-hidden="true"></span>'." ".
    _tr("Ring Group")." = ".$h($valueRingGRoup)." - ".
    $msgLimit;

    $arrColumns = array(_tr("Date"), _tr("Source"), _tr("Ring Group"), _tr("Destination"), _tr("Src. Channel"),_tr("Account Code"),_tr("Dst. Channel"),_tr("Status"),_tr("Duration"),_tr("UniqueID"),_tr("Recording"), _tr("Cnum"),_tr("Cnam"), _tr("Outbound Cnum"), _tr("DID"), _tr("User Field"));
    $smarty->assign("SHOW",        _tr("Show"));
    $smarty->assign("DELMSG",      _tr("Are you sure you wish to delete CDR(s) Report(s)?"));
    $smarty->assign("DELBTN",      _tr("Delete"));
    $smarty->assign("NOROWSMSG",   _tr("No row(s) selected"));
    // pie de la tabla con las filas seleccionadas (extensión Select de DataTables, javascript.js);
    // con 0 filas no se muestra nada
    $smarty->assign("SELECT_LABELS", json_encode(array('_' => _tr('%d rows selected'), '0' => '',
        '1' => _tr('1 row selected')),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
    $smarty->assign("COLUMNS",     $arrColumns);
    $smarty->assign("FILTER_SHOW", _tr("Show Filter"));
    $smarty->assign("FILTER_MSG",  $MsgFilter);
    $smarty->assign("Filter",      _tr("Filter"));
    // Traducción de DataTables: solo los idiomas con un archivo lang/datatables.<lang>.json;
    // cualquier otro recurre al inglés en lugar de un 404.
    $lang = get_language();
    if (!is_file(__DIR__."/lang/datatables.$lang.json")) $lang = 'en';
    $smarty->assign("LANG",$lang);
    $smarty->assign("module_name", "cdrreport");
    $smarty->assign($arrFormElements); 
    $smarty->assign("CDR", cdrreportJsonForScript($arrData));
    $smarty->assign("CSRF_TOKEN", cdrreportCsrfToken());
    $paramFiltro['date_start'] = date('d M Y', strtotime($paramFiltro['date_start']));
    $paramFiltro['date_end']   = date('d M Y', strtotime($paramFiltro['date_end']));
    $content = $oFilterForm->fetchForm("$local_templates_dir/filter.tpl", "", $paramFiltro);
    $content .= $smarty->fetch("$local_templates_dir/datatables.tpl");
    return $content;
}

// Token por sesión que la solicitud de borrado de CDR debe devolver (protección CSRF)
/**
 * Fecha del filtro ("d M Y", como la entrega el selector) para la línea «Filtro aplicado», con el
 * mes abreviado traducido por el catálogo de idioma (no depende del locale de PHP). Devuelve
 * HTML escapado; una fecha vacía o que no se puede leer se muestra tal cual, escapada.
 */
function cdrreportFilterDate($value)
{
    $value = trim((string)$value);
    $ts = ($value === '') ? FALSE : strtotime($value);
    if ($ts === FALSE) return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    return htmlspecialchars(date('d', $ts).' '._tr(date('M', $ts)).' '.date('Y', $ts), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cdrreportCsrfToken()
{
    if (!isset($_SESSION['cdrreport_csrf']) || !is_string($_SESSION['cdrreport_csrf']) || strlen($_SESSION['cdrreport_csrf']) < 32) {
        $_SESSION['cdrreport_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['cdrreport_csrf'];
}

function cdrreportCsrfValid($token)
{
    return is_string($token) && $token !== ''
        && isset($_SESSION['cdrreport_csrf']) && is_string($_SESSION['cdrreport_csrf']) && $_SESSION['cdrreport_csrf'] !== ''
        && hash_equals($_SESSION['cdrreport_csrf'], $token);
}

/**
 * Elimina los CDR listados en $post['UIDsList'] (uniqueids separados por coma)
 * que además coincidan con el filtro $paramFiltro (rango de fechas, extensión de un usuario
 * sin reportany). Solo una solicitud POST con el token CSRF de sesión y
 * el privilegio deleteany elimina algo.
 *
 * @return string   '' si hay éxito, o el mensaje de error
 */
function cdrreportDeleteCDRs($oCDR, $paramFiltro, $bPuedeBorrar, $post)
{
    if (!$bPuedeBorrar) return _tr("Only administrators can delete CDRs");
    if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST'
        || !cdrreportCsrfValid(isset($post['cdrreport_csrf']) ? $post['cdrreport_csrf'] : NULL)) {
        return _tr('Invalid or expired security token, reload the page');
    }
    if (!isset($post['UIDsList']) || !is_string($post['UIDsList']) || trim($post['UIDsList'], " ,") === '') {
        return _tr('No row(s) selected');
    }
    if (!isset($paramFiltro['date_start'], $paramFiltro['date_end'])
        || $paramFiltro['date_start'] > $paramFiltro['date_end']) {
        return _tr("Please End Date must be greater than Start Date");
    }
    $paramFiltro['uniqueid'] = $post['UIDsList'];
    if (!$oCDR->borrarCDRs($paramFiltro)) {
        $msg = (string)$oCDR->errMsg;
        return ($msg !== '') ? $msg : _tr('ERROR');
    }
    return '';
}

/* ¿Puede el usuario ver los eventos CEL de la llamada $uniqueid? */
function cdrreportCanViewCall($oCDR, $uniqueid, $bPuedeVerTodos, $extension)
{
    if (!is_string($uniqueid) || $uniqueid === '' || strpos($uniqueid, ',') !== FALSE) return FALSE;
    if ($bPuedeVerTodos) return TRUE;
    if (is_null($extension) || $extension === '') return FALSE;
    $n = $oCDR->contarCDRs(array('uniqueid' => $uniqueid, 'extension' => $extension));
    return !is_null($n) && $n > 0;
}

function cdrreportEscape($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Filas para el grid de DataTables a partir de las filas de paloSantoCDR::listarCDRs().
 * DataTables renderiza las celdas como HTML: todo campo de CDR se escapa aquí, solo el
 * marcado de estado y el enlace CEL son HTML.
 */
function cdrreportFormatRows($cdrs, $timeInSecs, $showCel)
{
    $arrData = array();
    if (!is_array($cdrs)) return $arrData;
    $colors = array('ANSWERED' => 'green', 'NO ANSWER' => 'red', 'BUSY' => 'ambar', 'FAILED' => 'red',
        'CONGESTION' => 'red');
    foreach ($cdrs as $value) {
        $value = array_values((array)$value) + array_fill(0, 18, '');
        $arrTmp = array();
        $arrTmp[0] = cdrreportEscape($value[0]);
        $arrTmp[1] = cdrreportEscape($value[1]);
        $arrTmp[2] = cdrreportEscape($value[11]);
        $arrTmp[3] = cdrreportEscape($value[2]);
        $arrTmp[4] = cdrreportEscape($value[3]);
        $arrTmp[5] = cdrreportEscape($value[9]);
        $arrTmp[6] = cdrreportEscape($value[4]);

        $sEstado = (string)$value[5];
        $arrTmp[7] = isset($colors[$sEstado])
            ? "<font color={$colors[$sEstado]}>".cdrreportEscape(_tr($sEstado))."</font>"
            : "<font color=red>".cdrreportEscape($sEstado)."</font>";

        $iDuracion = (int)$value[8];
        if ($timeInSecs == "on") {
            $sTiempo = (string)$iDuracion;
        } else {
            $iTotal = $iDuracion;
            $iSec = $iDuracion % 60; $iDuracion = (int)(($iDuracion - $iSec) / 60);
            $iMin = $iDuracion % 60; $iDuracion = (int)(($iDuracion - $iMin) / 60);
            $sTiempo = "{$iTotal}s";
            if ($iTotal >= 60) {
                if ($iDuracion > 0) $sTiempo = "{$iDuracion}h {$iMin}m {$iSec}s";
                elseif ($iMin > 0)  $sTiempo = "{$iMin}m {$iSec}s";
            }
        }
        $arrTmp[8]  = $sTiempo;
        $arrTmp[9]  = cdrreportEscape($value[6]);  // uniqueid
        $arrTmp[10] = cdrreportEscape($value[17]); // userfield
        $arrTmp[11] = cdrreportEscape($value[16]); // did

        if ($showCel) {
            // Literal de cadena JS dentro de un atributo HTML
            $jsUid = cdrreportEscape(json_encode((string)$value[6], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE));
            $arrTmp[12] = '<a onclick="showCel('.$jsUid.')"> <span class="glyphicon glyphicon-list-alt" aria-hidden="true"></span> </a>';
        }
        $arrData[] = $arrTmp;
    }
    return $arrData;
}

/* JSON seguro dentro de un bloque <script> en línea */
function cdrreportJsonForScript($data)
{
    $json = json_encode(is_array($data) ? $data : array(),
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    return ($json === FALSE) ? '[]' : $json;
}

/* Filas CEL para paloSantoGrid, que imprime las celdas como HTML */
function cdrreportCelRows($rows)
{
    $arrData = array();
    if (!is_array($rows)) return $arrData;
    foreach ($rows as $row) {
        $arrData[] = array_map('cdrreportEscape', array_values((array)$row));
    }
    return $arrData;
}

// Abstracción de privilegio por módulo hasta implementar (Elastix bug #1100).
// Parámetro $module se usará en un futuro al implementar paloACL::hasModulePrivilege().
function hasModulePrivilege($user, $module, $privilege)
{
    global $arrConf;

    $pDB = new paloDB($arrConf['tlania_dsn']['acl']);
    $pACL = new paloACL($pDB);

    if (method_exists($pACL, 'hasModulePrivilege'))
        return $pACL->hasModulePrivilege($user, $module, $privilege);

    $isAdmin = ($pACL->isUserAdministratorGroup($user) !== FALSE);
    return ($isAdmin && in_array($privilege, array(
        'reportany',    // ¿Está autorizado el usuario a ver la información de todos los demás?
        'deleteany',    // ¿Está autorizado el usuario a borrar CDRs?
    )));
}

/**
 * C-09: aviso cuando la fecha de inicio es posterior a la de fin. Devuelve el mensaje traducido,
 * o '' si el rango es válido o alguna fecha no se puede leer.
 */
function cdrreportDateRangeError($start, $end)
{
    $tsStart = strtotime((string)$start);
    $tsEnd = strtotime((string)$end);
    if ($tsStart === FALSE || $tsEnd === FALSE || $tsStart <= $tsEnd) return '';
    return _tr('Start date cannot be later than end date');
}
?>
