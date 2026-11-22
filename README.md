```
  ___               _          _ 
 |_ _|___ ___  __ _| |__   ___| |
  | |/ __/ __|/ _` | '_ \ / _ \ |
  | |\__ \__ \ (_| | |_) |  __/ |
 |___|___/___/\__,_|_.__/ \___|_|
```

Tlania es una distribución y una interfaz gráfica de código abierto para sistemas de comunicaciones unificadas, basada en [Issabel](https://www.issabel.org/ "Sitio de Issabel").

Usa como núcleo el software de PBX de código abierto [Asterisk©](http://www.asterisk.org/ "Página de Asterisk").

Reports
----

Módulos de reportes de Tlania: registro de llamadas (CDR, también por SOAP), llamadas
perdidas, resumen por extensión, uso de canales, distribución de destinos, gráficos,
tarifación y registro de Asterisk. Instala además las bibliotecas compartidas de CDR,
troncales, tarifas y colas que usan otros módulos.

Modernización (rama `modernization`)
----

Este fork porta el módulo a **AlmaLinux 10 + PHP 8.5 (Remi) + MariaDB 11.8 + Asterisk 24**,
junto con los forks `framework`, `firstboot`, `config_helpers`, `tlaniaPBX`, `pbx`, `system`,
`my_extension` y `security` (que requiere este paquete).

- **Empaquetado:** sin `php-jpgraph` (solo existe para el8) ni copias en `/tmp` como root; el
  RPM solo es dueño de los archivos del módulo. Requiere `tlania-framework >= 5.0.0-6`,
  `php-pdo` y `php-mysqlnd`; `php-soap` es opcional (Recommends).
- **Gráficos:** JpGraph se reemplazó por Chart.js en el navegador (distribución de destinos y
  Top 10 del resumen por extensión); ninguna página falla si JpGraph no está instalado.
- **PHP 8.5:** páginas y endpoint SOAP sin avisos con E_ALL (constructores PHP4 de
  `LogParser_Full`, `core_CDR` y `SOAP_CDR`, `utf8_decode`, `fgetcsv`, expresiones regulares).
- **Asterisk 24 / PJSIP:** los filtros de CDR y la detección de troncales reconocen canales
  PJSIP; las llamadas perdidas se calculan bien con el dialplan basado en `Gosub` (también
  cuando contesta el buzón de voz); el registro de Asterisk lee el log `full` de Asterisk 24.
- **Tarifación:** el reporte lee los CDR de MariaDB (`asteriskcdrdb.cdr`) y aplica las tarifas
  en PHP con su historial, en lugar de `master.db`, que no existe en tlaniaPBX/EL10.
- **Seguridad:** SQL con parámetros o listas permitidas, identificador de llamante y líneas del
  log escapados, token CSRF al borrar CDR y al editar, borrar o importar tarifas, restricción
  `viewany` aplicada y contraseñas de DSN tomadas de `generarDSNSistema`.

**Pruebas:** `php tests/<nombre>_test.php` (por ejemplo `php tests/r1_cdr_test.php`) para cada
archivo `tests/*_test.php`, y `bash tests/r1_packaging_test.sh`. La capa de docker
`reportsmodule` instala el RPM sobre la imagen de `my_extension` para probarlo en vivo con
llamadas SIPp.

Paquete Debian (rama `debian13`)
----

En Debian 13 el módulo se publica como el paquete `tlania-reports` (`all`, versión `5.0.0.14`,
que continúa la numeración del RPM 5.0.0-13). El directorio `debian/` vive junto al código
(formato `3.0 (native)`).

- **Menús y base de datos:** el paquete instala `/usr/share/tlania/module_installer/tlania-reports/`
  (`menu.xml`, `module.conf`, `setup/db`) y el activador de dpkg de `tlania-framework` hace el
  resto: menús y `rate.db` (tarifas). Al quitar el paquete se borran los menús; `rate.db` solo
  se borra con `purge`. Los CDR de MariaDB son de `tlaniapbx` y nunca se tocan.
- **Bibliotecas compartidas:** `/var/www/html/libs/paloSanto{CDR,Trunk,Rate,Queue}.class.php`
  las trae solo este paquete (la prueba de empaquetado comprueba que ningún otro `.deb` las
  incluya).
- **Dependencias:** `tlania-framework`, `tlania-config-helpers`, `tlania-pbx` (las tarifas leen
  `trunk.db`), `php8.4-mysql` y `php8.4-sqlite3`; recomienda `php8.4-soap`.

Construcción e instalación (necesita los paquetes de Tlania de los que depende):

    sudo apt-get build-dep ./
    dpkg-buildpackage -us -uc -b
    sudo apt-get install ../tlania-reports_5.0.0.14_all.deb

**Pruebas de empaquetado:** `TLANIA_DEB_DIR=.. bash tests/r1_packaging_test.sh` (campos de
control, contenido, bibliotecas y scripts del mantenedor del `.deb`). `tests/deb_lifecycle_test.sh`
recorre instalación, actualización, retirada, reinstalación y purga con una tarifa sembrada;
necesita systemd como PID 1 (contenedor `tlania/base:deb13-clean`), por eso la CI lo salta.

License
----

GPLv2 or Later

>This program is free software; you can redistribute it and/or
>modify it under the terms of the GNU General Public License
>as published by the Free Software Foundation; either version 2
>of the License, or (at your option) any later version.

>This program is distributed in the hope that it will be useful,
>but WITHOUT ANY WARRANTY; without even the implied warranty of
>MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
>GNU General Public License for more details.

>You should have received a copy of the GNU General Public License
>along with this program; if not, write to the Free Software
>Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA  02110-1301, USA.

### jQuery 3 (noviembre 2026)

Requiere `tlania-framework >= 5.0.0-11` (jQuery 3.7.1, jQuery UI 1.14.2). Las gráficas usan el Chart.js 4 del framework (sin copias de Chart.js 2) y se añadió la traducción inglesa de DataTables. El modal de DataTables Responsive de cdrreport enlaza el cierre con `.on("click")`, sin avisos de jquery-migrate.
- El paquete depende de `tlania-pbx`: los módulos de facturación leen su `trunk.db`.

Créditos y licencia
----

Tlania está basada en [Issabel](https://www.issabel.org/) y es software de código abierto. Este repositorio conserva las licencias y los avisos de copyright del software original (ver el archivo `LICENSE`, la etiqueta `License` del paquete y las cabeceras de cada archivo).

La modernización de esta versión (AlmaLinux 10, PHP 8.5, Asterisk 24 y MariaDB 11.8) fue realizada por **Evert Daniel Romero Garrido** ([taniapbx@gmail.com](mailto:taniapbx@gmail.com)).
