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
  $Id: index.php, Fri 09 Jul 2021 06:15:12 PM EDT, nicolas@issabel.com
*/
//incluir el framework de tlania
include_once "libs/paloSantoGrid.class.php";
include_once "libs/paloSantoForm.class.php";
include_once "libs/paloSantoTrunk.class.php";
include_once "libs/paloSantoRate.class.php";
include_once "libs/misc.lib.php";

function _moduleContent(&$smarty, $module_name)
{
    //incluir archivos del módulo
    include_once "modules/$module_name/configs/default.conf.php";
    include_once "modules/$module_name/libs/paloSantoBillingRates.class.php";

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
    $pDB  = new paloDB($arrConf['dsn_conn_database']);   // conexión con rate.db
    $pDB2 = new paloDB($arrConf['dsn_conn_database2']);  // conexión con trunk.db
    $pDB3 = new paloDB($arrConf['dsn_conn_database3']);  // conexión con settings.db


    //acciones
    $action = getAction();
    $content = "";
    switch($action){
        case "new_rate":
                $content = reportBillingNewRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                break;
        case "import_rate":
                $content = reportBillingImportRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                break;
        case "view_form":
                $content = reportBillingViewRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                break;
        case "edit_form":
                $content = reportBillingEditRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                break;
        case "save_new":
                $content = obtainResultOperationRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                break;
        case "delete":
                $content = obtainResultOperationRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                break;
        case "save_import":
                $content = obtainResultOperationRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                break;
        case "save_edit":
                $content = obtainResultOperationRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                break;
        default:
            $content = reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
            break;
    }
    return $content;
}

function reportBillingRates($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf)
{
    $pBillingRates = new paloSantoBillingRates($pDB);
    $action = getParameter("nav");
    $start  = getParameter("start");
    $as_csv = getParameter("exportcsv");
    $arrResult  = array();
    $arrColumns = array();
    //obtener parámetros de las tarifas nuevas
    $prefix_new      = getParameter("Prefix");
    $name_new        = getParameter("Name");
    $rate_new        = getParameter("Rate");
    $rate_offset_new = getParameter("Rate_offset");
    $trunk_new       = getParameter("Trunk");
    $hidden_digits   = getParameter("Hidden_Digits");
    $id              = getParameter("id");


    // Sistemas existentes: quitar las copias exactas de la tarifa «*» que dejó la carrera
    $pBillingRates->removeDuplicateDefaultRates();
          //exists Default rate in rate.db // actualizar los rates por defecto en settings
    $cant = $pBillingRates->contRates();
    if(isset($cant['cant']) & $cant['cant'] < 1)
        $pBillingRates->existsDefaultRate($pDB3);

    $action = getAction();

    //inicio de los parámetros del grid
    $oGrid  = new paloSantoGrid($smarty);
    $totalBillingRates = $pBillingRates->getNumBillingRates();

    $url = array(
        'menu' =>  $module_name,
    );
    //$oGrid->enableExport();   // enable csv export.
    $oGrid->pagingShow(true); // mostrar la sección de paginación.
    $oGrid->setTitle(_tr("Billing Rates"));
    $oGrid->setIcon("modules/$module_name/images/reports_billing_rates.png");
    $oGrid->setNameFile_Export("Billing_Rates");
    $oGrid->setURL($url);
    $oGrid->addNew("new_rate",_tr("create_rate"));

    $smarty->assign("module_name", $module_name);

    $arrData = null;

    if($oGrid->isExportAction()) {
        $limit  = $totalBillingRates;
        $offset = 0;
        $arrResult = $pBillingRates->getBillingRates($limit, $offset);
        if(is_array($arrResult) && $totalBillingRates>0){
            foreach($arrResult as $key => $value){
                $arrTmp[0] = (isset($value['prefix'])&$value['prefix']!="")?$value['prefix']:"*";
                $arrTmp[1] = (isset($value['name'])&$value['name']!="")?$value['name']:"-";
                $arrTmp[2] = (isset($value['rate'])&$value['rate']!="")?$value['rate']:"-";
                $arrTmp[3] = (isset($value['rate_offset'])&$value['rate_offset']!="")?$value['rate_offset']:"-";
                $arrTmp[4] = (isset($value['hided_digits'])&$value['hided_digits']!="")?$value['hided_digits']:"-";
                $arrTmp[5] = (isset($value['trunk'])&$value['trunk']!="")?$value['trunk']:"*";
                $arrTmp[6] = (isset($value['fecha_creacion'])&$value['fecha_creacion']!="")?$value['fecha_creacion']:"-";
                $arrData[] = $arrTmp;
            }
        }
        $arrColumns  = array(_tr("Prefix"), _tr("Name"), _tr("Rate"), _tr("Rate Offset"), _tr("Hidden_Digits"), _tr("Trunk"),_tr("Creation Date"));
    }else{
        $limit  = 20;
        $oGrid->setLimit($limit);
        $oGrid->setTotal($totalBillingRates);
        $offset = $oGrid->calculateOffset();
        $arrResult = $pBillingRates->getBillingRates($limit, $offset);
        if(is_array($arrResult) && $totalBillingRates>0){
            foreach($arrResult as $key => $value){
                $value = array_map('billingRatesEscape', $value);
                $value['id'] = (int)$value['id'];
                if($value['name']=="Default"){
                    $default = _tr('Default');
                    $arrTmp[0] = "<font color='green'>*</font>";
                    $arrTmp[1] = "<font color='green'>".$default."</font>";
                    $arrTmp[2] = "<font color='green'>".$value['rate']."</font>";
                    $arrTmp[3] = "<font color='green'>".$value['rate_offset']."</font>";
                    $arrTmp[4] = "<font color='green'>".$value['hided_digits']."</font>";
                    $arrTmp[5] = "<font color='green'>*</font>";
                    $arrTmp[6] = "<font color='green'>".$value['fecha_creacion']."</font>";
                    $arrTmp[7] = "<a href='?menu=$module_name&action=view&id=".$value['id']."'>"._tr("View")."</a>";
                }else{
                    $arrTmp[0] = $value['prefix'];
                    $arrTmp[1] = $value['name'];
                    $arrTmp[2] = $value['rate'];
                    $arrTmp[3] = $value['rate_offset'];
                    $arrTmp[4] = $value['hided_digits'];
                    $arrTmp[5] = $value['trunk'];
                    $arrTmp[6] = $value['fecha_creacion'];
                    $arrTmp[7] = "<a href='?menu=$module_name&action=view&id=".$value['id']."'>"._tr("View")."</a>";
                }
                $arrData[] = $arrTmp;
            }
        }

        // arreglo de columnas
        $arrColumns  = array(_tr("Prefix"), _tr("Name"), _tr("Rate"), _tr("Rate Offset"), _tr("Hidden_Digits"), _tr("Trunk"),_tr("Creation Date"),_tr("View"));
    }

    $oGrid->setColumns($arrColumns);
    $oGrid->setData($arrData);

    //inicio de la sección de filtro
    $arrFormFilterBillingRates = createFieldFilter();
    $oFilterForm = new paloForm($smarty, $arrFormFilterBillingRates);
    $smarty->assign("import_rate", _tr("import_rate"));
    $smarty->assign("by_min",_tr("by_min"));
    $smarty->assign("Date_close",_tr("Date close"));
    $htmlFilter = $oFilterForm->fetchForm("$local_templates_dir/filter.tpl","",$_POST);
    //fin de la sección de filtro
    $oGrid->customAction("import_rate",_tr("import_rate"));

    $content = $oGrid->fetchGrid();

    return $content;
}

