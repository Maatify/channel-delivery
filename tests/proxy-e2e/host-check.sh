#!/usr/bin/env bash
# Runs inside the "host" container (root, CAP_NET_ADMIN). Starts the service as user svc on
# 127.0.0.1:8080 with TRUSTED_PROXIES=127.0.0.2, nginx in front (proxy_bind 127.0.0.2), then:
#  1. without the nftables rule, any local process can borrow 127.0.0.2 and pass the
#     allowlist with a forged X-Forwarded-For: proxy_bind alone is not a boundary;
#  2. with the rule, only the nginx worker user (www-data) can connect to the backend port,
#     from any source address: other users, root included, are refused by the kernel;
#  3. local clients still work through nginx and appear as 127.0.0.1.
# Reference profile evidence only (tests/proxy-e2e/run-profile.sh). Root is refused
# only while the rule exists; a privileged administrator is outside the threat model.
set -euo pipefail
cd /work
export TRUSTED_PROXIES=127.0.0.2
runuser -u svc --preserve-environment -- php -S 127.0.0.1:8080 -t public public/index.php >/tmp/php.log 2>&1 &
nginx -c /work/tests/proxy-e2e/nginx-host.conf
for _ in $(seq 1 100); do
  if php -r 'exit(@file_get_contents("http://127.0.0.1:80/health") === false ? 1 : 0);'; then break; fi
  sleep 0.2
done

echo "--- without the boundary rule"
runuser -u localuser -- python3 tests/proxy-e2e/check-host.py before-rule

echo "--- with the boundary rule"
nft -f - <<'NFT'
table inet channel_delivery_backend {
    chain output {
        type filter hook output priority 0; policy accept;
        ip daddr 127.0.0.0/8 tcp dport 8080 meta skuid != "www-data" reject with tcp reset
    }
}
NFT
nft list table inet channel_delivery_backend
runuser -u localuser -- python3 tests/proxy-e2e/check-host.py after-rule
python3 tests/proxy-e2e/check-host.py after-rule-root
echo "--- loss of the boundary is detectable"
nft delete table inet channel_delivery_backend
if nft list table inet channel_delivery_backend >/dev/null 2>&1; then echo "rule still present"; exit 1; fi
runuser -u localuser -- python3 tests/proxy-e2e/check-host.py rule-lost
echo "Host boundary check passed."
