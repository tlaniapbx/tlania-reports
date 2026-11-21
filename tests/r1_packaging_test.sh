#!/bin/bash
# Comprobaciones estáticas de empaquetado de tlania-reports en EL10 (AlmaLinux 10, dnf,
# PHP 8.5, Asterisk 24).
# Uso: bash tests/r1_packaging_test.sh   (desde cualquier lugar; sale con 1 ante cualquier FAIL)
set -u

REPO=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
SPEC=$REPO/tlania-reports.spec

fails=0
pass() { echo "PASS: $*"; }
fail() { echo "FAIL: $*"; fails=$((fails + 1)); }
# check "description" command...: PASS cuando el comando tiene éxito
check() { local d=$1; shift; if "$@" >/dev/null 2>&1; then pass "$d"; else fail "$d"; fi; }
# refute "description" command...: PASS cuando el comando falla (patrón ausente)
refute() { local d=$1; shift; if "$@" >/dev/null 2>&1; then fail "$d"; else pass "$d"; fi; }

# Spec sin %changelog (el historial puede mencionar cosas eliminadas).
BODY=$(sed '/^%changelog/,$d' "$SPEC")
# Solo scriptlets (%pre, %post, %preun, ...), hasta %files.
SCRIPTS=$(sed -n '/^%\(pre\|post\|preun\|postun\)\b/,/^%files/p' "$SPEC")
# Solo la sección %files.
FILES=$(sed -n '/^%files/,/^%changelog/p' "$SPEC")

# --- spec: dependencies ---
refute "spec: no hard php-jpgraph dependency (el8 only)" \
    grep -Eq '^Requires(\([a-z,]+\))?:.*php-jpgraph' <<<"$BODY"
refute "spec: no hard liberation-sans-fonts dependency" \
    grep -Eq '^Requires(\([a-z,]+\))?:.*liberation-sans-fonts' <<<"$BODY"
if grep -rqsE 'jpgraph/|paloSantoGraphImage' "$REPO/modules" --include='*.php'; then
    check "spec: JpGraph users present, php-jpgraph at most recommended" \
        grep -Eq '^Recommends:[[:space:]]*php-jpgraph' <<<"$BODY"
else
    pass "modules: no JpGraph users left"
fi
if grep -rqsE '\bimage(create|png|jpeg|gif|ttftext|string|destroy)[a-z]*[[:space:]]*\(' "$REPO/modules" "$REPO/setup" --include='*.php'; then
    check "spec: GD used by a module, php-gd required" grep -Eq '^Requires:[[:space:]]*php-gd' <<<"$BODY"
else
    pass "modules: no GD calls, php-gd not needed"
fi
check "spec: requires tlania-framework >= 5.0.0-11 (shared Chart.js 4)" \
    grep -Eq '^Requires:[[:space:]]*tlania-framework[[:space:]]*>=[[:space:]]*5\.0\.0-11' <<<"$BODY"
check "spec: %post requires tlania-framework (menumerge, dbprocess)" \
    grep -Eq '^Requires\(post\):[[:space:]]*tlania-framework' <<<"$BODY"
check "spec: requires php-pdo" grep -Eq '^Requires:[[:space:]]*php-pdo' <<<"$BODY"
check "spec: requires php-mysqlnd" grep -Eq '^Requires:[[:space:]]*php-mysqlnd' <<<"$BODY"
check "spec: php-soap is only recommended (SOAP endpoint)" grep -Eq '^Recommends:[[:space:]]*php-soap' <<<"$BODY"
refute "spec: no file requires on /bin or /sbin paths" \
    grep -Eq '^(Requires|Requires\([a-z,]+\)):[[:space:]]*/(s?bin)/' <<<"$BODY"
# D5: the renamed package replaces the package of the old name on upgrade
check "spec: Release 13" grep -Eq '^Release:[[:space:]]*13$' <<<"$BODY"
check "spec: Obsoletes issabel-reports < %{version}-%{release}" grep -Eqx 'Obsoletes:[[:space:]]*issabel-reports < %\{version\}-%\{release\}' <<<"$BODY"
check "spec: Provides issabel-reports = %{version}-%{release}" grep -Eqx 'Provides:[[:space:]]*issabel-reports = %\{version\}-%\{release\}' <<<"$BODY"
check "spec: changelog entry for 5.0.0-12" grep -Eq '^\* Sat Nov 21 2026 .* - 5\.0\.0-12$' "$SPEC"
check "spec: changelog entry for 5.0.0-13 (T6.11 licensing)" grep -Eq '^\* Sat Nov 21 2026 .* - 5\.0\.0-13$' "$SPEC"
check "spec: changelog rename entry text" \
    grep -Fqx -- "- Renamed from $(sed -n 's/^Obsoletes:[[:space:]]*\([^ ]*\) <.*/\1/p' <<<"$BODY"); part of Tlania 0.1.0 alpha." "$SPEC"
check "spec: changelog entry for 5.0.0-5" grep -Eq '^\* .* - 5\.0\.0-5$' "$SPEC"