function reportBillingNewRate($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf){
    //inicio, persistencia de los datos del formulario ante errores y otros eventos.
    $_DATA  = $_POST;
    $pBillingRates = new paloSantoBillingRates($pDB);
    $currency = $pBillingRates->getCurrency($pDB3);
    if($currency == null || $currency == ""){
        $currency = "$";
    }
    $arrTrunks = $pBillingRates->getTrunks($pDB2); //obtener las troncales para la tarificación
    $arrForm = createFormNew($arrTrunks);
    $oForm = new paloForm($smarty,$arrForm);

    $smarty->assign("CANCEL", _tr("CANCEL"));
    $smarty->assign("SAVE", _tr("SAVE"));
    $smarty->assign("REQUIRED_FIELD", _tr("REQUIRED_FIELD"));
    $smarty->assign("EDIT", _tr("EDIT"));
    $smarty->assign("DELETE", _tr("DELETE"));
    $smarty->assign("module_name", $module_name);
    $smarty->assign("currency", $currency);
    $smarty->assign("by_min",_tr("by_min"));
    $smarty->assign("Date_close",_tr("Date close"));
    // Sin troncales habilitadas la lista Línea Troncal queda vacía: se explica y se enlaza a la configuración
    $smarty->assign("NO_TRUNKS_NOTICE", (is_array($arrTrunks) && count($arrTrunks) == 0)
        ? _tr('No trunk is enabled for billing, so the Trunk list is empty. Enable a trunk first in') : '');
    $smarty->assign("BILLING_SETUP", _tr('Billing Setup'));

    $htmlForm = $oForm->fetchForm("$local_templates_dir/new_rate.tpl",_tr("New_rate"), $_DATA);
    $content  = billingRatesFormWrap("?menu=$module_name", $htmlForm);
    return $content;
}

