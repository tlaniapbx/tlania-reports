$(document).ready( function () {
  var chart=buildChart();
});

function buildChart() {
  if (  
        window.myChart1 !== undefined
        &&
        window.myChart1 !== null
        ) {
        window.myChart1.destroy();
    }
  var ctx = document.getElementById("myChart").getContext('2d');
  window.myChart1 = new Chart(ctx, {
    type: 'line',
    data: {
      labels: hours,
      datasets: [
        {
        label: 'Total',
        data: total,
        borderColor: "#522b76",
        backgroundColor: "#522b76",
        fill: false,
        // el total es la suma de las series: va debajo y más grueso para que una serie
        // igual al total (por ejemplo, solo canales PJSIP) siga viéndose encima
        borderWidth: 5,
        order: 1,
        },
        {
        label: 'DAHDI',
        data: dahdi,
        borderColor: "#0000ff",
        backgroundColor: "#0000ff",
        fill: false,
        },
        {
        // el muestreador cuenta los canales SIP/ y PJSIP/ en esta serie
        label: 'SIP/PJSIP',
        data: sip,
        borderColor: "#00cc66",
        backgroundColor: "#00cc66",
        fill: false,
        },
        {
        label: 'IAX',
        data: iax,
        borderColor: "#ff9900",
        backgroundColor: "#ff9900",
        fill: false,
        },
        {
        label: 'H323',
        data: h323,
        borderColor: "#ff99bb",
        backgroundColor: "#ff99bb",
        fill: false,
        },
        {
        label: 'Local',
        data: local,
        borderColor: "#ffff00",
        backgroundColor: "#ffff00",
        fill: false,
        },
      ],
    },
    options: {
        // escala de tiempo de Chart.js 4, mediante vendor/chartjs-adapter-moment
        scales: {
          x: {
            type: 'time',
            time: {
              unit: 'minute',
              tooltipFormat: 'lll',
            }
          }
        },
        elements: {
          line: { tension: 0.4 }  // la curva predeterminada de Chart.js 2
        },
    responsive: true, // indica a Chart.js que se adapte al tamaño del contenedor.
    maintainAspectRatio: false, // evita el comportamiento predeterminado de ancho y alto completos 
    },
  });
  return myChart1;
} 

function downloadPDF2() {
        var newCanvas = document.querySelector('#myChart');
        var newCanvasImg = newCanvas.toDataURL("image/jpeg", 1.0);
        var data = newCanvas.toDataURL();
        var docDefinition = {
            pageOrientation: 'landscape',
            pageSize: 'A4',
            content: [
                {text: 'Tlania Channel Usage', headlineLevel: 1},
                 " ",
                {
                 image: data,
                 width: 750
                }]
         };
         pdfMake.createPdf(docDefinition).download("channel-usage.pdf");
}

