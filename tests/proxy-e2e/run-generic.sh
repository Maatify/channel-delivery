#!/usr/bin/env bash
# Generic real-proxy checks of client-IP derivation (tests/proxy-e2e/compose.yaml):
# nginx replacing and appending X-Forwarded-For, a two-hop chain, forged and repeated
# headers, direct backend access and ingress without client identity. These hold for any
# deployment that keeps its trusted ingress exclusive. Isolated network, v1 enqueue
# endpoint with no worker and no SMTP: accepted jobs stay pending. Removes every container, network and volume on exit.
# OS-level isolation is a separate, optional reference-profile gate:
# tests/proxy-e2e/run-profile.sh.
set -euo pipefail
cd "$(dirname "$0")/../.."

# shellcheck source=tests/proxy-e2e/images.env
source tests/proxy-e2e/images.env
PHP_IMAGE="$PHP_IMAGE_8_2"
DB_PINNED="$DB_IMAGE_MYSQL_9_2"
export PHP_IMAGE DB_PINNED REDIS_IMAGE COMPOSER_IMAGE EXTENSION_INSTALLER_IMAGE NGINX_IMAGE
export CI_IMAGE_TAG="php8.2"

project="cd-proxy-e2e-$$"
compose=(docker compose --project-name "$project" --env-file tests/proxy-e2e/images.env -f tests/proxy-e2e/compose.yaml)
cleanup() { "${compose[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || true; }
trap cleanup EXIT

# PHP image with the service's extensions, built from the pins in tests/proxy-e2e/images.env.
docker build --pull --quiet -t "channel-delivery-proxy-e2e:$CI_IMAGE_TAG" \
  --build-arg PHP_IMAGE="$PHP_IMAGE" --build-arg COMPOSER_IMAGE="$COMPOSER_IMAGE" \
  --build-arg EXTENSION_INSTALLER_IMAGE="$EXTENSION_INSTALLER_IMAGE" -f tests/proxy-e2e/php.Dockerfile tests/proxy-e2e >/dev/null

"${compose[@]}" up --detach --wait proxy-replace proxy-append proxy-edge
"${compose[@]}" run --rm --no-deps client-allowed
"${compose[@]}" run --rm --no-deps client-other

rows=$("${compose[@]}" exec -T db mysql -uroot -proot -N -e "SELECT COUNT(*) FROM channel_delivery_e2e_test.cd_email_queue WHERE status = 'pending' AND attempts = 0" 2>/dev/null)
queued=$("${compose[@]}" exec -T db mysql -uroot -proot -N -e "SELECT COUNT(*) FROM channel_delivery_e2e_test.cd_email_queue WHERE status <> 'pending' OR attempts <> 0" 2>/dev/null)
# allowed client: replace, append, two-hop chain
echo "accepted jobs still pending (no worker, no SMTP): $rows (expected 3); jobs processed or sent: $queued (expected 0)"
[[ "$rows" == "3" && "$queued" == "0" ]]
echo "Generic proxy checks passed."
