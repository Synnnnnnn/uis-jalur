#!/usr/bin/env bash
#
# Deploys one image tag. Installed on the server as /usr/local/sbin/elnpt-deploy (owned by
# root, in a root-owned folder), so the deploy user cannot change what it runs.
#
# GitHub Actions connects as "deploy" with a key that is locked to this script in
# ~deploy/.ssh/authorized_keys:
#
#   command="/usr/local/sbin/elnpt-deploy",no-port-forwarding,no-X11-forwarding,no-agent-forwarding,no-pty ssh-ed25519 AAAA... github-actions
#
# Whatever the client asks to run arrives in SSH_ORIGINAL_COMMAND; we accept only a
# 40-character git commit SHA and treat it as the image tag. Nothing else can be run.

set -euo pipefail

cd /opt/elnpt

tag="${SSH_ORIGINAL_COMMAND:-${1:-}}"

if [[ ! "${tag}" =~ ^[0-9a-f]{40}$ ]]; then
    echo "Refusing: expected a 40-character commit SHA, got '${tag}'." >&2
    exit 64
fi

previous="$(sed -n 's/^APP_TAG=//p' .env)"
echo "Deploying ${tag} (currently ${previous:-none})"

set_tag() { sed -i "s/^APP_TAG=.*/APP_TAG=$1/" .env; }

# Pull before touching .env: if the image can't be fetched (bad tag, registry login), the
# server is left exactly as it was. Compose prefers this variable over the one in .env.
APP_TAG="${tag}" docker compose pull --quiet app

set_tag "${tag}"

# --wait: only succeed once the new app container reports healthy (/up answers).
if ! docker compose up -d --wait --wait-timeout 240 app caddy; then
    echo "The new version did not become healthy. Rolling back to ${previous}." >&2
    docker compose logs --tail=80 app >&2 || true
    if [[ -n "${previous}" && "${previous}" != "initial" ]]; then
        set_tag "${previous}"
        docker compose up -d --wait --wait-timeout 240 app caddy || true
    fi
    echo "Note: database migrations from the failed version are NOT undone automatically." >&2
    exit 1
fi

echo "$(date -Is) ${tag}" >> deployments.log

# Keep a week of old images for manual rollback; remove older ones.
docker image prune --all --force --filter "until=168h" >/dev/null

echo "Deployed ${tag}."
