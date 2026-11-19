#!/bin/bash
# Static packaging checks for issabel-reports on EL10 (AlmaLinux 10, dnf,
# PHP 8.5, Asterisk 24).
# Usage: bash tests/r1_packaging_test.sh   (from anywhere; exits 1 on any FAIL)
set -u

REPO=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
SPEC=$REPO/issabel-reports.spec

fails=0
pass() { echo "PASS: $*"; }
fail() { echo "FAIL: $*"; fails=$((fails + 1)); }
# check "description" command...: PASS when the command succeeds
check() { local d=$1; shift; if "$@" >/dev/null 2>&1; then pass "$d"; else fail "$d"; fi; }
# refute "description" command...: PASS when the command fails (pattern absent)
refute() { local d=$1; shift; if "$@" >/dev/null 2>&1; then fail "$d"; else pass "$d"; fi; }

# Spec without %changelog (history may mention removed things).
BODY=$(sed '/^%changelog/,$d' "$SPEC")
# Scriptlets only (%pre, %post, %preun, ...), up to %files.
SCRIPTS=$(sed -n '/^%\(pre\|post\|preun\|postun\)\b/,/^%files/p' "$SPEC")
# %files section only.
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
check "spec: requires issabel-framework >= 5.0.0-11 (shared Chart.js 4)" \
    grep -Eq '^Requires:[[:space:]]*issabel-framework[[:space:]]*>=[[:space:]]*5\.0\.0-11' <<<"$BODY"
check "spec: %post requires issabel-framework (menumerge, dbprocess)" \
    grep -Eq '^Requires\(post\):[[:space:]]*issabel-framework' <<<"$BODY"
check "spec: requires php-pdo" grep -Eq '^Requires:[[:space:]]*php-pdo' <<<"$BODY"
check "spec: requires php-mysqlnd" grep -Eq '^Requires:[[:space:]]*php-mysqlnd' <<<"$BODY"
check "spec: php-soap is only recommended (SOAP endpoint)" grep -Eq '^Recommends:[[:space:]]*php-soap' <<<"$BODY"
refute "spec: no file requires on /bin or /sbin paths" \
    grep -Eq '^(Requires|Requires\([a-z,]+\)):[[:space:]]*/(s?bin)/' <<<"$BODY"
check "spec: release bumped to 10" grep -Eq '^Release:[[:space:]]*10$' <<<"$BODY"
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
check "spec: %post runs issabel-menumerge on menu.xml" grep -Eq 'issabel-menumerge "\$pathModule/menu.xml"' <<<"$SCRIPTS"
check "spec: %post installs rate.db with issabel-dbprocess" \
    grep -Eq 'issabel-dbprocess "install" "\$pathModule/setup/db"' <<<"$SCRIPTS"
check "spec: %post updates rate.db with issabel-dbprocess" \
    grep -Eq 'issabel-dbprocess "update" +"\$pathModule/setup/db" "\$preversion"' <<<"$SCRIPTS"
check "spec: %preun removes the menus only on erase" grep -Eq 'issabel-menuremove "%\{modname\}"' <<<"$SCRIPTS"
check "setup/db: rate.db description kept" grep -q '^\[rate\]' "$REPO/setup/db/db.info"
check "setup/db: rate.db install schema kept" test -f "$REPO/setup/db/install/rate/1_schema.sql"
refute "setup/installer.php removed (no steps left)" test -e "$REPO/setup/installer.php"

# --- spec: %files ---
refute "%files: does not claim /var/www/html/*" grep -Eq '^(%\{_localstatedir\}|/var)/www/html/\*' <<<"$FILES"
refute "%files: does not claim /var/www/html/modules/*" grep -Eq '^/var/www/html/modules/\*' <<<"$FILES"
refute "%files: does not claim /var/www/html/libs" grep -Eq '^/var/www/html/libs/?(\*)?$' <<<"$FILES"
refute "%files: does not claim every module_installer directory" \
    grep -Eq '^/usr/share/issabel/module_installer/\*' <<<"$FILES"
check "%files: root-owned by default" grep -Eq '^%defattr\(-, *root, *root' <<<"$FILES"
check "%files: owns its module_installer directory" \
    grep -Eq '^/usr/share/issabel/module_installer/%\{name\}-%\{version\}-%\{release\}$' <<<"$FILES"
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

# --- rpmspec parse (when rpm tools are installed) ---
if command -v rpmspec >/dev/null 2>&1; then
    check "rpmspec parses the spec" rpmspec -P "$SPEC"
else
    echo "SKIP: rpmspec not installed"
fi

# billing_report, billing_rates and dest_distribution read trunk.db of issabel-pbx
check "spec: Requires issabel-pbx (trunk.db)" grep -Eq '^Requires:[[:space:]]*issabel-pbx$' "$SPEC"

if [ "$fails" -gt 0 ]; then echo "FAILED: $fails"; exit 1; fi

# Every .lang file compiles: a parse error in one is a fatal error for every
# page of its module in that language (PHP 8 throws ParseError from include)
for f in $(find "$REPO/modules" -name '*.lang'); do
    check "lang compiles: ${f#$REPO/}" php -l "$f"
done

echo "ALL PASS"
