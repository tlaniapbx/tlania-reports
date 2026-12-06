# Componentes de terceros

Código escrito por otros e incluido (vendorizado) en este repositorio. Cada componente conserva su
propia licencia; la autoridad es el archivo de licencia o la cabecera que se nombra aquí. Las
versiones y las licencias se leen de los propios archivos; «not stated» significa que el archivo
incluido no la declara.

| Componente | Versión | Licencia | Path |
|---|---|---|---|
| DataTables bundle (con extensiones y JSZip, pako y FileSaver.js incrustados) | 1.10.24 (parche de Issabel) | MIT (cabecera de DataTables); incrustados: JSZip «MIT or GPL-3.0» (aviso propio), pako MIT (aviso propio), FileSaver.js 1.3.3 MIT (aviso propio) | `modules/cdrreport/themes/default/js/3_datatables.min.js`, `modules/cdrreport/themes/default/css/1_datatables.min.css` |
| pdfmake | 0.1.36 | MIT (`@license MIT` en la cabecera); el bundle incrusta otras bibliotecas cuyos avisos no se reproducen en la cabecera: NOASSERTION | `modules/cdrreport/themes/default/js/1_pdfmake.min.js`, `modules/channelusage/themes/default/js/pdfmake.min.js`, `modules/graphic_report/themes/default/js/pdfmake.min.js` |
| sistema de archivos virtual de pdfmake (fuentes Roboto, Google) | Roboto 2.0011 (2014) | Apache-2.0 (tabla de nombres de la fuente; `vfs_fonts.LICENSE.txt` junto a cada copia) | `modules/cdrreport/themes/default/js/2_vfs_fonts.js`, `modules/channelusage/themes/default/js/vfs_fonts.js`, `modules/graphic_report/themes/default/js/vfs_fonts.js` |
| mark.js (Julian Motz) | 8.9.1 | MIT (cabecera) | `modules/cdrreport/themes/default/js/4_jquery.mark.min.js` |
| datatables.mark.js (Julian Motz) | 2.0.0 | MIT (cabecera) | `modules/cdrreport/themes/default/js/5_datatables.mark.js` |
| Complemento de ordenamiento time-elapsed-dhms de DataTables (caochenghua) | commit 7c6bfd5 de DataTables/Plugins (idéntico byte a byte) | MIT (`License.txt` de github.com/DataTables/Plugins, SpryMedia Limited) | `modules/cdrreport/themes/default/js/7_time-elapsed-dhms.js` |
| Traducciones de DataTables (br, ca, cn, da, de, es, fa, fr, it, ja, ru, sr) | `i18n/*.lang` de DataTables/Plugins, 2012-2020 (idénticas byte a byte salvo el comentario de cabecera, que JSON no admite) | MIT (`License.txt` de DataTables/Plugins); los traductores que nombra cada cabecera figuran en `REUSE.toml`. | `modules/cdrreport/lang/datatables.*.json` |
| Traducción ucraniana de DataTables | `i18n/uk.json` de DataTables/Plugins, commit 7d5b0c7 (2023-02-03), idéntica byte a byte (reemplazo de la decisión E-8) | MIT (`License.txt` de DataTables/Plugins, SpryMedia Limited) | `modules/cdrreport/lang/datatables.uk.json` |
| Imágenes de ordenamiento de DataTables | `media/images/sort_*.png` de la etiqueta 1.10.21 de DataTables/DataTables (idénticas byte a byte) | MIT (`license.txt` de DataTables, SpryMedia Limited) | `modules/cdrreport/themes/default/images/sort_*.png` |
| jsPDF (James Hall y colaboradores) | 2.3.1 | MIT (cabecera); componentes incrustados con sus propios avisos: partes MIT de yWorks GmbH, Steven Spungin (TwelveTone LLC), Willow Systems Corporation, Youssef Beddad, Aras Abbasi y otros, FileSaver.js (MIT) y un bloque de estilo BSD (Adobe Systems Incorporated, 2008) | `modules/cdrreport/themes/default/js/8_jspdf.min.js` |
| Moment.js | 2.27.0 | MIT (`LICENSE` original de la etiqueta 2.27.0; `moment.LICENSE.txt` junto a cada copia) | `modules/channelusage/themes/default/js/1moment.min.js`, `modules/graphic_report/themes/default/js/1moment.min.js` |
| chartjs-adapter-moment | 1.0.1 | MIT (`modules/channelusage/themes/default/vendor/chartjs-adapter-moment.LICENSE.md`) | `modules/channelusage/themes/default/vendor/` |
| chartjs-plugin-datalabels | 2.2.0 | MIT (`modules/graphic_report/themes/default/vendor/chartjs-plugin-datalabels.LICENSE.md`) | `modules/graphic_report/themes/default/vendor/` |

