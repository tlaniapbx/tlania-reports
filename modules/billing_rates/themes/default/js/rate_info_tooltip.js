/*
 * Tlania PBX
 * Open Source IP Telephony and Unified Communications
 * https://github.com/tlaniapbx
 * Based on Issabel 5
 *
 * Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
 * SPDX-License-Identifier: GPL-2.0-or-later
 */
/*
 * Tlania billing_rates: ayuda emergente (tooltip) del campo de importación CSV (sustituye un script de
 * tooltip sin licencia). Usa el widget Tooltip de jQuery UI que carga el framework.
 * El título conserva el marcado anterior: "[!]Título[/!]texto" muestra una línea de título en negrita y "::"
 * inserta un salto de línea. El texto se escapa antes de aplicar el marcado, de modo que ningún otro HTML
 * de una traducción llega a la página.
 */
function rateInfoTooltipHtml(text) {
    var html = $('<div>').text(String(text)).html();
    return html
        .replace(/\[!\]([\s\S]*?)\[\/!\]/g, "<span class='tooltipTitle'>$1</span><br />")
        .split('::').join('<br />');
}

$(function() {
    if (typeof $.fn.tooltip !== 'function') return;
    $('.rate-info-tooltip').tooltip({
        classes: { 'ui-tooltip': 'rate-info-tooltip-box' },
        track: true,
        content: function() { return rateInfoTooltipHtml($(this).attr('title') || ''); }
    });
});
