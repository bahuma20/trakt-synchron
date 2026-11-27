#!/usr/bin/env bash
set -euo pipefail
export APP_ENV=prod APP_DEBUG=0

php bin/console app:setup --no-interaction
php bin/console cache:clear --no-warmup --env=prod --no-debug --no-interaction
php bin/console cache:warmup --env=prod --no-debug --no-interaction
php bin/console cache:pool:prune --no-interaction

# Add further server-side commands here as needed.