## Notas

- **jqueryTooltip.js** (Robert Baumgartner, «todos los derechos reservados», sin licencia) se eliminó (removed): la ayuda del CSV de tarifas (billing_rates) ahora usa jQuery UI Tooltip, que incluye tlania-framework (MIT), mediante el propio `js/rate_info_tooltip.js` del módulo.
- **Licencias originales confirmadas:** Moment.js es MIT (`LICENSE` original de la etiqueta 2.27.0) y las fuentes Roboto dentro de `vfs_fonts.js` de pdfmake dicen «Licensed under the Apache License, Version 2.0» en su tabla de nombres. El texto de la licencia original se incluye ahora junto a cada copia.
- **Avisos incrustados:** los paquetes minificados (DataTables, jsPDF, pdfmake) llevan dentro del archivo avisos de las bibliotecas que incorporan. Se nombran arriba, pero no se revisaron uno por uno; las licencias más allá del aviso de nivel superior están pendientes de revisión.
- **Apache-2.0 (Roboto) dentro de un repositorio cuyas cabeceras dicen GPL-2.0-only:** los datos de la fuente son un recurso de datos aparte con su propio texto de licencia (`vfs_fonts.LICENSE.txt`); la compatibilidad con GPL-2.0-only es un punto de revisión legal.
- **Imágenes:** los iconos de la interfaz y las capturas de la ayuda son material heredado de Issabel/Elastix sin aviso por archivo; su licencia es NOASSERTION (`media-inventory.csv` en tlania-distro) y `REUSE.toml` las asigna a `LicenseRef-Tlania-Unresolved`.
- **Obligaciones de Apache-2.0 (señalado para revisión legal):** los datos de la fuente Roboto son Apache-2.0 (`LICENSES/Apache-2.0.txt`; `vfs_fonts.LICENSE.txt` junto a cada copia). La sección 4(d) de Apache-2.0 exige conservar el texto NOTICE de un componente que lo incluya; con los datos de Roboto no se distribuye ningún archivo NOTICE y, si se añade uno, debe conservarse.
- **En este repositorio no se incluye ningún archivo PHP-3.0** (verificado: los archivos PEAR con licencia PHP-3.0 están en `tlaniaPBX`). La opción «MIT or GPL-3.0» de JSZip incrustado figura arriba y está señalada para revisión legal.

## Verificación cruzada

La búsqueda de `LICENSE*`/`COPYING*` lista solo el `LICENSE` de la raíz. Los dos archivos de licencia
llamados `*.LICENSE.md` en `vendor/` corresponden a chartjs-adapter-moment y chartjs-plugin-datalabels; los
archivos `moment.LICENSE.txt` y `vfs_fonts.LICENSE.txt` en `themes/default/js/` corresponden a Moment.js
y a las fuentes Roboto.

## Archivo de idioma inglés de DataTables

`modules/cdrreport/lang/datatables.en.json` es el archivo de idioma inglés estándar de DataTables (SpryMedia Limited). No lleva aviso propio; se asigna a MIT en `REUSE.toml` porque el bundle de DataTables al que pertenece es MIT (tabla de arriba). Señalado para revisión legal.
