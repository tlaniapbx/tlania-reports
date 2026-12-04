<script type="text/javascript" src="libs/js/chart.js/chart.umd.min.js"></script>
<script type="text/javascript" src="modules/graphic_report/themes/default/vendor/chartjs-plugin-datalabels.min.js"></script>
<script>
var chartLabels = "{$chartLabels|escape:'javascript'}";
var chartData = "{$chartData|escape:'javascript'}";
var chartData2 = "{$chartData2|escape:'javascript'}";
var chartType = "{$Chart|escape:'javascript'}";
var chartTitle = "{$chartTitle|escape:'javascript'}";
var chartTitle2 = "{$chartTitle2|escape:'javascript'}";
var noData = "{$noData|escape:'javascript'}";
</script>

<div class="chart-container" id=chart align=center style="position: relative; max-height: 60vh;">
  <canvas id="myChart" height=60></canvas>
</div>
<div class="chart-container" id=chart2 align=center style="position: relative; max-height: 60vh;">
  <canvas id="myChart2" height=60></canvas>
</div>

<div class="text-right">
  <button type="button" class="btn btn-link" id="download-pdf2" onclick="downloadPDF2()">
    <span class="glyphicon glyphicon-stats" aria-hidden="true"></span>
    PDF
  </button>
</div>
