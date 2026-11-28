# Copyright and authorship: tlania-reports

This file records who holds the copyright in this repository. It is factual and short; it is not
legal advice and it is not a certification of legal compliance. Rules: `docs/legal/COPYRIGHT-POLICY.md`
in tlania-distro. Original notices are never removed or replaced.

## Holders per component

| Component | Holder | Basis |
|---|---|---|
| Original module code and setup files (`modules/`, `setup/`) | Palosanto Solutions S.A. (Elastix heritage); Issabel Foundation and contributors | Original notices kept verbatim in the file headers: 2006 (Palosanto Solutions S.A.), 2017, 2019 and 2021 (Issabel Foundation) |
| Tlania modifications | Evert Daniel Romero Garrido <tlaniapbx@gmail.com> | `Modifications Copyright (C) 2026` lines, added only to the 28 files with verified Tlania changes (the report modules under `modules/`) |
| Debian packaging, CI, tests, documentation (`debian/`, `.github/`, `tests/`, `docs/`) | Evert Daniel Romero Garrido <tlaniapbx@gmail.com> | Written for Tlania (git history); license pending owner decision |
| UI images and help screenshots | Issabel Foundation and contributors (heritage); per-file origin unverified | `media-inventory.csv` in tlania-distro; NOASSERTION |

## Vendored third-party components

Each keeps its own copyright and license (see `THIRD_PARTY.md`).

| Component | Holder | License | Path |
|---|---|---|---|
| DataTables bundle 1.10.24 (with JSZip, pako, FileSaver.js) | SpryMedia Ltd.; Stuart Knightley; Eli Grey | MIT; JSZip MIT or GPL-3.0 (dual, per its notice) | `modules/cdrreport/themes/default/{js/3_datatables.min.js,css/1_datatables.min.css}` |
| pdfmake 0.1.36 | bpampuch and contributors | MIT (own notice) | `3 copies under modules/*/themes/default/js/` |
| pdfmake vfs_fonts (Roboto) | Google Inc. | Apache-2.0 | `3 copies under modules/*/themes/default/js/` |
| mark.js 8.9.1, datatables.mark.js 2.0.0 | Julian Motz | MIT | `modules/cdrreport/themes/default/js/` |
| jsPDF 2.3.1 (with embedded components) | James Hall and contributors named in the file; Adobe Systems Incorporated (BSD-style block) | MIT; embedded notices pending review | `modules/cdrreport/themes/default/js/8_jspdf.min.js` |
| Moment.js 2.27.0 | JS Foundation and other contributors | MIT | `2 copies under modules/{channelusage,graphic_report}/themes/default/js/` |
| chartjs-adapter-moment 1.0.1 | Chart.js Contributors | MIT | `modules/channelusage/themes/default/vendor/` |
| chartjs-plugin-datalabels 2.2.0 | chartjs-plugin-datalabels contributors | MIT | `modules/graphic_report/themes/default/vendor/` |

## Original and modified code

- Files that carry an Elastix/Issabel header keep it verbatim. 224 files carry the notice "subject to the General Public License (GPL) Version 2" (no later-version clause); per decision S19 that text decides the identifier (`GPL-2.0-only`).
- Files that were modified for Tlania additionally carry the Tlania modification block and SPDX tags added by `tools/license-audit`.
- Files without any license statement are mapped in `REUSE.toml` to `LicenseRef-Tlania-Unresolved`; no license is assigned to them by this file.
- `LICENSE` is the text of the GPL version 3 (29 June 2007).

## Pending (see tlania-distro `reports/license-audit/unresolved-licenses.csv`)

- Files without a header, including Tlania-written files: license to be decided by the owner (a GPL-3.0-or-later choice is not available inside a GPL-2.0-only combined work).
- Non-standard header wording ("subject to the General Public License (GPL) Version 2") needs legal review to confirm it means GPL-2.0-only.
- Images: origin and license per file unverified.
