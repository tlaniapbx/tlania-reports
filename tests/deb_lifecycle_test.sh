#!/bin/bash
# Tlania PBX
# Open Source IP Telephony and Unified Communications
# https://github.com/tlaniapbx
# Based on Issabel 5
#
# Copyright (C) 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
#
# This program is free software; you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation; either version 2 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# SPDX-FileCopyrightText: 2026 Evert Daniel Romero Garrido <tlaniapbx@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
# shellcheck disable=SC2016,SC2034,SC2317  # check() evaluates its condition text later, in eval (variables are read there)
# Install, upgrade, remove, reinstall and purge of the tlania-reports .deb on a booted Debian 13
# system (systemd as PID 1, root, apt able to reach a Debian mirror): T15.4d Verify.
#
#   TLANIA_DEB_DIR=<dir with the .deb files> tests/deb_lifecycle_test.sh
#
# Destructive for the system it runs on: run it only in a throwaway container started from
# tlania/base:deb13-clean (listed in .github/ci/skip: the CI container has no systemd as PID 1).
# tlania-framework and tlania-config-helpers come from $TLANIA_DEB_DIR/siblings when they are
# not installed; tlania-pbx, when neither installed nor in $TLANIA_DEB_DIR, is replaced by an
# empty stand-in package built here (the module pass does not need it). Asserts, with a seeded
# billing rate:
# - install: the framework pass applies the module (menus, rate.db, record); the four shared
#   libraries are in /var/www/html/libs and owned by this package only;
# - upgrade (same .deb reinstalled, the upgrade code path) keeps the rate;
# - remove: menus and libraries gone, rate.db and the rate kept, record "removed";
# - reinstall: the pass updates (never installs over the kept rate.db), rate intact;
# - purge: rate.db and the record gone.
set -u
pass=0; fail=0
ok()  { pass=$((pass + 1)); echo "PASS: $*"; }
bad() { fail=$((fail + 1)); echo "FAIL: $*"; }
check() { if eval "$2" >/dev/null 2>&1; then ok "$1"; else bad "$1"; return 1; fi; }
finish() { echo "tests: pass=$pass fail=$fail"; [ "$fail" -eq 0 ]; exit $?; }

P=tlania-reports
[ "$(id -u)" = 0 ] || { bad "runs as root"; finish; }
[ -d /run/systemd/system ] || { bad "systemd is PID 1"; finish; }
D=${TLANIA_DEB_DIR:-}
[ -n "$D" ] || { bad "TLANIA_DEB_DIR names the directory of the built packages"; finish; }
deb=""
for f in "$D"/${P}_*_all.deb; do [ -f "$f" ] && deb=$f; done
[ -f "$deb" ] || { bad "built package $P in $D"; finish; }
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT
export DEBIAN_FRONTEND=noninteractive
DB=/var/www/db
REC=/var/lib/tlania/modules/$P.version
SLOG=/var/log/tlania/module-sync.log
LIBS="paloSantoCDR paloSantoTrunk paloSantoRate paloSantoQueue"
menus() { sqlite3 $DB/menu.db "select count(*) from menu where id in ('reports','cdrreport','billing','billing_rates')"; }
rate() { sqlite3 $DB/rate.db "select count(*) from rate where name='lifecycle-seed'"; }

# stand-ins for the Tlania packages this test does not exercise
stub() { # <package> <version>
    dpkg-query -W -f='${Status}' "$1" 2>/dev/null | grep -q 'ok installed' && return 0
    ls "$D/$1"_*.deb "$D/siblings/$1"_*.deb >/dev/null 2>&1 && return 0
    mkdir -p "$T/stub-$1/DEBIAN"
    printf 'Package: %s\nVersion: %s\nArchitecture: all\nMaintainer: test <test@localhost>\nDescription: stand-in for the lifecycle test of %s\n' \
        "$1" "$2" "$P" > "$T/stub-$1/DEBIAN/control"
    dpkg-deb --build "$T/stub-$1" "$T/$1_$2_all.deb" >/dev/null && echo "$T/$1_$2_all.deb"
}
extra=""
f=$(stub tlania-pbx 5.0.0.20) && extra="$extra $f"
sibs=""
for f in "$D"/siblings/tlania-config-helpers_*.deb "$D"/siblings/tlania-framework_*.deb "$D"/siblings/tlania-pbx_*.deb; do
    [ -f "$f" ] && sibs="$sibs $f"
