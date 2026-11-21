/*
 * Tlania billing_rates: help tooltip of the CSV import field (replaces an unlicensed
 * tooltip script, T6.11). It uses the jQuery UI Tooltip widget the framework loads.
 * The title keeps the old markup: "[!]Title[/!]text" shows a bold title line and "::"
 * breaks a line. The text is escaped before the markup is applied, so no other HTML
 * from a translation reaches the page.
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
