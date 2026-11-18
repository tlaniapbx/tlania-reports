<table width="99%" border="0" cellspacing="0" cellpadding="0" align="center" class="tabForm">
<tr>
    <td>
        <form method="POST" style="margin-bottom:0;" action="?menu={$menu}">
            <table width="100%" border="0" cellspacing="0" cellpadding="0" >
                <tr class="letra12">{$contentFilter}</tr>
            </table>
        </form>
    </td>
</tr>
<tr>
<td>
    <table width="100%" border="0" cellspacing="0" cellpadding="0">
    <tr>
        <td>
        <script type="text/javascript" src="libs/js/chart.js/chart.umd.min.js"></script>
        <script type="text/javascript">var destDistData = {$CHART_DATA nofilter}; var destDistNoRecords = "{$NO_RECORDS|escape:'javascript'}";</script>
        <div class="chart-container" id="destDistContainer" style="max-width: 630px; margin: 0 auto;">
            <canvas id="destDistChart" height="220"></canvas>
        </div>
        </td>
    </tr>
    {if $mostrarSumario}
    <tr>
        <td>
        <table class="table_data" align="center" cellspacing="0" cellpadding="0">
        <tr class="table_title_row">
            <td align='center' class="table_title_row borderLeft" style="background:none;">{$Rate_Name}</td>
            <td align='center' class="table_title_row">{$Title_Criteria}</td>
            <td align='center' class="table_title_row borderRight">%</td>
        </tr>
        {foreach name=outer item=fila from=$results}
        <tr>
            {foreach key=key item=item from=$fila name=data}
	    <td class="table_data" align="right">{$item}</td>
            {/foreach}
        </tr>
        {/foreach}
        </table>
        </td>
    </tr>
    {/if}
    </table>
</td>
</tr>
</table>