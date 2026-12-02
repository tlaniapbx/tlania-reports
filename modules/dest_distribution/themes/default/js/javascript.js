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
/* Gráfica de pastel de la distribución por destino (Chart.js 4, libs/js/chart.js cargado por
 * dest_distribution.tpl). La página define
 * destDistData = {title, labels, values} y destDistNoRecords. */
$(document).ready(function () {
    if (typeof destDistData === 'undefined' || typeof Chart === 'undefined') return;
    var container = document.getElementById('destDistContainer');
    var canvas = document.getElementById('destDistChart');
    if (!container || !canvas) return;

    if (!destDistData.values || destDistData.values.length === 0) {
        container.innerHTML = '';
        var title = document.createElement('p');
        title.style.textAlign = 'center';
        title.style.fontWeight = 'bold';
        title.textContent = destDistData.title;
        var msg = document.createElement('p');
        msg.style.textAlign = 'center';
        msg.textContent = destDistNoRecords;
        container.appendChild(title);
        container.appendChild(msg);
        return;
    }

    var palette = ['#522b76', '#3498db', '#e67e22', '#2ecc71', '#e74c3c',
                   '#9b59b6', '#1abc9c', '#f1c40f', '#34495e', '#95a5a6'];
    var colors = [];
    for (var i = 0; i < destDistData.values.length; i++) {
        colors.push(palette[i % palette.length]);
    }
    new Chart(canvas.getContext('2d'), {
        type: 'pie',
        data: {
            labels: destDistData.labels,
            datasets: [{ data: destDistData.values, backgroundColor: colors }]
        },
        options: {
            responsive: true,
            plugins: {
                title: { display: true, text: destDistData.title },
                legend: { position: 'right' }
            }
        }
    });
});
