%define modname reports
Summary: Issabel Reports Module
Name: issabel-reports
Version: 5.0.0
Release: 11.1
License: GPL-2.0-only AND GPL-3.0-or-later
Group:   Applications/System
Source0: issabel-%{modname}-%{version}.tar.gz
BuildArch: noarch

# %%pre: rpm -q; %%post: issabel-menumerge, issabel-dbprocess
Requires(pre): coreutils
Requires(pre): rpm
Requires(post): issabel-framework >= 5.0.0-11
Requires(post): coreutils
Requires(preun): issabel-framework >= 5.0.0-11
# paloSantoGraphImage sin fatal de JpGraph, framework PHP 8.5
Requires: issabel-framework >= 5.0.0-11
# billing_report, billing_rates y dest_distribution leen trunk.db (issabel-pbx)
Requires: issabel-pbx
# CDR en MariaDB (paloDB sobre PDO), rate.db en SQLite
Requires: php-pdo
Requires: php-mysqlnd
# endpoint SOAP de cdrreport (scenarios/soap.php)
Recommends: php-soap
# Los gráficos se dibujan en el navegador (Chart.js): no hace falta php-jpgraph (solo el8)
# ni liberation-sans-fonts (texto TTF de JpGraph).

Obsoletes: elastix-reports

%description
Issabel Reports Module

%prep
%setup -n %{name}-%{version}

%install
rm -rf %{buildroot}

# Archivos provistos por todos los módulos de Issabel
mkdir -p %{buildroot}/var/www/html/
mv modules/ %{buildroot}/var/www/html/

# Bibliotecas compartidas (también usadas por issabel-system, issabel-pbx, el panel y
# callcenter)
install -d %{buildroot}/var/www/html/libs/
for lib in paloSantoCDR paloSantoTrunk paloSantoRate paloSantoQueue; do
    install -m 0644 setup/$lib.class.php %{buildroot}/var/www/html/libs/
    rm -f setup/$lib.class.php
done

# La siguiente carpeta debe contener todos los datos que requiere el instalador,
# que no pueden ser manejados por RPM.
install -d %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
mv setup/ menu.xml %{buildroot}/usr/share/issabel/module_installer/%{name}-%{version}-%{release}/

%pre
mkdir -p /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/
touch /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/preversion_%{modname}.info
if [ $1 -eq 2 ]; then
    rpm -q --queryformat='%%{VERSION}-%%{RELEASE}' %{name} > /usr/share/issabel/module_installer/%{name}-%{version}-%{release}/preversion_%{modname}.info
fi

%post
pathModule="/usr/share/issabel/module_installer/%{name}-%{version}-%{release}"
preversion=$(cat "$pathModule/preversion_%{modname}.info" 2>/dev/null)
rm -f "$pathModule/preversion_%{modname}.info"

# Agregar el módulo a los menús de Issabel.
issabel-menumerge "$pathModule/menu.xml"

# rate.db (tarifas de facturación) en /var/www/db
if [ $1 -eq 1 ]; then #install
    issabel-dbprocess "install" "$pathModule/setup/db"
elif [ $1 -eq 2 ]; then #update
    issabel-dbprocess "update"  "$pathModule/setup/db" "$preversion"
fi

# setup/installer.php no tenía pasos (los menús y las bases de datos se manejan arriba),
# por lo que ya no se distribuye ni se ejecuta.


%preun
# Tlania bridge (T7.2): skip the uninstall actions while tlania-migrate-from-issabel --prepare
# marks the move to the tlania-* package that obsoletes this one (it keeps this state)
[ -e /var/lib/tlania/migrating ] && exit 0
pathModule="/usr/share/issabel/module_installer/%{name}-%{version}-%{release}"
if [ $1 -eq 0 ] ; then # Validation for desinstall this rpm
  echo "Delete Reports menus"
  issabel-menuremove "%{modname}"

  echo "Dump and delete %{name} databases"
  issabel-dbprocess "delete" "$pathModule/setup/db"
fi

