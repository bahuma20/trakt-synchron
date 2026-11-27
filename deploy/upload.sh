#!/usr/bin/env bash
set -euo pipefail

: "${DEPLOY_HOST:?Missing DEPLOY_HOST}"
: "${DEPLOY_USER:?Missing DEPLOY_USER}"
: "${DEPLOY_ROOT:?Missing DEPLOY_ROOT}"
: "${DEPLOY_SSH_KEY:?Missing DEPLOY_SSH_KEY}"
: "${DEPLOY_KNOWN_HOSTS:?Missing DEPLOY_KNOWN_HOSTS}"
DEPLOY_PORT="${DEPLOY_PORT:-22}"
DEPLOY_PHP="${DEPLOY_PHP:-php8.4}"
DEPLOY_ROOT="${DEPLOY_ROOT%/}"
[[ "$DEPLOY_HOST" =~ ^[a-zA-Z0-9.-]+$ && "$DEPLOY_USER" =~ ^[a-zA-Z0-9_.-]+$ && "$DEPLOY_PORT" =~ ^[0-9]+$ ]]
[[ "$DEPLOY_ROOT" =~ ^/[a-zA-Z0-9/_.-]+$ ]]
[[ "$DEPLOY_PHP" =~ ^[a-zA-Z0-9/_+.-]+$ ]]

ssh_dir="$(mktemp -d)"
trap 'rm -rf -- "$ssh_dir"' EXIT
printf '%s\n' "$DEPLOY_SSH_KEY" > "$ssh_dir/key"
printf '%s\n' "$DEPLOY_KNOWN_HOSTS" > "$ssh_dir/known_hosts"
chmod 600 "$ssh_dir/key" "$ssh_dir/known_hosts"
unset DEPLOY_SSH_KEY DEPLOY_KNOWN_HOSTS
ssh_options=(-i "$ssh_dir/key" -p "$DEPLOY_PORT" -o BatchMode=yes -o IdentitiesOnly=yes -o StrictHostKeyChecking=yes -o "UserKnownHostsFile=$ssh_dir/known_hosts")
target="$DEPLOY_USER@$DEPLOY_HOST"
ssh "${ssh_options[@]}" "$target" "mkdir -p '$DEPLOY_ROOT'"
rsync -az --exclude-from=deploy/rsync-excludes.txt \
  -e "ssh -i $ssh_dir/key -p $DEPLOY_PORT -o BatchMode=yes -o IdentitiesOnly=yes -o StrictHostKeyChecking=yes -o UserKnownHostsFile=$ssh_dir/known_hosts" \
  ./ "$target:$DEPLOY_ROOT/"
ssh "${ssh_options[@]}" "$target" "cd '$DEPLOY_ROOT' && bash -s -- '$DEPLOY_PHP'" < deploy/post-deploy.sh
