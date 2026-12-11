var table;
// Columnas que exportan CSV, Excel y PDF: todas las de datos, también las que Responsive plegó por
// falta de ancho (Duración, ID único...), menos las que el usuario ocultó con el botón de columnas y
// la del enlace CEL (dato 12). «:visible» dejaba fuera las plegadas.
function exportColumns(idx) {
    var column = table.column(idx);
    return column.visible() && column.dataSrc() !== 12;
}
$(document).ready( function () {
    if(typeof(module)=='undefined') {
        return;
    }
    // select.rows: textos de la extensión Select («1 fila seleccionada»), que el archivo JSON no trae
    table = $('#CDRreport').DataTable( {
    "language": {
                "url": "/modules/"+module+"/lang/datatables."+lang+".json",
                select: { rows: selectLabels }
                },
    pagingType: "full_numbers",
    mark: true,
    data: cdrs,
    orderClasses: false,
    searchDelay: 500,
     // Responsive pliega primero las columnas de menor prioridad (número mayor); sin prioridades
     // ocultaba Duración, que está a la derecha. Fecha, destino, duración, estado y fuente se quedan
     // en la tabla; los canales, el código de cuenta y el grupo de timbrado se pliegan antes.
     columnDefs: [
        { type: 'time-elapsed-dhms', targets: 8 },
        { responsivePriority: 1, targets: 0 },
        { responsivePriority: 2, targets: 3 },
        { responsivePriority: 3, targets: 8 },
        { responsivePriority: 4, targets: 7 },
        { responsivePriority: 5, targets: 1 },
    ],
    "order": [[ 0, "desc" ]],
    responsive: true,
    colReorder: true,
    lengthChange: true,
    select: {
            style: "multi+shift",
            blurable: true
            },
    bSort: true,
    "initComplete": function(settings, json) {
    buildData();
    $('div.dataTables_filter input').off('keyup.DT input.DT');

     var searchDelay = null;

     $('div.dataTables_filter input').on('keyup', function() {
         var search = $('div.dataTables_filter input').val();
         clearTimeout(searchDelay);
         searchDelay = setTimeout(function() {
            if (search != null) {
                table.search(search).draw();
                buildData();
            }
        }, 1000);
    });
    },
    "lengthMenu": [[10, 25, 50, 100], [10, 25, 50, 100]],
    "dom": '<"clear"><"top"<"row"<"col-md-12 nopadding"B>><"row"<"col-md-6 nopadding"l><"col-md-6 nopadding"f>>>'+
           '<"col-md-12 nopadding"rt>'+
           '<"bottom"<"row"<"col-md-6 nopadding"i><"col-md-6 nopadding"p>>><"clear">',
    buttons: [
       {
           className: 'btn-danger',
           text: '<i class="fa fa-eraser"></i> '+DELBTN,
           action: function () {
               var data = table.rows( { selected: true } ).data();
               var uniqueids=[];
               if (data.length < 1) {
                   alert(NOROWSMSG);
                   return true;
               }
               if (!confirm(DELMSG)) {
                  return true;
               }
               for (var i=0; i < data.length ;i++){
                   uniqueids.push(data[i][9]);
               }
               var uidslist = uniqueids.join(",");
               var date_start = document.getElementsByName("date_start")[0].value;
               var date_end = document.getElementsByName("date_end")[0].value;

               $.ajax({
                    url:'./index.php',
                    type: 'post',
                    data: {rawmode: 'yes', delete: 'delete', date_start: date_start, date_end: date_end, UIDsList: uidslist, cdrreport_csrf: CSRF_TOKEN},
                    success: function(response) {
                        if(response!="") {
                            alert(response);
                        } else {
                            var rows = table
                            .rows( '.selected' )
                            .remove()
                            .draw();
                            buildData();
                        }
                    }
               });
          }
       },
       {
       className: 'btn',
       text: '&nbsp'+'<i class="glyphicon glyphicon-eye-open"></i>'+'&nbsp',
       extend: 'colvis'
       },
       {
       className: 'btn',
       text: '&nbsp'+'<i class="glyphicon glyphicon-check"></i>'+'&nbsp',
       action: function() {
       table.rows().deselect();
       table.rows({
       page: 'current'
       }).select();
       }
       },
       {
       className: 'btn',
       text: '&nbsp'+'<i class="glyphicon glyphicon-unchecked"></i>'+'&nbsp',
       extend: 'selectNone'
       },
       {
       className: 'btn btn-link',
       extend: 'csvHtml5',
       exportOptions: {
           columns: exportColumns,
           },
       },
       {
       className: 'btn btn-link',
       extend: 'excelHtml5',
       exportOptions: {
           columns: exportColumns,
           },
       },
       {
       className: 'btn btn-link',
       extend: 'pdfHtml5',
       exportOptions: {
           columns: exportColumns,
           },
       orientation: 'landscape',
       },
   ],
} );
   table.on( 'select', function ( e, dt, type, ix ) {
     var selected = dt.rows({selected: true});
     if ( selected.count() > 100 ) {
       dt.rows(ix).deselect();
     }
} );
} );

