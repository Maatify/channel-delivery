#!/usr/bin/env bash
# OPTIONAL REFERENCE PROFILE: nginx + nftables on one host (docs/how-to/reverse-proxy.md). Not a service
# prerequisite. Proves, in one container with real nginx, the service as its own user and
# real nftables (CAP_NET_ADMIN, Docker only for this evidence), that:
#   - without the profile's rule a local process can borrow the trusted ingress address
#     and pass the allowlist (the gap is shown on purpose);
#   - with the rule only the nginx worker UID can connect to the backend port, from any
#     loopback source; other users are refused by the kernel; local clients work through
#     nginx.
# Threat model: unprivileged local processes. A privileged administrator (root) can remove
# the rule and is out of scope; root is refused only while the rule is in place.
# v1 enqueue endpoint with no worker and no SMTP: accepted jobs stay pending. Removes everything it created on exit.
set -euo pipefail
cd "$(dirname "$0")/../.."

# shellcheck source=tests/proxy-e2e/images.env
source tests/proxy-e2e/images.env
PHP_IMAGE="$PHP_IMAGE_8_2"
DB_PINNED="$DB_IMAGE_MYSQL_9_2"
export PHP_IMAGE DB_PINNED REDIS_IMAGE COMPOSER_IMAGE EXTENSION_INSTALLER_IMAGE NGINX_IMAGE
export CI_IMAGE_TAG="php8.2"

project="cd-proxy-profile-$$"
compose=(docker compose --project-name "$project" --env-file tests/proxy-e2e/images.env -f tests/proxy-e2e/compose.yaml --profile nginx-nftables-profile)
cleanup() { "${compose[@]}" down --volumes --remove-orphans >/dev/null 2>&1 || true; }
trap cleanup EXIT

docker build --pull --quiet -t "channel-delivery-proxy-e2e:$CI_IMAGE_TAG" \
  --build-arg PHP_IMAGE="$PHP_IMAGE" --build-arg COMPOSER_IMAGE="$COMPOSER_IMAGE" \
  --build-arg EXTENSION_INSTALLER_IMAGE="$EXTENSION_INSTALLER_IMAGE" -f tests/proxy-e2e/php.Dockerfile tests/proxy-e2e >/dev/null
docker build --quiet -t "channel-delivery-proxy-e2e-host:$CI_IMAGE_TAG" \
  --build-arg BASE_IMAGE="channel-delivery-proxy-e2e:$CI_IMAGE_TAG" -f tests/proxy-e2e/host.Dockerfile tests/proxy-e2e >/dev/null

# The app service prepares dependencies, schema and API keys used by the host container.
"${compose[@]}" up --detach --wait app
"${compose[@]}" run --rm --no-deps host

rows=$("${compose[@]}" exec -T db mysql -uroot -proot -N -e "SELECT COUNT(*) FROM channel_delivery_e2e_test.cd_email_queue WHERE status = 'pending' AND attempts = 0" 2>/dev/null)
queued=$("${compose[@]}" exec -T db mysql -uroot -proot -N -e "SELECT COUNT(*) FROM channel_delivery_e2e_test.cd_email_queue WHERE status <> 'pending' OR attempts <> 0" 2>/dev/null)
# before the rule: the shown gap and a direct call (2); after: through nginx as localuser and as root (2)
echo "accepted jobs still pending (no worker, no SMTP): $rows (expected 4); jobs processed or sent: $queued (expected 0)"
[[ "$rows" == "4" && "$queued" == "0" ]]
echo "Reference profile (nginx + nftables) isolation checks passed."
