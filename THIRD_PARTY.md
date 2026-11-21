# Third-party components

Code written by others and bundled (vendored) in this repository. Each component keeps its own
license; the license file or header named here is the authority. Versions and licenses are read
from the files themselves; "not stated" means the bundled file does not say it.

| Component | Version | License | Path |
|---|---|---|---|
| DataTables (with extensions) | 1.10.24 (Issabel patch) | MIT (header) | `modules/cdrreport/themes/default/js/3_datatables.min.js`, `modules/cdrreport/themes/default/css/1_datatables.min.css` |
| pdfmake | 0.1.36 | MIT (header) | `modules/cdrreport/themes/default/js/1_pdfmake.min.js`, `modules/channelusage/themes/default/js/pdfmake.min.js`, `modules/graphic_report/themes/default/js/pdfmake.min.js` |
| pdfmake virtual file system (Roboto fonts) | not stated | not stated | `modules/cdrreport/themes/default/js/2_vfs_fonts.js`, `modules/channelusage/themes/default/js/vfs_fonts.js`, `modules/graphic_report/themes/default/js/vfs_fonts.js` |
| mark.js (Julian Motz) | 8.9.1 | MIT (header) | `modules/cdrreport/themes/default/js/4_jquery.mark.min.js` |
| datatables.mark.js (Julian Motz) | 2.0.0 | MIT (header) | `modules/cdrreport/themes/default/js/5_datatables.mark.js` |
| jsPDF (James Hall) | 2.3.1 | MIT (header) | `modules/cdrreport/themes/default/js/8_jspdf.min.js` |
| Moment.js | 2.27.0 | not stated | `modules/channelusage/themes/default/js/1moment.min.js`, `modules/graphic_report/themes/default/js/1moment.min.js` |
| chartjs-adapter-moment | 1.0.1 | MIT (`modules/channelusage/themes/default/vendor/chartjs-adapter-moment.LICENSE.md`) | `modules/channelusage/themes/default/vendor/` |
| chartjs-plugin-datalabels | 2.2.0 | MIT (`modules/graphic_report/themes/default/vendor/chartjs-plugin-datalabels.LICENSE.md`) | `modules/graphic_report/themes/default/vendor/` |
| jqueryTooltip (Robert Baumgartner) | not stated | not stated (header: all rights reserved) | `modules/billing_rates/themes/default/js/jqueryTooltip.js` |

## Notes for review

- **jqueryTooltip.js** says "todos los derechos reservados" (all rights reserved) and grants no license. It needs a replacement or the author's permission before a public release.
- **Not stated:** Moment.js (MIT upstream) and the pdfmake `vfs_fonts.js` (Roboto, Apache-2.0 upstream) carry no license in the bundled file.

## Cross-check

The find for `LICENSE*`/`COPYING*` lists only the root `LICENSE`. The two license files named
`*.LICENSE.md` in `vendor/` map to chartjs-adapter-moment and chartjs-plugin-datalabels.