document.onreadystatechange = function() {

    if($('#loader').length > 0) {
        if (document.readyState !== "complete") {
             document.querySelector(
               "#loader").style.visibility = "visible";
        } else {
            document.querySelector(
              "#loader").style.display = "none";
        }
    };
}
// colores del tema de Tlania (claro u oscuro) para la gráfica; si una propiedad
// no existe (otro tema), se usan los valores de Chart.js pensados para fondo blanco
function chartThemeColors() {
  var css = getComputedStyle(document.documentElement);
  function token(name, fallback) {
    var value = css.getPropertyValue(name).trim();
    return value !== '' ? value : fallback;
  }
  return {
    text: token('--tl-text', '#666666'),
    grid: token('--tl-border', 'rgba(0, 0, 0, 0.1)'),
    surface: token('--tl-surface', '#ffffff')
  };
}

// el conmutador claro/oscuro cambia data-tlania-theme sin recargar la página:
// la gráfica vuelve a leer los colores del tema y se redibuja
function applyChartTheme(chart) {
  var theme = chartThemeColors();
  ['x', 'y'].forEach(function(axis) {
    var scale = chart.options.scales[axis];
    scale.ticks.color = theme.text;
    scale.grid.color = theme.grid;
    scale.border.color = theme.grid;
  });
  chart.options.plugins.legend.labels.color = theme.text;
  chart.update('none');
}
if (window.MutationObserver) {
  new MutationObserver(function() {
    if (window.myChart1) { applyChartTheme(window.myChart1); }
  }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-tlania-theme'] });
}

//BuildChart(dates, descrip, ALL_count, ANSWERED_count,NOANSWER_count, BUSY_count, FAILED_count);
function BuildChart(labels, datalabels, all, answered, noanswer, busy, failed) {
  var theme = chartThemeColors();
  if (
        window.myChart1 !== undefined
        &&
        window.myChart1 !== null
        ) {
        window.myChart1.destroy();
    }
  var ctx = document.getElementById("myChart").getContext('2d');
  window.myChart1 = new Chart(ctx, {
    type: 'bar',
    data: {
      labels: labels, // nuestras etiquetas
      datasets: [
        {
        label: datalabels[1], // nombre de la serie
        data: answered, // nuestros valores
        borderColor: "#00cc44",
        backgroundColor: "#00cc44",
        fill: false,
        tension: 0.4,
        type: 'line'
        },
        {
        label: datalabels[2], // nombre de la serie
        data: busy, // nuestros valores
        borderColor: "#e68a00",
        backgroundColor: "#e68a00",
        fill: false,
        tension: 0.4,
        type: 'line'
        },
        {
        label: datalabels[3], // nombre de la serie
        data: failed, // nuestros valores
        borderColor: "#e62e00",
        backgroundColor: "#e62e00",
        fill: false,
        tension: 0.4,
        type: 'line'
        },
        {
        label: datalabels[4], // nombre de la serie
        data: noanswer, // nuestros valores
        borderColor: "#e6e600",
        backgroundColor: "#e6e600",
        fill: false,
        tension: 0.4,
        type: 'line'
        },
        {
        label: datalabels[0], // nombre de la serie
        data: all, // nuestros valores
        backgroundColor: "#522b76",
        borderWidth: 1
        },
     ]
    },
    options: {
      responsive: true, // indica a Chart.js que se adapte al tamaño del contenedor.
      maintainAspectRatio: false, // evita el comportamiento predeterminado de ancho y alto completos
      scales: {
        x: {
            ticks: { color: theme.text },
            grid: { color: theme.grid },
            border: { color: theme.grid }
        },
        y: {
            beginAtZero: true,
            ticks: {
                precision: 2, color: theme.text
            },
            grid: { color: theme.grid },
            border: { color: theme.grid }
        },
      },
      // opciones de los plugins incluidos (leyenda)
      plugins: {
        legend: {
            labels: { color: theme.text }
        }
      }
    },
    // plugins propios de esta gráfica (no son las opciones de arriba); fondo del lienzo con la superficie del tema: también queda en la imagen del PDF
    plugins: [{
      id: 'tlaniaThemeBackground',
      beforeDraw: function(chart) {
        var c = chart.ctx;
        c.save();
        c.globalCompositeOperation = 'destination-over';
        c.fillStyle = chartThemeColors().surface;
        c.fillRect(0, 0, chart.width, chart.height);
        c.restore();
      }
    }]
  });
  return myChart1;
}

function buildData() {
       var dates = [];
       var dates = table.column( 0 , { 'search': 'applied' })
                   .data()
                   .sort()
                   .map( function ( val ) {
                        return val.split(' ')[0];
                   } )
                   .unique();
       var x = document.getElementById('status');
       var callstatus = [];
       var descrip = [];
       for (var i = 0; i < x.length; i++) {
           callstatus.push(x[i].value);
           descrip.push(x[i].text);
       }
       for (var i = 0; i < callstatus.length; i++) {
            name = callstatus[i].replace(/\s/g, '');
            window[name+'_count'] = 0;
            window[name+'_total'] = [];
       }
            for (var j = 0; j < dates.length; j++) {
                var cant1 =  table.column( 0 , { 'search': 'applied' })
                             .data()
                             .filter( function ( value, index ) {
                                if (value.split(' ')[0] == dates[j]) {
                                    data = table.cell( index, 7 ).data();
                                    for (var i = 0; i < callstatus.length; i++) {
                                        if (callstatus[i] == "ALL") {
                                            name = callstatus[i].replace(/\s/g, '');
                                            window[name+'_count']++;
                                        }
                                        if (data.replace(/(<([^>]+)>)/gi, "") == descrip[i]) {
                                           name = callstatus[i].replace(/\s/g, '');
                                           window[name+'_count']++;
                                        }
                                    }
                                    return true;
                                } else {
                                     return false;
                                }
                             } )
                             .count();
                 for (var i = 0; i < callstatus.length; i++) {
                    name = callstatus[i].replace(/\s/g, '');
                    window[name+'_total'].push(window[name+'_count']);
                    window[name+'_count'] = 0;
                 }
            }
       //Si es reportado solo un dia se agregar un registro antes y otro despues en 0 para mejor visualizacion
       if (dates.length == 1) {
          if (dates[0] == '') {
              ALL_total[0] = 0;
          }
          dates.unshift('');
          dates.push('');
          for (var i = 0; i < callstatus.length; i++) {
               name = callstatus[i].replace(/\s/g, '');
               window[name+'_total'].unshift('0');
               window[name+'_total'].push('0');
          }
       }
       var chart = BuildChart(dates, descrip, ALL_total, ANSWERED_total,NOANSWER_total, BUSY_total, FAILED_total);
}


function downloadPDF2() {
	var newCanvas = document.querySelector('#myChart');
    var newCanvasImg = newCanvas.toDataURL("image/jpeg", 1.0);
    var jsPDF = window.jspdf.jsPDF;
	var doc = new jsPDF('landscape');
	doc.setFontSize(20);
	doc.text(15, 15, "Tlania CDR");
	doc.addImage(newCanvasImg, 'PNG', 10, 10, 280, 150 );
                var data = newCanvas.toDataURL();
                var docDefinition = {
                    pageOrientation: 'landscape',
                    pageSize: 'A4',
                    content: [
                        {text: 'Tlania CDR Chart', headlineLevel: 1},
                        " ",
                        {text: document.getElementById("msgFilter").textContent, headlineLevel: 1},
                        " ",
                        {
                        image: data,
                        width: 750
                    }]
                };
                pdfMake.createPdf(docDefinition).download("cdr-chart.pdf");
 }
