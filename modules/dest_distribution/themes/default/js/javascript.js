/* Destination Distribution pie chart (Chart.js 4, libs/js/chart.js loaded by
 * dest_distribution.tpl). The page defines
 * destDistData = {title, labels, values} and destDistNoRecords. */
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