%files
%defattr(-, root, root, -)
/var/www/html/modules/asterisk_log
/var/www/html/modules/billing_rates
/var/www/html/modules/billing_report
/var/www/html/modules/billing_setup
/var/www/html/modules/cdrreport
/var/www/html/modules/channelusage
/var/www/html/modules/dest_distribution
/var/www/html/modules/graphic_report
/var/www/html/modules/missed_calls
/var/www/html/modules/summary_by_extension
/var/www/html/libs/paloSantoCDR.class.php
/var/www/html/libs/paloSantoTrunk.class.php
/var/www/html/libs/paloSantoRate.class.php
/var/www/html/libs/paloSantoQueue.class.php
/usr/share/issabel/module_installer/%{name}-%{version}-%{release}

%changelog
* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-11.1
- Bridge release before the move to Tlania 0.1.0 alpha: while
  /var/lib/tlania/migrating exists (tlania-migrate-from-issabel --prepare)
  %%preun keeps the reports menus
  when the tlania-* package obsoletes this one. A plain erase still cleans up.

* Sat Nov 21 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-11
- License tag in SPDX form (GPL-2.0-only AND GPL-3.0-or-later), matching the license texts and source headers.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-10
- Portuguese (br) asterisk_log br.lang had a PHP syntax error: every page of the
  module failed in that language on PHP 8.

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-9
- Asterisk log viewer: INFO lines and words at the start of a line get their
  colour (strpos() returning 0 was taken as no match).

* Thu Nov 19 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-8
- Requires issabel-pbx: the billing modules read its trunk.db.

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-7
- jQuery 3: cdrreport DataTables Responsive modal close binds with .on("click")
  (no jquery-migrate warning).

* Wed Nov 18 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-6
- jQuery 3: charts use the framework Chart.js 4.6.1 (five Chart.js 2.7.2
  copies removed; datalabels 2.2.0 and chartjs-adapter-moment 1.0.1
  bundled); English DataTables strings with a language fallback; unused
  cdrreport js/ removed.
- Requires issabel-framework >= 5.0.0-11 (jQuery 3.7.1, jQuery UI 1.14.2).
- CDR: incoming/outgoing trunk filter uses the trunks configured in
  issabelPBX (numeric trunk names, extensions such as PJSIP/1001webrtc).
- missed_calls: a queue or ring-group call counts once, from the caller's
  rows; member Local legs are no longer listed; array filter values ignored.

* Mon Nov 16 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-5
- cdrreport SOAP: the CDR DSN is built with the document root as base path,
  so listCDR no longer fatals when run from modules/cdrreport/scenarios.
- paloSantoCDR: the ringgroups and queues_config joins are used only when
  those tables exist (cdrreport works without the ring groups or queues
  modules); counting and deleting CDRs no longer join ringgroups.
- missed_calls: a Dial answered by voicemail (no bridged channel) is a
  failed contact and no longer hides the earlier failed calls.
- summary_by_extension: the Top 10 popup link keeps action=graph (URL was
  HTML-escaped twice); chart JSON tolerates invalid UTF-8 in CDR data.
- billing_report: no PHP 8.5 deprecation when no filter field is selected.

* Sun Nov 15 2026 Evert Daniel Romero Garrido <taniapbx@gmail.com> - 5.0.0-4
- EL10 packaging: no php-jpgraph (el8 only) nor liberation-sans-fonts, the
  graphs are drawn with Chart.js; requires issabel-framework >= 5.0.0-6,
  php-pdo and php-mysqlnd, php-soap as Recommends.
- %%pre queryformat escaped; %%post without /tmp/new_module and without the
  no-op installer.php; %%files lists only this package's modules, the shared
  libraries and its module_installer directory, owned by root.
- paloSantoCDR: uniqueid lists through placeholders, field_name allowlist,
  anchored dates, trunk detection recognizes PJSIP channels; paloSantoRate,
  paloSantoTrunk and paloSantoQueue use placeholders and no static paloDB
  calls (PHP 8 fatal), rate names stay UTF-8.
- cdrreport: CDR fields and CEL events escaped (stored XSS from caller ID),
  CSRF token on CDR delete, CEL details only for calls the user may see,
  SOAP endpoint loads on PHP 8 (__construct, no incompatible listCDR
  override, DSN from generarDSNSistema).