function reportBillingEditRate($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf){
     //inicio, persistencia de los datos del formulario ante errores y otros eventos.
     $_DATA  = $_POST;
     $id = getParameter("id");
     $pBillingRates = new paloSantoBillingRates($pDB);
     $arrData = billingRatesValidId($id) ? $pBillingRates->getBillingRatesById($id) : NULL; //obtener la tarifa
     if (!is_array($arrData)) {
         $smarty->assign("mb_message", _tr("Rate ID is not valid"));
         return reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
     }
     $arrTrunks = $pBillingRates->getTrunks($pDB2); //obtener las troncales para la tarificación
     $arrForm = createEditForm($arrTrunks);
     $oForm = new paloForm($smarty,$arrForm);
     $currency = $pBillingRates->getCurrency($pDB3);
     if($currency == null || $currency == ""){
         $currency = "$";
     }
     $_DATA['Name'] = $arrData['name'];
     $_DATA['Rate'] = $arrData['rate'];
     $_DATA['Rate_offset'] = $arrData['rate_offset'];
     $_DATA['Hidden_Digits'] = $arrData['hided_digits'];
     $_DATA['Trunk'] = $arrData['trunk'];

     $smarty->assign("CANCEL", _tr("CANCEL"));
     $smarty->assign("APPLY_CHANGES", _tr("APPLY_CHANGES"));
     $smarty->assign("REQUIRED_FIELD", _tr("REQUIRED_FIELD"));
     $smarty->assign("EDIT", _tr("EDIT"));
     $smarty->assign("module_name", $module_name);
     $smarty->assign("prefix", $arrData['prefix']);
     $smarty->assign("rate", $arrData['rate']);
     $smarty->assign("creation_date", $arrData['fecha_creacion']);
     $smarty->assign("name", $arrData['name']);
     $smarty->assign("DEFAULT_RATE_NAME", _tr('Default'));
     $smarty->assign("rate_offset", $arrData['rate_offset']);
     $smarty->assign("trunk", $arrData['trunk']);
     $smarty->assign("currency", $currency);
     $smarty->assign("by_min",_tr("by_min"));
     $smarty->assign("Date_close",_tr("Date close"));
     $smarty->assign("Creation_Date",_tr("Creation Date"));
     $smarty->assign("History",_tr("Rate History"));
     $smarty->assign("Status",_tr("Status"));
     $smarty->assign("Obsolete",_tr("Obsolete"));
     $smarty->assign("Current",_tr("Current"));
     $smarty->assign("text_info",_tr("This option allow to create a new rate and keep the history of their rates, or if not only edit the current rate values."));
     $arrRates = $pBillingRates->getRatesPast($id);
     $arrRates = setEmptySpaces(is_array($arrRates) ? $arrRates : array());
     $smarty->assign("arrRates",$arrRates);

     $htmlForm = $oForm->fetchForm("$local_templates_dir/edit_rate.tpl",_tr("Edit Rate"), $_DATA);
     $content  = billingRatesFormWrap("?menu=$module_name&id=".(int)$id."&namerate=".rawurlencode((string)$arrData['name']), $htmlForm);
     return $content;
}

function reportBillingImportRate($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf){
    $_DATA  = $_POST;
    $arrForm = createImportForm();
    $oForm = new paloForm($smarty,$arrForm);

    $smarty->assign("CANCEL", _tr("CANCEL"));
    $smarty->assign("SAVE", _tr("SAVE"));
    $smarty->assign("REQUIRED_FIELD", _tr("REQUIRED_FIELD"));
    $smarty->assign("module_name", $module_name);
    $smarty->assign("by_min",_tr("by_min"));
    $smarty->assign("alert_import",_tr("alert_import"));
    $htmlForm = $oForm->fetchForm("$local_templates_dir/import_rate.tpl",_tr("import_rate"), $_DATA);
    $content  = billingRatesFormWrap("?menu=$module_name", $htmlForm, TRUE);
    return $content;
}

function reportBillingViewRate($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf){
    //inicio, persistencia de los datos del formulario ante errores y otros eventos.
    $_DATA  = $_POST;
    $id = getParameter("id");
    $pBillingRates = new paloSantoBillingRates($pDB);
    $arrData = billingRatesValidId($id) ? $pBillingRates->getBillingRatesById($id) : NULL; //obtener la tarifa
    if (!is_array($arrData)) {
        $smarty->assign("mb_message", _tr("Rate ID is not valid"));
        return reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
    }
    $arrTrunks = $pBillingRates->getTrunks($pDB2);
    $arrForm = createViewForm($arrTrunks);
    $oForm = new paloForm($smarty,$arrForm);
    $currency = $pBillingRates->getCurrency($pDB3);
    if($currency == null || $currency == ""){
        $currency = "$";
    }
    if($arrData['trunk'] == null || $arrData['trunk'] == "") {
        $trunk = "*";
    } else {
        $trunk = $arrData['trunk'];
    }

    if($arrData['prefix'] == null || $arrData['prefix'] == "") {
        $prefix = "*";
    } else {
        $prefix = $arrData['prefix'];
    }
    $smarty->assign("CANCEL", _tr("CANCEL"));
    $smarty->assign("SAVE", _tr("SAVE"));
    $smarty->assign("REQUIRED_FIELD", _tr("REQUIRED_FIELD"));
    $smarty->assign("EDIT", _tr("EDIT"));
    $smarty->assign("DELETE", _tr("DELETE"));
    $smarty->assign("module_name", $module_name);
    $smarty->assign("prefix", $prefix);
    $smarty->assign("rate", $arrData['rate']);
    $smarty->assign("creation_date", $arrData['fecha_creacion']);
    $smarty->assign("name", $arrData['name']);
    $smarty->assign("DEFAULT_RATE_NAME", _tr('Default'));
    $smarty->assign("rate_offset", $arrData['rate_offset']);
    $smarty->assign("trunk", $trunk);
    $smarty->assign("hidden_digits", $arrData['hided_digits']);
    $smarty->assign("CONFIRM_CONTINUE", _tr('CONFIRM_CONTINUE'));
    $smarty->assign("currency", $currency);
    $smarty->assign("by_min",_tr("by_min"));
    $smarty->assign("Date_close",_tr("Date close"));

    $htmlForm = $oForm->fetchForm("$local_templates_dir/view_rate.tpl",_tr("View Rate"), $_DATA);
    $content  = billingRatesFormWrap("?menu=$module_name&id=".(int)$id, $htmlForm);
    return $content;
}

