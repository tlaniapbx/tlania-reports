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
# shellcheck disable=SC2016,SC2034,SC2317  # check() evalúa el texto de su condición más adelante, con eval (ahí se leen las variables)
# Instalación, actualización, eliminación, reinstalación y purge del .deb de tlania-reports en un sistema Debian 13
# arrancado (systemd como PID 1, root, apt con acceso a un espejo de Debian).
#
#   TLANIA_DEB_DIR=<directorio con los archivos .deb> tests/deb_lifecycle_test.sh
#
# Destructiva para el sistema donde se ejecuta: ejecútela solo en un contenedor desechable iniciado desde
# tlania/base:deb13-clean (listada en .github/ci/skip: el contenedor de CI no tiene systemd como PID 1).
# tlania-framework y tlania-config-helpers se toman de $TLANIA_DEB_DIR/siblings cuando no
# están instalados; tlania-pbx, cuando no está instalado ni en $TLANIA_DEB_DIR, se reemplaza por un
# paquete vacío construido aquí (el paso del módulo no lo necesita). Comprueba, con una tarifa de
# facturación sembrada:
# - install: el paso del framework aplica el módulo (menús, rate.db, registro); las cuatro bibliotecas compartidas
#   están en /var/www/html/libs y pertenecen solo a este paquete;
# - upgrade (el mismo .deb reinstalado, la ruta de código de actualización) conserva la tarifa;
# - remove: los menús y las bibliotecas desaparecen, rate.db y la tarifa se conservan, el registro queda "removed";
# - reinstall: el paso actualiza (nunca instala sobre el rate.db conservado), la tarifa queda intacta;
# - purge: rate.db y el registro desaparecen.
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

# sustitutos de los paquetes de Tlania que esta prueba no ejercita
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

# datos de usuario sembrados: una tarifa de facturación
sqlite3 $DB/rate.db "insert into rate (name, prefix, rate, rate_offset, trunk) values ('lifecycle-seed', '5255', 0.5, 0, 'SIP/test')"
check "seed: rate row written" '[ "$(rate)" = 1 ]'

# --- upgrade: el mismo .deb de nuevo toma la ruta de actualización ($2 = versión instalada) ---
dpkg -i "$deb" > "$T/upgrade.log" 2>&1; rc=$?
check "upgrade succeeds (rc=$rc)" '[ $rc = 0 ]'
check "upgrade: rate kept" '[ "$(rate)" = 1 ]'
check "upgrade: menus still there" '[ "$(menus)" = 4 ]'

# --- remove ---
# tlania-menuremove necesita las tablas de ACL de tlania-system (defecto del framework)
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

# --- reinstalación tras remove: actualiza, nunca instala sobre la base de datos conservada ---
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
