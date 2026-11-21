<?php
/* Licensing clean-up (Tlania T6.11): billing_rates no longer ships the unlicensed
 * jqueryTooltip.js ("todos los derechos reservados"); its help tooltip is the jQuery UI
 * Tooltip the framework loads, and the vendored files whose license was "not stated"
 * carry their upstream license text next to them.
 * Run: php tests/r5_licensing_test.php  (R5_ROOT=<other checkout> to test another tree) */
error_reporting(E_ALL);
$root = getenv('R5_ROOT') ? getenv('R5_ROOT') : dirname(__DIR__);
$fails = 0;
function check($cond, $msg) {
    global $fails;
    echo ($cond ? 'PASS' : 'FAIL').": $msg\n";
    if (!$cond) $fails++;
}

$theme = "$root/modules/billing_rates/themes/default";
check(!file_exists("$theme/js/jqueryTooltip.js"), 'billing_rates: jqueryTooltip.js is gone');

$tpl = (string)@file_get_contents("$theme/import_rate.tpl");
check(strpos($tpl, "<a class='rate-info-tooltip' title='{\$alert_import}'>") !== FALSE,
    'import_rate.tpl: the CSV help icon carries the rate-info-tooltip class and the help title');
check(strpos($tpl, "class='tooltip'") === FALSE,
    'import_rate.tpl: no bare "tooltip" class (Bootstrap hides it, jqueryTooltip read it)');

$js = (string)@file_get_contents("$theme/js/rate_info_tooltip.js");
check(preg_match('/\$\(\'\.rate-info-tooltip\'\)\.tooltip\(\{/', $js) === 1,
    'rate_info_tooltip.js: builds a jQuery UI tooltip on .rate-info-tooltip');
check(strpos($js, 'content: function()') !== FALSE && strpos($js, 'rateInfoTooltipHtml(') !== FALSE,
    'rate_info_tooltip.js: renders the [!]title[/!] markup through its own content callback');
check(strpos($js, "\$('<div>').text(String(text)).html()") !== FALSE,
    'rate_info_tooltip.js: escapes the translated text before applying the markup');
check(strpos($js, 'str_replace("[", "<"') === FALSE, 'rate_info_tooltip.js: no raw [ -> < conversion');

$css = (string)@file_get_contents("$theme/css/style.css");
check(strpos($css, '.ui-tooltip.rate-info-tooltip-box') !== FALSE && strpos($css, '#tooltip') === FALSE,
    'style.css: styles the jQuery UI tooltip box, not the old #tooltip element');

// Upstream license texts next to the vendored copies whose bundled file states none.
$licenses = array(
    'modules/channelusage/themes/default/js/moment.LICENSE.txt'      => 'Permission is hereby granted, free of charge',
    'modules/graphic_report/themes/default/js/moment.LICENSE.txt'    => 'Permission is hereby granted, free of charge',
    'modules/cdrreport/themes/default/js/vfs_fonts.LICENSE.txt'      => 'Apache License',
    'modules/channelusage/themes/default/js/vfs_fonts.LICENSE.txt'   => 'Apache License',
    'modules/graphic_report/themes/default/js/vfs_fonts.LICENSE.txt' => 'Apache License',
);
foreach ($licenses as $path => $needle) {
    check(strpos((string)@file_get_contents("$root/$path"), $needle) !== FALSE, "license text shipped: $path");
}
$tp = (string)@file_get_contents("$root/THIRD_PARTY.md");
check(stripos($tp, 'jqueryTooltip') === FALSE || strpos($tp, 'removed') !== FALSE, 'THIRD_PARTY.md: jqueryTooltip listed only as removed');
check(preg_match('/\|\s*not stated\s*\|\s*`/', $tp) === 0, 'THIRD_PARTY.md: no component left with a "not stated" license');

exit($fails > 0 ? 1 : 0);
