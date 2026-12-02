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
  | Copyright (c) 2021 Issabel Foundation                                |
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
  $Id: index.php, Thu 13 May 2021 06:40:42 PM EDT, nicolas@issabel.com
*/

/* Chart.js 4 (libs/js/chart.js, ver charts.tpl) dibuja el gráfico en el cliente; este módulo no
 * usa JpGraph. */

/**
 * Muestras de la primera línea del gráfico de muestreo $id: marcas de tiempo en ms cuando
 * $getTime == 1, valores en otro caso. Vacío cuando no hay suficientes muestras.
 */
function channelusage_getData($id, $getTime = 0)
{
    $chUsage = new paloSantoChannelUsage();
    $hours = array();
    $channels = array();
    $data = $chUsage->channelsUsage($id);
    $times = (isset($data['DATA']['DAT_1']['VALUES']) && is_array($data['DATA']['DAT_1']['VALUES']))
        ? $data['DATA']['DAT_1']['VALUES'] : array();
    foreach ($times as $index => $value) {
        $hours[] = $index * 1000;
        $channels[] = $value;
    }
    return ($getTime == 1) ? $hours : $channels;
}

function _moduleContent(&$smarty, $module_name) {

    //incluir archivos del módulo
    include_once "modules/$module_name/configs/default.conf.php";
    include_once "modules/$module_name/libs/paloSantoChannelUsage.class.php";

    load_language_module($module_name);

    //variables globales
    global $arrConf;
    global $arrConfModule;
    $arrConf = array_merge($arrConf,$arrConfModule);

    //ruta de las plantillas personalizadas
    $base_dir=dirname($_SERVER['SCRIPT_FILENAME']);
    $templates_dir=(isset($arrConf['templates_dir']))?$arrConf['templates_dir']:'themes';
    $local_templates_dir="$base_dir/modules/$module_name/".$templates_dir.'/'.$arrConf['theme'];

    $smarty->assign("title",_tr("Channels Usage Report"));
    $smarty->assign("icon","modules/$module_name/images/reports_channel_usage.png");
    $timezone = date_default_timezone_get();
    //2 - total 3 - dahdi 4 - SIP 5 - IAX 6 - H323 7 - Local
    $arrHours = channelusage_getData(2,1);
    $arrTotal = channelusage_getData(2);
    $arrDahdi = channelusage_getData(3);
    $arrSIP   = channelusage_getData(4);
    $arrIAX   = channelusage_getData(5);
    $arrH323  = channelusage_getData(6);
    $arrLocal = channelusage_getData(7);
    $smarty->assign("timezoneJSON", json_encode((string)$timezone, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
    $smarty->assign("hoursJSON", json_encode($arrHours));
    $smarty->assign("totalJSON", json_encode($arrTotal));
    $smarty->assign("dahdiJSON", json_encode($arrDahdi));
    $smarty->assign("sipJSON",   json_encode($arrSIP));
    $smarty->assign("iaxJSON",   json_encode($arrIAX));
    $smarty->assign("h323JSON",  json_encode($arrH323));
    $smarty->assign("localJSON", json_encode($arrLocal));
    return $smarty->fetch("$local_templates_dir/charts.tpl");
}
?>