function obtainResultOperationRate($smarty, $module_name, $local_templates_dir, &$pDB, &$pDB2, &$pDB3, $arrConf){
    $_DATA  = $_POST;
    $pBillingRates = new paloSantoBillingRates($pDB);

     // Toda escritura necesita el token de formulario por sesión (protección CSRF)
     if (!billingRatesCsrfValid(isset($_POST['billing_rates_csrf']) ? $_POST['billing_rates_csrf'] : NULL)) {
         $smarty->assign("mb_title", _tr("Validation Error"));
         $smarty->assign("mb_message", _tr("Invalid or expired form token, please try again"));
         return reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
     }

     //obtener parámetros de las tarifas nuevas (escapados al mostrar, no aquí)
     $prefix_new      = trim((string)getParameter("Prefix"));
     $name_new        = trim((string)getParameter("Name"));
     $rate_new        = trim((string)getParameter("Rate"));
     $rate_offset_new = trim((string)getParameter("Rate_offset"));
     $trunk_new       = (string)getParameter("Trunk");
     $hidden_digits   = (string)getParameter("Hidden_Digits");
     $id              = getParameter("id");
     $edit            = getParameter("namerate");
     $varUpdate       = getParameter("checkUpdate");

     $action = getAction();
     if (in_array($action, array('delete', 'save_edit')) && !billingRatesValidId($id)) {
         $smarty->assign("mb_message", _tr("Rate ID is not valid"));
         return reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
     }
     //existe la tarifa Default en rate.db
     $pBillingRates->existsDefaultRate($pDB3);
     //para crear una tarifa nueva
     if($action=="save_new"){
        $arrTrunks = $pBillingRates->getTrunks($pDB2);
        $arrFormNew = createFormNew($arrTrunks);
        $oForm = new paloForm($smarty,$arrFormNew);

        $arrRecordErrors = billingRatesValidateRecord(array(
            'Prefix' => $prefix_new, 'Name' => $name_new, 'Rate' => $rate_new,
            'Rate_offset' => $rate_offset_new, 'Hidden_Digits' => $hidden_digits,
            'Trunk' => $trunk_new), $arrTrunks);
        if(!$oForm->validateForm($_POST) || count($arrRecordErrors) > 0) {
            $strErrorMsg = billingRatesErrorList($oForm->arrErroresValidacion, $arrRecordErrors);
            $smarty->assign("mb_message", $strErrorMsg);
            $content=reportBillingNewRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
            return $content;
        }else{
            $result = create_rate($pBillingRates,$prefix_new,$name_new,$rate_new,$rate_offset_new,$trunk_new,$hidden_digits);
            if($result == "name"){
                $smarty->assign("mb_message", _tr("error_name"));
                $content=reportBillingNewRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                return $content;
            }
            if($result == "successful"){
                $smarty->assign("mb_message", _tr("create_new_rate"));
                $content = reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                return $content;
            }
            if($result == "prefix"){
                $smarty->assign("mb_message", _tr("error_prefix"));
                $content=reportBillingNewRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                return $content;
            }
            if($result == "error"){
                $smarty->assign("mb_message", _tr("error"));
                $content=reportBillingNewRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                return $content;
            }
        }
    }
    //para eliminar una tarifa
    if($action=="delete"){
         $result = $pBillingRates->deleteRate($id);
         if($result == true){
             $smarty->assign("mb_message", _tr("deleted"));
             $content = reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
             return $content;
         }
         else{
             $smarty->assign("mb_message", _tr("deleted_error"));
             $content = reportBillingViewRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
             return $content;
         }
     }

     if($action=="save_edit"){
          $arrTrunks = $pBillingRates->getTrunks($pDB2);
          $arrFormEdit = createEditForm($arrTrunks);
          $oForm = new paloForm($smarty,$arrFormEdit);
          // Si es la tarifa Default se determina por la base de datos, no por la URL
          $rateCurrent = $pBillingRates->getBillingRatesById($id);
          $edit = (is_array($rateCurrent) && $rateCurrent['name'] == 'Default') ? 'Default' : '';
          if($edit == 'Default'){
              $trunk_new = "";
              $prefix_new = "";
              $name_new = "Default";
              $_POST['Name'] = $name_new;
              $_POST['Prefix'] = '*';
              $_POST['Trunk'] = '*';
          }
          $arrRecordErrors = billingRatesValidateRecord(array(
              'Name' => $name_new, 'Rate' => $rate_new,
              'Rate_offset' => $rate_offset_new, 'Hidden_Digits' => $hidden_digits,
              'Trunk' => $trunk_new), ($edit == 'Default') ? NULL : $arrTrunks, FALSE);
          if(!$oForm->validateForm($_POST) || count($arrRecordErrors) > 0) {
              $strErrorMsg = billingRatesErrorList($oForm->arrErroresValidacion, $arrRecordErrors);
              //para editar una tarifa pero los campos están vacíos
              $smarty->assign("mb_message", $strErrorMsg);
              $content = reportBillingEditRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
              return $content;
          }else{
              if($varUpdate == "on"){
                  $rateOLD = $pBillingRates->getBillingRatesById($id);
                  $prefix_new = $rateOLD['prefix'];
                  $pDB->beginTransaction();
                  $result = update_Last_rates($pBillingRates,$prefix_new,$name_new,$rate_new,$rate_offset_new,$trunk_new,$hidden_digits);// crea el rate nuevo
                  if($result == "successful"){
                      $id_new = $pDB->getLastInsertId();
                      $result = $pBillingRates->updateIdParent($id, $id_new);// actualizamos los hijos anteriores al rate
                      if($result){
                          $result = $pBillingRates->deleteRate($id); // cerrando el anterior rate valido
                          if($name_new == "Default"){
                              $result = $pBillingRates->updateSettingRate($rate_new,$rate_offset_new, $pDB3);
                              if($result){
                                  $pDB->commit();
                                  $smarty->assign("mb_message", _tr("edit_rate"));
                                  $content = reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                                  return $content;
                              }else{
                                  $pDB->rollBack();
                                  $smarty->assign("mb_message", _tr("errorUpdateParent"));
                                  $content = reportBillingEditRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                                  return $content;
                              }
                          }else{
                              $pDB->commit();
                              $smarty->assign("mb_message", _tr("edit_rate"));
                              $content = reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                              return $content;
                          }
                      }
                      $pDB->rollBack();
                      $smarty->assign("mb_message", _tr("errorUpdateParent"));
                      $content = reportBillingEditRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                      return $content;

                  }
                  if($result == "error"){
                      $smarty->assign("mb_message", _tr("error"));
                      $pDB->rollBack();
                      $content = reportBillingEditRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                      return $content;
                  }
              }else{
                  $pDB->beginTransaction();
                  $result = edit_rate($pBillingRates,$id,$name_new,$rate_new,$rate_offset_new,$trunk_new,$hidden_digits);
                  if($result == "prefix"){
                      $smarty->assign("mb_message", _tr("error_prefix"));
                      $pDB->rollBack();
                      $content = reportBillingEditRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                      return $content;
                  }
                  if($result == "name"){
                      $smarty->assign("mb_message", _tr("error_name"));
                      $pDB->rollBack();
                      $content = reportBillingEditRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                      return $content;
                  }
                  if($result == "successful"){
                      if($name_new == "Default"){
                          $result = $pBillingRates->updateSettingRate($rate_new,$rate_offset_new, $pDB3);
                          if($result){
                              $pDB->commit();
                              $smarty->assign("mb_message", _tr("edit_rate"));
                              $content = reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                              return $content;
                          }else{
                              $pDB->rollBack();
                              $smarty->assign("mb_message", _tr("errorUpdateParent"));
                              $content = reportBillingEditRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                              return $content;
                          }
                      }else{
                          $pDB->commit();
                          $smarty->assign("mb_message", _tr("edit_rate"));
                          $content = reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                          return $content;
                      }
                  }
                  if($result == "error"){
                      $smarty->assign("mb_message", _tr("error"));
                      $pDB->rollBack();
                      $content = reportBillingEditRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                      return $content;
                  }
              }
          }
     }
     if($action=="save_import"){
        $arrErrorMsg = array();
        if(!isset($_FILES['importcsv']['name'], $_FILES['importcsv']['tmp_name']) ||
            !is_string($_FILES['importcsv']['name']) ||
            !preg_match('/\.csv$/Di', $_FILES['importcsv']['name'])){
            $smarty->assign("mb_message", _tr("Invalid_file_extension"));
            $content = reportBillingImportRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
            return $content;
        }else{
            if(is_uploaded_file($_FILES['importcsv']['tmp_name']))
            {
                $arrTrunks = $pBillingRates->getTrunks($pDB2); //obtener las troncales para la tarificación
                $parsed = billingRatesParseCsv($_FILES['importcsv']['tmp_name'], $arrTrunks);
                if (count($parsed['errors']) > 0) {
                    $strErrorMsg = "<b><font color=\"red\">"._tr("Validation Error").":</font></b><br>";
                    foreach ($parsed['errors'] as $line => $error_msg) {
                        $strErrorMsg .= _tr("Error on line").": ".(int)$line."  ".billingRatesEscape($error_msg)."<br>";
                    }
                    $smarty->assign("mb_message", $strErrorMsg);
                    $content = reportBillingImportRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                    return $content;
                }
                $pDB->beginTransaction();
                foreach ($parsed['records'] as $record) {
                    $result = create_rate($pBillingRates, $record['Prefix'], $record['Name'],
                        $record['Rate'], $record['Rate_offset'], $record['Trunk'], $record['Hidden_Digits']);
                    $sErrorKey = NULL;
                    if ($result == "name") $sErrorKey = "Error rate name already exists in database or is duplicated in csv file";
                    if ($result == "prefix") $sErrorKey = "The prefix already exists with the same Trunk in database or is duplicated in csv file";
                    if ($result == "error") $sErrorKey = "error_CVS";
                    if (!is_null($sErrorKey)) {
                        $pDB->rollBack();
                        $smarty->assign("mb_message", _tr($sErrorKey));
                        $content = reportBillingImportRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                        return $content;
                    }
                }
                $pDB->commit();
                $smarty->assign("mb_message", _tr("File was imported successful"));
                $content = reportBillingRates($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                return $content;
            }else{
                $smarty->assign("mb_message", _tr("File_error"));
                $content = reportBillingImportRate($smarty, $module_name, $local_templates_dir, $pDB, $pDB2, $pDB3, $arrConf);
                return $content;
            }
        }
     }
}

function createFieldFilter(){
    $arrFormElements = array();
    return $arrFormElements;
}

function create_rate($pBillingRates,$prefix_new,$name_new,$rate_new,$rate_offset_new,$trunk_new,$hidden_digits){
     //validar que el prefix_new sea un numero y no exista en base
     $val = existPrefix($pBillingRates,$prefix_new,$trunk_new);
     $val2= existName($pBillingRates,$name_new);
     $date_ini = date("Y-m-d H:i:s");
     if($val2==true)
        return "name";
     if($val==true)
         return "prefix"; //el prefijo ya existe
     else{
        $val = $pBillingRates->createRate($prefix_new,$name_new,$rate_new,$rate_offset_new,$trunk_new,$date_ini,$hidden_digits);
        if($val == true)    return "successful";
        else    return "error";
     }
}

function update_Last_rates($pBillingRates,$prefix_new,$name_new,$rate_new,$rate_offset_new,$trunk_new,$hidden_digits){
     $date_ini = date("Y-m-d H:i:s");
     $val = $pBillingRates->createRate($prefix_new,$name_new,$rate_new,$rate_offset_new,$trunk_new,$date_ini,$hidden_digits);
     if($val == true)    return "successful";
     else    return "error";
}

function edit_rate($pBillingRates,$id,$name_new,$rate_new,$rate_offset_new,$trunk_new,$hidden_digits){

    $rate_register = $pBillingRates->getBillingRatesById($id);
    if($trunk_new != $rate_register['trunk']){
        $val3 = existPrefix($pBillingRates,$rate_register['prefix'],$trunk_new);
        if($val3 == true)   return "prefix";
    }
    if($name_new != $rate_register['name']){
        $val2 = existName($pBillingRates, $name_new);
        if($val2 == true)   return "name";
    }
    $val = $pBillingRates->editRate($id,$name_new,$rate_new,$rate_offset_new,$trunk_new,$hidden_digits);

    if($val == true)    return "successful";
    else    return "error";
}

// (posible) si existe una sola combinación de prefijo con troncal
// (posible) si existe uno o más prefijos pero troncales diferentes
// (no posible) si existen dos o más combinaciones de prefijo, troncal
function existPrefix($pBillingRates, $prefix_new, $trunk_new){
     $arrRates = $pBillingRates->getBillingALLRates();
     $prefix_new .=" ";
     for($i=0; $i<count($arrRates); $i++){
         $prefix = $arrRates[$i]['prefix'];
         $trunk = $arrRates[$i]['trunk'];
         $prefix .= " ";
         if($prefix_new == $prefix && $trunk_new == $trunk)
            return true;
     }
     return false;
}

function existName($pBillingRates, $name_new){
    $arrRates = $pBillingRates->getBillingALLRates();
    $name = "";
     for($i=0; $i<count($arrRates); $i++){
         $name = ($arrRates[$i]['name']);
         if($name_new == $name)
            return true;
     }
     return false;
}

function getHiddenDigits(){
    $arrDigits = array();
    for($i=0; $i<11; $i++){
        $arrDigits[$i] = $i;
    }
    return $arrDigits;
}

function createFormNew($arrTrunks){

    $arrDigits = getHiddenDigits();

   $arrFields = array(
            "Prefix"   => array(      "LABEL"                  => _tr("Prefix"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "Rate"   => array(      "LABEL"                  => _tr("Rate"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
                "Name"   => array(      "LABEL"                  => _tr("Name"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "Rate_offset"   => array(      "LABEL"                  => _tr("Rate_offset"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
                "Trunk" => array("LABEL"                  => _tr("Trunk"),
                                    "REQUIRED"               => "yes",
                                    "INPUT_TYPE"             => "SELECT",
                                    "INPUT_EXTRA_PARAM"      => $arrTrunks,
                                    "VALIDATION_TYPE"        => "text",
                                    "VALIDATION_EXTRA_PARAM" => ""
                                                          ),
                "Hidden_Digits"   => array(      "LABEL"                  => _tr("Hidden_Digits"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "SELECT",
                                            "INPUT_EXTRA_PARAM"      => $arrDigits,
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            );
    return $arrFields;
}

function createImportForm(){
    $arrFields = array(
                    "importcsv"    => array("LABEL"                  =>    _tr("import_rate"),
                                                    "REQUIRED"               => "yes",
                                                    "INPUT_TYPE"             => "FILE",
                                                    "INPUT_EXTRA_PARAM"      => "",
                                                    "VALIDATION_TYPE"        => "filename",
                                                    "VALIDATION_EXTRA_PARAM" => ""),
    );
   return $arrFields;
}

function setEmptySpaces($arrRate){
    for($i=0; $i<count($arrRate); $i++){
        if($arrRate[$i]['name']=='Default'){
            $arrRate[$i]['trunk'] = "*";
            $arrRate[$i]['fecha_cierre'] = isset($arrRate[$i]['fecha_cierre'])?$arrRate[$i]['fecha_cierre']:"-";
        }else{
            $arrRate[$i]['fecha_cierre'] = isset($arrRate[$i]['fecha_cierre'])?$arrRate[$i]['fecha_cierre']:"-";
        }
    }
    return $arrRate;
}

function createEditForm($arrTrunks){

    $arrDigits = getHiddenDigits();

    $arrFields = array(
                  "Prefix"   => array(      "LABEL"                  => _tr("Prefix"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
                    "Rate"   => array(      "LABEL"                  => _tr("Rate"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
                    "Name"   => array(      "LABEL"                  => _tr("Name"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
             "Rate_offset"   => array(      "LABEL"                  => _tr("Rate_offset"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
           "Hidden_Digits"   => array(      "LABEL"                  => _tr("Hidden_Digits"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "SELECT",
                                            "INPUT_EXTRA_PARAM"      => $arrDigits,
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
                "Trunk"     => array(       "LABEL"                  => _tr("Trunk"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "SELECT",
                                            "INPUT_EXTRA_PARAM"      => $arrTrunks,
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "checkUpdate"   => array(       "LABEL"                  => _tr("Keep history of the current rate"),
                                            "REQUIRED"               => "no",
                                            "INPUT_TYPE"             => "CHECKBOX",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "",
                                            "EDITABLE"               => "yes",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                                                        ),
    );
   return $arrFields;
}

function createViewForm($arrTrunks){
    $arrFields = array(
                    "Prefix"   => array(      "LABEL"                  => _tr("Prefix"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "Rate"   => array(      "LABEL"                  => _tr("Rate"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
                "Name"   => array(      "LABEL"                  => _tr("Name"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
            "Rate_offset"   => array(      "LABEL"                  => _tr("Rate_offset"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
                "Hidden_Digits"   => array(      "LABEL"                  => _tr("Hidden_Digits"),
                                            "REQUIRED"               => "yes",
                                            "INPUT_TYPE"             => "TEXT",
                                            "INPUT_EXTRA_PARAM"      => "",
                                            "VALIDATION_TYPE"        => "text",
                                            "VALIDATION_EXTRA_PARAM" => ""
                                            ),
                "Trunk" => array("LABEL"                  => _tr("Trunk"),
                                    "REQUIRED"               => "yes",
                                    "INPUT_TYPE"             => "SELECT",
                                    "INPUT_EXTRA_PARAM"      => $arrTrunks,
                                    "VALIDATION_TYPE"        => "text",
                                    "VALIDATION_EXTRA_PARAM" => ""
                                                          ),
                "Creation_Date" => array("LABEL"                  => _tr("Creation Date"),
                                    "REQUIRED"               => "no",
                                    "INPUT_TYPE"             => "TEXT",
                                    "INPUT_EXTRA_PARAM"      => "",
                                    "VALIDATION_TYPE"        => "text",
                                    "VALIDATION_EXTRA_PARAM" => ""
                                                          ),
    );
   return $arrFields;
}

function getAction()
{
    if(getParameter("submit_apply_changes"))
        return "save_edit";
    else if(getParameter("edit"))
        return "edit_form";
    else if(getParameter("delete"))
        return "delete";
    else if(getParameter("submit_save_rate"))
        return "save_new";
    else if(getParameter("cancel"))
        return "cancel";
    else if(getParameter("action")=="view")
        return "view_form";
    else if(getParameter("submit_import_changes"))
        return "save_import";
     else if(getParameter("new_rate"))
        return "new_rate";
     else if(getParameter("import_rate"))
        return "import_rate";
    else
        return "report"; //cancelar
}

// Escapa como HTML un valor leído de la base de datos de tarifas o de la solicitud
function billingRatesEscape($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// Los ID de tarifa son enteros positivos
function billingRatesValidId($id)
{
    return (is_int($id) && $id > 0) || (is_string($id) && preg_match('/^[1-9][0-9]*$/D', $id));
}

// Token por sesión que toda escritura de tarifas debe devolver (protección CSRF)
function billingRatesCsrfToken()
{
    if (!isset($_SESSION['billing_rates_csrf']) || !is_string($_SESSION['billing_rates_csrf'])
        || strlen($_SESSION['billing_rates_csrf']) < 32) {
        $_SESSION['billing_rates_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['billing_rates_csrf'];
}

function billingRatesCsrfValid($token)
{
    return is_string($token) && $token !== ''
        && isset($_SESSION['billing_rates_csrf']) && is_string($_SESSION['billing_rates_csrf'])
        && $_SESSION['billing_rates_csrf'] !== ''
        && hash_equals($_SESSION['billing_rates_csrf'], $token);
}

function billingRatesFormWrap($action, $htmlForm, $multipart = FALSE)
{
    $token = billingRatesEscape(billingRatesCsrfToken());
    $action = billingRatesEscape($action);
    $enctype = $multipart ? " enctype='multipart/form-data'" : '';
    return "<form method='POST'$enctype style='margin-bottom:0;' action='$action'>".
        "<input type='hidden' name='billing_rates_csrf' value='$token' />".$htmlForm."</form>";
}

/**
 * C-15: aviso de validación del formulario de tarifa. $arrErrores (paloForm) usa la etiqueta del
 * campo como clave; $arrRecordErrors (billingRatesValidateRecord) usa el nombre interno del campo,
 * que se muestra con su etiqueta traducida y se omite cuando el formulario ya informó ese campo.
 */
function billingRatesErrorList($arrErrores, $arrRecordErrors)
{
    $arrErrores = is_array($arrErrores) ? $arrErrores : array();
    $strErrorMsg = "<b>"._tr('The following fields contain errors').":</b><br/>";
    foreach ($arrErrores as $k => $v) {
        $strErrorMsg .= billingRatesEscape($k).": [".billingRatesEscape($v['mensaje'])."] <br /> ";
    }
    foreach ($arrRecordErrors as $k => $v) {
        $label = _tr($k);
        if (isset($arrErrores[$label])) continue;
        $strErrorMsg .= billingRatesEscape($label).": [".billingRatesEscape($v)."] <br /> ";
    }
    return $strErrorMsg;
}

/**
 * Valida un registro de tarifa (envío de formulario o línea CSV).
 *
 * @param   array   $record     Prefix, Name, Rate, Rate_offset, Hidden_Digits, Trunk
 * @param   mixed   $arrTrunks  Troncales permitidas (trunk => trunk), o NULL para omitir la comprobación
 * @param   bool    $bPrefix    TRUE cuando Prefix debe validarse
 *
 * @return  array   campo => mensaje de error, vacío cuando el registro es válido
 */
function billingRatesValidateRecord($record, $arrTrunks, $bPrefix = TRUE)
{
    $errors = array();
    $get = function ($k) use ($record) {
        return (isset($record[$k]) && is_scalar($record[$k])) ? trim((string)$record[$k]) : '';
    };
    if ($bPrefix && !preg_match('/^[0-9*#+]{1,50}$/D', $get('Prefix')))
        $errors['Prefix'] = _tr('Prefix must contain only digits, *, # or +');
    $name = $get('Name');
    if ($name === '' || strlen($name) > 200 || preg_match('/[\x00-\x1f]/', $name))
        $errors['Name'] = _tr('Name is required (up to 200 characters)');
    foreach (array('Rate', 'Rate_offset') as $k) {
        if (!preg_match('/^[0-9]+(\.[0-9]+)?$/D', $get($k)))
            $errors[$k] = _tr('Value must be a non-negative number');
    }
    $digits = $get('Hidden_Digits');
    if ($digits !== '' && !(preg_match('/^[0-9]{1,2}$/D', $digits) && (int)$digits <= 10))
        $errors['Hidden_Digits'] = _tr('Hidden digits must be a number from 0 to 10');
    if (is_array($arrTrunks) && count($arrTrunks) == 0)
        $errors['Trunk'] = _tr('No trunk is enabled for billing: enable one in Reports > Billing > Billing Setup');
    elseif (is_array($arrTrunks) && !in_array($get('Trunk'), array_map('strval', array_keys($arrTrunks)), TRUE))
        $errors['Trunk'] = _tr('Trunk is not a billing capable trunk');
    return $errors;
}

/**
 * Lee un archivo CSV de tarifas: línea de encabezado, luego
 * "Prefix","Name","Rate","Rate Offset","Hidden Digits","Trunk".
 * Los campos siguen RFC 4180 (comillas duplicadas, sin escape con barra invertida).
 *
 * @return  array   'records' => lista de registros normalizados,
 *                  'errors'  => número de línea => mensaje
 */
function billingRatesParseCsv($sFile, $arrTrunks)
{
    $result = array('records' => array(), 'errors' => array());
    $handle = @fopen($sFile, 'r');
    if (!$handle) {
        $result['errors'][0] = _tr('File_error');
        return $result;
    }
    fgetcsv($handle, 4096, ',', '"', ''); // la línea de encabezado se ignora
    $line = 1;
    while (($rate_val = fgetcsv($handle, 4096, ',', '"', '')) !== FALSE) {
        $line++;
        if ($rate_val === array(NULL)) continue; // línea en blanco
        if (count($rate_val) < 6) {
            $result['errors'][$line] = _tr('Expected 6 fields');
            continue;
        }
        $record = array(
            'Prefix'        => trim((string)$rate_val[0]),
            'Name'          => trim((string)$rate_val[1]),
            'Rate'          => trim((string)$rate_val[2]),
            'Rate_offset'   => trim((string)$rate_val[3]),
            'Hidden_Digits' => trim((string)$rate_val[4]),
            'Trunk'         => trim((string)$rate_val[5]));
        if ($record['Rate_offset'] === '') $record['Rate_offset'] = '0';
        $errors = billingRatesValidateRecord($record, $arrTrunks);
        if (count($errors) > 0) {
            $msg = array();
            foreach ($errors as $k => $v) $msg[] = "$k: $v";
            $result['errors'][$line] = implode('; ', $msg);
            continue;
        }
        $record['Hidden_Digits'] = ($record['Hidden_Digits'] === '') ? 0 : (int)$record['Hidden_Digits'];
        $result['records'][] = $record;
    }
    fclose($handle);
    return $result;
}
?>
