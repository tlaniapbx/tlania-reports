#!/bin/bash
# shellcheck disable=SC2016,SC2034,SC2317  # check() evaluates its condition text (and the variables and functions it names) later, in eval
# Built .deb of tlania-reports (R2-R5, R7, R9; T15.4d): control fields, contents, modes and
# maintainer scripts read with dpkg-deb from the package itself (no spec parsing), then the
# static checks of the module sources.
# Packages: $TLANIA_DEB_DIR (exported by .github/ci/deb13.sh). Fails, never skips, when unset.
# The four shared libraries must be shipped by this package only: every other .deb found in
# $TLANIA_DEB_DIR and $TLANIA_DEB_DIR/siblings is checked not to ship the same paths.
#   TLANIA_DEB_DIR=<dir with the .deb> bash tests/r1_packaging_test.sh
set -u
top=$(cd "$(dirname "$0")/.." && pwd)
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2" >/dev/null 2>&1; then ok "$1"; else bad "$1"; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

P=tlania-reports
LIBS="paloSantoCDR paloSantoTrunk paloSantoRate paloSantoQueue"
[ -n "${TLANIA_DEB_DIR:-}" ] || { bad "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
ver=$(dpkg-parsechangelog -l "$top/debian/changelog" -S Version 2>/dev/null)
deb=$TLANIA_DEB_DIR/${P}_${ver}_all.deb
[ -f "$deb" ] || { bad "built package $(basename "$deb") in $TLANIA_DEB_DIR"; finish; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
dpkg-deb -c "$deb" | awk '{ print $1, $2, $6 }' | sed 's| \./| /|' > "$T/list"
dpkg-deb -e "$deb" "$T/ctl"
dpkg-deb -x "$deb" "$T/root"
has()   { awk '{ print $3 }' "$T/list" | grep -qx "$1"; }
mode()  { awk -v p="$1" '$3 == p { print $1 }' "$T/list"; }
field() { dpkg-deb -f "$deb" "$1"; }
inst=/usr/share/tlania/module_installer/$P

# --- control fields (D24, R1-R3) ---
check "version continues the RPM line (5.0.0-13 -> 5.0.0.14 or later)" 'dpkg --compare-versions "$ver" ge 5.0.0.14'
check "changelog distribution trixie" '[ "$(dpkg-parsechangelog -l "$top/debian/changelog" -S Distribution)" = trixie ]'
check "source format 3.0 (native)" '[ "$(cat "$top/debian/source/format")" = "3.0 (native)" ]'
check "Architecture: all" '[ "$(field Architecture)" = all ]'
check "Section: web" '[ "$(field Section)" = web ]'
dep=$(field Depends)
for p in tlania-framework tlania-config-helpers tlania-pbx php8.4-mysql php8.4-sqlite3; do
    check "Depends names $p" 'tr "," "\n" <<< "$dep" | grep -qE "^ *$p( |\$)"'
done
check "Depends: tlania-pbx (>= 5.0.0.20) (billing reads trunk.db)" 'grep -q "tlania-pbx (>= 5.0.0.20)" <<< "$dep"'
check "Recommends php8.4-soap (cdrreport SOAP endpoint)" '[ "$(field Recommends)" = php8.4-soap ]'
check "no jpgraph or liberation fonts (charts drawn in the browser)" '! { field Depends; field Recommends; } | grep -qiE "jpgraph|liberation"'
check "R3: no Provides/Replaces/Breaks/Conflicts" '[ -z "$(for f in Provides Replaces Breaks Conflicts; do field $f; done)" ]'
check "R3: no relation names issabel or elastix" '! { field Depends; field Recommends; field Suggests; } | grep -qiE "issabel|elastix"'

# --- contents (R5, R7, R9, D25) ---
n_dir=$(find "$top/modules" -mindepth 1 -maxdepth 1 -type d | wc -l)
n_deb=$(awk '{print $3}' "$T/list" | sed -n 's|^/var/www/html/modules/\([^/]*\)/$|\1|p' | sort -u | wc -l)
check "ships exactly the modules of this repository ($n_dir, .deb: $n_deb)" '[ "$n_dir" = "$n_deb" ]'
for d in "$top"/modules/*/; do
    m=$(basename "$d")
    check "ships module $m" 'has /var/www/html/modules/$m/'
done
for lib in $LIBS; do
    check "ships libs/$lib.class.php 0644" '[ "$(mode /var/www/html/libs/$lib.class.php)" = -rw-r--r-- ]'
done
check "ships no other file in /var/www/html/libs" \
    '[ "$(awk "{print \$3}" "$T/list" | grep -c "^/var/www/html/libs/.")" = 4 ]'
# no other built package (siblings included) ships the same library paths
for o in "$TLANIA_DEB_DIR"/*.deb "$TLANIA_DEB_DIR"/siblings/*.deb; do
    [ -f "$o" ] || continue
    case $o in */"${P}"_*) continue ;; esac
    check "$(basename "$o") ships none of the four libraries" \
        '! dpkg-deb -c "$o" | grep -qE "/var/www/html/libs/(paloSantoCDR|paloSantoTrunk|paloSantoRate|paloSantoQueue)\.class\.php"'
done
check "installer directory without version: menu.xml, module.conf, setup/db/db.info" \
    'has "$inst/menu.xml" && has "$inst/module.conf" && has "$inst/setup/db/db.info" && has "$inst/setup/db/install/rate/1_schema.sql"'
check "no installer.php shipped (installer=none)" '! awk "{print \$3}" "$T/list" | grep -q "installer\.php$"'
mc=$T/root$inst/module.conf
check "module.conf: menu_remove=reports" 'grep -qx "menu_remove=reports" "$mc"'
check "module.conf: db=setup/db, installer=none" 'grep -qx "db=setup/db" "$mc" && grep -qx "installer=none" "$mc"'
check "R9: nothing under /usr/local, /tftpboot or /etc/init.d" '! awk "{print \$3}" "$T/list" | grep -qE "^/(usr/local|tftpboot|etc/init\.d)(/|$)"'
check "every file root:root in the archive (R7)" '! awk "\$2 != \"root/root\"" "$T/list" | grep -q .'
check "no world-writable file" '! awk "\$1 ~ /^-.......w/" "$T/list" | grep -q .'
check "no executable file (modules, libraries and installer data are data)" '! awk "\$1 ~ /^-..x/" "$T/list" | grep -q .'
check "no conffile" '[ ! -s "$T/ctl/conffiles" ]'
check "copyright: DEP-5 with every component of THIRD_PARTY.md" \
    'c=$T/root/usr/share/doc/$P/copyright; grep -q "^Format: https://www.debian.org/doc/packaging-manuals/copyright-format/1.0/" $c && for f in 3_datatables.min.js 1_pdfmake.min.js 2_vfs_fonts.js 4_jquery.mark.min.js 5_datatables.mark.js 8_jspdf.min.js 1moment.min.js channelusage/themes/default/vendor graphic_report/themes/default/vendor; do grep -q "$f" $c || exit 1; done'

# --- maintainer scripts (R4, R5) ---
check "no preinst" '[ ! -e "$T/ctl/preinst" ]'
for s in postinst prerm postrm; do
    [ -f "$T/ctl/$s" ] || continue
    check "$s: shellcheck -s sh clean" 'shellcheck -s sh "$T/ctl/$s"'
    check "$s: never runs the menu/DB tools (R5)" '! grep -qE "tlania-(menumerge|menuremove|dbprocess)|installer\.php" "$T/ctl/$s"'
done
check "postrm handles every case of \$1 (R4)" \
    'grep -q "remove|upgrade|failed-upgrade|abort-install|abort-upgrade|disappear)" "$T/ctl/postrm"'
check "postrm purge files the purge request and activates the trigger" \
    'grep -q "$P.purge" "$T/ctl/postrm" && grep -q "dpkg-trigger --no-await /usr/share/tlania/module_installer" "$T/ctl/postrm"'
check "postrm never touches MariaDB (the CDR belong to tlaniapbx)" '! grep -qE "mysql|mariadb" "$T/ctl/postrm"'

# --- sources ---
check "setup/db: rate.db description kept" 'grep -q "^\[rate\]" "$top/setup/db/db.info"'
check "setup/installer.php removed (no steps left)" '[ ! -e "$top/setup/installer.php" ]'
check "menu.xml: well-formed" 'php -r "exit(simplexml_load_file(\$argv[1]) === false ? 1 : 0);" "$top/menu.xml"'
# every .lang compiles: a syntax error in one is a fatal for every page of its module in that
# language (PHP 8 throws ParseError from include)
while IFS= read -r f; do
    check "lang compiles: ${f#"$top"/}" 'php -l "$f"'
done < <(find "$top/modules" -name '*.lang' | sort)
finish
