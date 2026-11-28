# Third-party components

Code written by others and bundled (vendored) in this repository. Each component keeps its own
license; the license file or header named here is the authority. Versions and licenses are read
from the files themselves; "not stated" means the bundled file does not say it.

| Component | Version | License | Path |
|---|---|---|---|
| DataTables bundle (with extensions and embedded JSZip, pako, FileSaver.js) | 1.10.24 (Issabel patch) | MIT (DataTables header); embedded: JSZip "MIT or GPL-3.0" (own notice), pako MIT (own notice), FileSaver.js 1.3.3 MIT (own notice) | `modules/cdrreport/themes/default/js/3_datatables.min.js`, `modules/cdrreport/themes/default/css/1_datatables.min.css` |
| pdfmake | 0.1.36 | MIT (`@license MIT` in the header); the bundle embeds other libraries whose notices are not reproduced in the header: NOASSERTION | `modules/cdrreport/themes/default/js/1_pdfmake.min.js`, `modules/channelusage/themes/default/js/pdfmake.min.js`, `modules/graphic_report/themes/default/js/pdfmake.min.js` |
| pdfmake virtual file system (Roboto fonts, Google) | Roboto 2.0011 (2014) | Apache-2.0 (font name table; `vfs_fonts.LICENSE.txt` next to each copy) | `modules/cdrreport/themes/default/js/2_vfs_fonts.js`, `modules/channelusage/themes/default/js/vfs_fonts.js`, `modules/graphic_report/themes/default/js/vfs_fonts.js` |
| mark.js (Julian Motz) | 8.9.1 | MIT (header) | `modules/cdrreport/themes/default/js/4_jquery.mark.min.js` |
| datatables.mark.js (Julian Motz) | 2.0.0 | MIT (header) | `modules/cdrreport/themes/default/js/5_datatables.mark.js` |
| jsPDF (James Hall and contributors) | 2.3.1 | MIT (header); embedded components with their own notices: MIT parts by yWorks GmbH, Steven Spungin (TwelveTone LLC), Willow Systems Corporation, Youssef Beddad, Aras Abbasi and others, FileSaver.js (MIT), and a BSD-style block (Adobe Systems Incorporated, 2008) | `modules/cdrreport/themes/default/js/8_jspdf.min.js` |
| Moment.js | 2.27.0 | MIT (upstream `LICENSE` of tag 2.27.0; `moment.LICENSE.txt` next to each copy) | `modules/channelusage/themes/default/js/1moment.min.js`, `modules/graphic_report/themes/default/js/1moment.min.js` |
| chartjs-adapter-moment | 1.0.1 | MIT (`modules/channelusage/themes/default/vendor/chartjs-adapter-moment.LICENSE.md`) | `modules/channelusage/themes/default/vendor/` |
| chartjs-plugin-datalabels | 2.2.0 | MIT (`modules/graphic_report/themes/default/vendor/chartjs-plugin-datalabels.LICENSE.md`) | `modules/graphic_report/themes/default/vendor/` |

## Notes for review

- **jqueryTooltip.js** (Robert Baumgartner, "todos los derechos reservados", no license) was removed in T6.11: the billing_rates CSV help now uses the jQuery UI Tooltip shipped by tlania-framework (MIT) through the module's own `js/rate_info_tooltip.js`.
- **Upstream licenses confirmed (T6.11):** Moment.js is MIT (upstream `LICENSE` at tag 2.27.0) and the Roboto fonts inside the pdfmake `vfs_fonts.js` say "Licensed under the Apache License, Version 2.0" in their name table. The upstream license text now ships next to each copy.

- **Embedded notices:** the minified bundles (DataTables, jsPDF, pdfmake) carry notices of embedded libraries inside the file. They are named above but not reviewed one by one; licenses beyond the top-level notice are pending review.
- **Apache-2.0 (Roboto) inside a repository whose headers say GPL-2.0-only:** the font data is a separate data asset with its own license text (`vfs_fonts.LICENSE.txt`); compatibility with GPL-2.0-only is a legal-review item.
- **Images:** the UI icons and help screenshots are inherited Issabel/Elastix material with no per-file notice; their license is NOASSERTION (`media-inventory.csv` in tlania-distro) and `REUSE.toml` maps them to `LicenseRef-Tlania-Unresolved`.
- **Apache-2.0 obligations (legal review flag):** the Roboto data is Apache-2.0 (`LICENSES/Apache-2.0.txt`; `vfs_fonts.LICENSE.txt` next to each copy). Apache-2.0 section 4(d) requires keeping the NOTICE text of a component that ships one; no separate NOTICE file ships with the Roboto data here, and one added later must be kept.
- **No PHP-3.0 file is bundled in this repository** (checked: PHP-3.0 PEAR files are in `tlaniaPBX`). The embedded JSZip "MIT or GPL-3.0" option is listed above and flagged for legal review.

## Cross-check

The find for `LICENSE*`/`COPYING*` lists only the root `LICENSE`. The two license files named
`*.LICENSE.md` in `vendor/` map to chartjs-adapter-moment and chartjs-plugin-datalabels; the
`moment.LICENSE.txt` and `vfs_fonts.LICENSE.txt` files in `themes/default/js/` map to Moment.js
and the Roboto fonts.

## DataTables English language file

`modules/cdrreport/lang/datatables.en.json` is the stock DataTables English language file (SpryMedia Limited). It carries no notice of its own; it is mapped to MIT in `REUSE.toml` because the DataTables bundle it belongs to is MIT (table above). Listed for legal review.