done

# --- install ---
apt-get -qq update > "$T/update.log" 2>&1 || true
apt-get -y -q install $sibs $extra "$deb" > "$T/install.log" 2>&1; rc=$?
check "apt-get install resolves every dependency (rc=$rc)" '[ $rc = 0 ]'
[ $rc = 0 ] || { tail -20 "$T/install.log"; finish; }
check "$P installed" '[ "$(dpkg-query -W -f="\${db:Status-Status}" $P)" = installed ]'
check "module record = installed version" '[ "$(cat $REC)" = "$(dpkg-query -W -f="\${Version}" $P)" ]'
check "reports menus merged" '[ "$(menus)" = 4 ]'
check "rate.db created by the pass" '[ -s $DB/rate.db ]'
for lib in $LIBS; do
    check "libs/$lib.class.php owned by $P only" '[ "$(dpkg -S /var/www/html/libs/$lib.class.php)" = "$P: /var/www/html/libs/$lib.class.php" ]'
done
check "tlania-module-sync --check exits 0" 'tlania-module-sync --check'

# seeded user data: a billing rate
sqlite3 $DB/rate.db "insert into rate (name, prefix, rate, rate_offset, trunk) values ('lifecycle-seed', '5255', 0.5, 0, 'SIP/test')"
check "seed: rate row written" '[ "$(rate)" = 1 ]'

# --- upgrade: the same .deb again takes the upgrade path ($2 = installed version) ---
dpkg -i "$deb" > "$T/upgrade.log" 2>&1; rc=$?
check "upgrade succeeds (rc=$rc)" '[ $rc = 0 ]'
check "upgrade: rate kept" '[ "$(rate)" = 1 ]'
check "upgrade: menus still there" '[ "$(menus)" = 4 ]'

# --- remove ---
# tlania-menuremove needs the ACL tables of tlania-system (framework defect, guide 6.4)
if [ -z "$(sqlite3 $DB/acl.db "select name from sqlite_master where name='acl_user_profile'")" ]; then
    sqlite3 $DB/acl.db "CREATE TABLE IF NOT EXISTS acl_profile_properties (id_profile INTEGER NOT NULL,
        property VARCHAR(32) NOT NULL, value VARCHAR(256), PRIMARY KEY (id_profile, property));
        CREATE TABLE IF NOT EXISTS acl_user_profile (id_profile INTEGER NOT NULL, id_user INTEGER NOT NULL,
        id_resource INTEGER NOT NULL, profile VARCHAR(32) NOT NULL, PRIMARY KEY (id_profile));"
fi
dpkg -r $P > "$T/remove.log" 2>&1; rc=$?
check "remove succeeds (rc=$rc)" '[ $rc = 0 ]'
check "remove: reports menus gone" '[ "$(menus)" = 0 ]'
check "remove: shared libraries gone with the package" '[ ! -e /var/www/html/libs/paloSantoCDR.class.php ]'
check "remove: rate.db and the rate kept (D40)" '[ "$(rate)" = 1 ]'
check "remove: record kept as removed" '[ -e /var/lib/tlania/modules/$P.removed ]'

# --- reinstall after remove: update, never install over the kept database ---
n0=$(wc -l < $SLOG)
dpkg -i "$deb" > "$T/reinstall.log" 2>&1; rc=$?
check "reinstall succeeds (rc=$rc)" '[ $rc = 0 ]'
check "reinstall: the pass logs update for $P, never install" \
    'tail -n +$((n0 + 1)) $SLOG | grep "$P" | grep -q update && ! tail -n +$((n0 + 1)) $SLOG | grep "$P" | grep -qw install'
check "reinstall: menus back, rate intact" '[ "$(menus)" = 4 ] && [ "$(rate)" = 1 ]'

# --- purge ---
dpkg --purge $P > "$T/purge.log" 2>&1; rc=$?
check "purge succeeds (rc=$rc)" '[ $rc = 0 ]'
check "purge: rate.db dropped by the pass" '[ ! -e $DB/rate.db ]'
check "purge: module record gone" '[ ! -e $REC ] && [ ! -e /var/lib/tlania/modules/$P.purge ]'
check "purge: tlania-module-sync --check exits 0" 'tlania-module-sync --check'
finish