# --- spec: scriptlets ---
refute "spec: no /tmp/ paths" grep -q '/tmp/' <<<"$BODY"
refute "spec: no /tmp/new_module" grep -q 'new_module' <<<"$BODY"
refute "spec: installer.php is not run" grep -Eq '^[^#]*installer\.php' <<<"$SCRIPTS"
refute "spec: no php run as root in scriptlets" grep -Eq '^[[:space:]]*(/usr/bin/)?php[[:space:]]' <<<"$SCRIPTS"
refute "spec: no chown in scriptlets" grep -Eq '(^|[[:space:]])chown[[:space:]]' <<<"$SCRIPTS"
refute "spec: no backtick command substitution in scriptlets" grep -q '`' <<<"$SCRIPTS"
refute "spec: no unescaped rpm query tags in scriptlets" grep -Eq '(^|[^%])%\{(VERSION|RELEASE|NAME)\}' <<<"$SCRIPTS"
check "spec: %pre queryformat escaped" grep -Fq -e "--queryformat='%%{VERSION}-%%{RELEASE}'" <<<"$SCRIPTS"
check "spec: %post runs tlania-menumerge on menu.xml" grep -Eq 'tlania-menumerge "\$pathModule/menu.xml"' <<<"$SCRIPTS"
check "spec: %post installs rate.db with tlania-dbprocess" \
    grep -Eq 'tlania-dbprocess "install" "\$pathModule/setup/db"' <<<"$SCRIPTS"
check "spec: %post updates rate.db with tlania-dbprocess" \
    grep -Eq 'tlania-dbprocess "update" +"\$pathModule/setup/db" "\$preversion"' <<<"$SCRIPTS"
check "spec: %preun removes the menus only on erase" grep -Eq 'tlania-menuremove "%\{modname\}"' <<<"$SCRIPTS"
check "setup/db: rate.db description kept" grep -q '^\[rate\]' "$REPO/setup/db/db.info"
check "setup/db: rate.db install schema kept" test -f "$REPO/setup/db/install/rate/1_schema.sql"
refute "setup/installer.php removed (no steps left)" test -e "$REPO/setup/installer.php"

# --- spec: %files ---
refute "%files: does not claim /var/www/html/*" grep -Eq '^(%\{_localstatedir\}|/var)/www/html/\*' <<<"$FILES"
refute "%files: does not claim /var/www/html/modules/*" grep -Eq '^/var/www/html/modules/\*' <<<"$FILES"
refute "%files: does not claim /var/www/html/libs" grep -Eq '^/var/www/html/libs/?(\*)?$' <<<"$FILES"
refute "%files: does not claim every module_installer directory" \
    grep -Eq '^/usr/share/tlania/module_installer/\*' <<<"$FILES"
check "%files: root-owned by default" grep -Eq '^%defattr\(-, *root, *root' <<<"$FILES"
check "%files: owns its module_installer directory" \
    grep -Eq '^/usr/share/tlania/module_installer/%\{name\}-%\{version\}-%\{release\}$' <<<"$FILES"
for d in "$REPO"/modules/*/; do
    m=$(basename "$d")
    check "%files: owns module $m" grep -Eq "^/var/www/html/modules/$m\$" <<<"$FILES"
done
n_mod=$(grep -Ec '^/var/www/html/modules/' <<<"$FILES")
n_dir=$(find "$REPO/modules" -mindepth 1 -maxdepth 1 -type d | wc -l)
check "%files: exactly the modules of this repository ($n_dir)" test "$n_mod" -eq "$n_dir"
for lib in paloSantoCDR paloSantoTrunk paloSantoRate paloSantoQueue; do
    check "%files: owns libs/$lib.class.php" grep -Eq "^/var/www/html/libs/$lib\.class\.php\$" <<<"$FILES"
    check "%install: installs setup/$lib.class.php into libs" test -f "$REPO/setup/$lib.class.php"
done
check "%install: installs the shared libraries 0644" \
    grep -Eq 'install -m 0644 setup/\$lib\.class\.php %\{buildroot\}/var/www/html/libs/' <<<"$BODY"
refute "%files: no %attr making files asterisk-owned" grep -Eq '%attr\([^)]*asterisk' <<<"$FILES"

# --- análisis con rpmspec (cuando las herramientas rpm están instaladas) ---
if command -v rpmspec >/dev/null 2>&1; then
    check "rpmspec parses the spec" rpmspec -P "$SPEC"
else
    echo "SKIP: rpmspec not installed"
fi

# billing_report, billing_rates y dest_distribution leen trunk.db de tlania-pbx
check "spec: Requires tlania-pbx (trunk.db)" grep -Eq '^Requires:[[:space:]]*tlania-pbx$' "$SPEC"

if [ "$fails" -gt 0 ]; then echo "FAILED: $fails"; exit 1; fi

# Todo archivo .lang compila: un error de sintaxis en uno es un fatal para cada
# página de su módulo en ese idioma (PHP 8 lanza ParseError desde include)
for f in $(find "$REPO/modules" -name '*.lang'); do
    check "lang compiles: ${f#$REPO/}" php -l "$f"
done

echo "ALL PASS"
