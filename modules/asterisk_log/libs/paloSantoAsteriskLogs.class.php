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
  $Id: paloSantoAsteriskLogs.class.php, Thu 20 May 2021 03:42:20 PM EDT, nicolas@issabel.com
*/
include_once __DIR__."/LogParser_Full.class.php";

class paloSantoAsteriskLogs {
    var $errMsg;
    var $astLog;

    /**
     * @param string       $sRuta    Directorio de logs de Asterisk
     * @param string|array $logNames Nombres base de log candidatos, gana el primero con datos
     */
    function __construct($sRuta = '/var/log/asterisk', $logNames = array('full', 'messages'))
    {
        $this->astLog = new LogParser_Full($sRuta, $logNames);
    }

    function ObtainNumAsteriskLogs($sFecha)
    {
        $total = $this->astLog->numeroBytesMensajesFecha($sFecha);
        return array((int)$total);
    }

    static function escapeHTML($s)
    {
        return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Divide un mensaje de log en fecha, tipo, origen y texto. Cada campo
     * del array devuelto se escapa como HTML; el término de resaltado (si lo hay)
     * se busca y se envuelve después de escapar, de modo que ni la línea de log ni el
     * término de búsqueda puedan inyectar marcado.
     */
    static function parseLine($offset, $s, $sCadenaHighlight = NULL)
    {
        $s = rtrim((string)$s, "\r\n");
        $regs = NULL;
        // [date] TYPE[pid][callid] file.c[:line]: message
        if (preg_match('/^\[([^\]]+)\]\s+(?:(\S+)\s+(\S+\.c(?::\d+)?:?)\s+)?(.*)$/s', $s, $regs)) {
            $l = array(
                'offset'=> $offset,
                'fecha' => $regs[1],
                'tipo'  => $regs[2],
                'origen'=> $regs[3],
                'linea' => $regs[4],
            );
        } else {
            $l = array(
                'offset'=> $offset,
                'fecha' => '',
                'tipo'  => '',
                'origen'=> '',
                'linea' => $s,
            );
        }
        foreach (array('fecha', 'tipo', 'origen', 'linea') as $k)
            $l[$k] = self::escapeHTML($l[$k]);
        if (is_string($sCadenaHighlight) && trim($sCadenaHighlight) != '') {
            $sNeedle = self::escapeHTML($sCadenaHighlight);
            $l['linea'] = str_replace($sNeedle,
                '<span style="background:#ffff00; color:#000;">'.$sNeedle.'</span>', $l['linea']);
        }
        return $l;
    }

    function ObtainAsteriskLogs($limit, $offset, $sFecha, $sCadenaHighlight = NULL)
    {
        $lineas = array();
        $offset = max(0, (int)$offset);
        $limit = max(0, (int)$limit);
        if (!$this->astLog->posicionarMensaje($sFecha, $offset)) return $lineas;
        $bContinuar = TRUE;
        while ($bContinuar) {
            $pos = $this->astLog->obtenerPosicionMensaje();
            $s = $this->astLog->siguienteMensaje();
            if (is_null($s)) break;
            // La primera línea leída puede ser el final de un mensaje partido por el desplazamiento
            if (!(count($lineas) == 0 && $s !== '' && $s[0] != '[')) {
                $lineas[] = self::parseLine($pos[1], $s, $sCadenaHighlight);
            }
            $pos = $this->astLog->obtenerPosicionMensaje();
            $iBytesLeidos = (is_array($pos) ? $pos[1] : $offset) - $offset;
            $bContinuar = ($iBytesLeidos < $limit);
        }
        return $lineas;
    }
}
?>
