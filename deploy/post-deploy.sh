#!/usr/bin/env bash
set -euo pipefail
export APP_ENV=prod APP_DEBUG=0
php_bin="${1:-${DEPLOY_PHP:-php8.4}}"

if ! command -v "$php_bin" >/dev/null 2>&1; then
  printf 'PHP CLI nicht gefunden: %s. GitHub-Variable DEPLOY_PHP auf den PHP-8.4-Pfad des Servers setzen.\n' "$php_bin" >&2
  exit 1
fi
"$php_bin" -r 'if (PHP_VERSION_ID < 80401) { fwrite(STDERR, "PHP CLI >= 8.4.1 erforderlich; verwendet wird ".PHP_VERSION.". Bitte DEPLOY_PHP korrigieren.\n"); exit(1); } printf("Server PHP CLI: %s\n", PHP_VERSION);'

"$php_bin" bin/console app:setup --no-interaction
"$php_bin" bin/console cache:clear --no-warmup --env=prod --no-debug --no-interaction
"$php_bin" bin/console cache:warmup --env=prod --no-debug --no-interaction
"$php_bin" bin/console cache:pool:prune --no-interaction

# Add further server-side commands here as needed.
