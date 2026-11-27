#!/usr/bin/env sh
set -eu
installer="$(mktemp)"
trap 'rm -f "$installer"' EXIT
curl -fsSL https://getcomposer.org/installer -o "$installer"
expected="$(curl -fsSL https://composer.github.io/installer.sig)"
actual="$(php -r 'echo hash_file("sha384", $argv[1]);' "$installer")"
test "$actual" = "$expected"
php "$installer" --install-dir=/usr/local/bin --filename=composer
