# Client IP behind trusted ingress

The per-key IP allowlist checks the address of the client that sent the request. This page
defines how Channel Delivery derives that address, the trust contract every deployment that
uses allowlists must meet, and an optional, tested reference profile. The API key is always
required; the allowlist is a defence-in-depth layer.

## Trust contract

Channel Delivery is a standalone, reusable service. It does not require a particular proxy,
firewall, operating system, socket type or hosting stack. A deployment that uses IP allowlists
must meet this contract and chooses and qualifies the mechanism that enforces it:

1. **The direct peer is authoritative.** The address of the peer connected to the service
   (`REMOTE_ADDR`) is the client unless it is explicitly trusted ingress.
2. **Forwarded metadata is accepted only from exclusively controlled, explicitly trusted
   ingress.** `TRUSTED_PROXIES` lists exactly those addresses.
3. **Correct sanitization and chain semantics.** Trusted ingress writes `X-Forwarded-For`
   (replacing or appending); the service reads it from the right and ignores anything the
   client supplied. A multi-hop chain is supported when every hop is trusted and listed.
4. **No untrusted path can impersonate trusted ingress.** No untrusted process or host may be
   able to connect to the service from a trusted address. This is the deployment's
   responsibility (network isolation, operating-system connection rules, or another
   mechanism).
5. **Enforcement before admitting traffic and throughout the lifecycle:** at startup, after
   reloads and updates, and after reboots. If isolation is lost, the allowlist can no longer
   be relied on.

Supported: direct connections (`TRUSTED_PROXIES` empty), isolated proxied deployments, and
mixed direct and proxied access when point 4 holds.

## Service behaviour

- `TRUSTED_PROXIES` is unset or empty for direct connections, otherwise a comma-separated list
  of exact IP addresses (spaces around an address are allowed). Any other type or format
  (CIDR, hostnames, ports, empty entries such as `127.0.0.2,` or `,`) stops the service
  instead of being repaired or ignored.
- A request from trusted ingress without an independent client address (missing, empty or
  malformed `X-Forwarded-For`, or only trusted hops) is refused with
  `403 Client IP could not be determined`. It is never attributed to the ingress.
- Addresses are compared in canonical form (any IPv6 notation; `::ffff:a.b.c.d` equals
  `a.b.c.d`).
- Never add a trusted ingress address to an API key's allowlist.

## Optional reference profile: nginx and nftables on one host

A tested example of point 4 when nginx and the service share a host. It is not a requirement;
any mechanism that meets the contract is acceptable.

```nginx
location /api/ {
    proxy_pass http://127.0.0.1:8080;
    proxy_bind 127.0.0.2;                              # identification only (TRUSTED_PROXIES=127.0.0.2)
    proxy_set_header Host $host;
    proxy_set_header X-Forwarded-For $remote_addr;     # replace, do not append
}
```

```nft
# Only the nginx worker UID may connect to the API port, from any loopback source address.
table inet channel_delivery_backend {
    chain output {
        type filter hook output priority 0; policy accept;
        ip daddr 127.0.0.0/8 tcp dport 8080 meta skuid != "<nginx worker user>" reject with tcp reset
    }
}
```

Assumptions and limits of the profile:

- **UID exclusivity:** the nginx worker user (`ps -o user= -C nginx | sort -u`) runs no other
  code. Anything else running under that UID breaks the boundary.
- **Threat model:** unprivileged local processes. A privileged administrator can remove the
  rule and is out of scope; the profile does not claim resistance to root (root is refused only
  while the rule is in place).
- **Listener scope:** the service listens on loopback only and the rule covers `127.0.0.0/8`
  and the API port. A service listening on other addresses needs the rule extended or the
  listener restricted.
- **`proxy_bind` is identification only.** It separates proxied traffic from local clients; any
  process can use the same address when the rule is absent.
- **Startup, reload and persistence:** load the rule as its own table before the service
  starts, and keep it across reboots and firewall reloads (for example by a hosting panel).
  Check it at every start and reload (`nft list table inet channel_delivery_backend`).
- **Loss of the boundary:** without the rule, direct access works again. Treat it as a security
  fault: stop admitting requests or close the port until the rule is restored.
- **Authorization:** applying the rule to a real host is a firewall change that needs its own
  approval.

## Verification

Isolated checks in this repository (v1 enqueue endpoint, no worker and no SMTP, so accepted
jobs stay pending and nothing is sent):

- `tests/proxy-e2e/run-generic.sh`: generic real-proxy checks with nginx replacing and appending
  the header, a two-hop chain, forged and repeated headers, `X-Real-IP`, direct backend access
  and ingress without client identity.
- `tests/proxy-e2e/run-profile.sh`: reference-profile isolation evidence (needs Docker and
  `CAP_NET_ADMIN` for the test only). Without the rule a local process can borrow the ingress
  address and pass the allowlist (shown on purpose); with the rule the kernel refuses every
  direct connection from other users, from any loopback source; local clients work through
  nginx; removing the rule restores direct access.

On a staging deployment, prefer the refused cases, which are rejected before anything is
queued:

- From a host that is not on the key's allowlist: `403` with
  `IP not allowed: <that host's real address>`, never the ingress address.
- From that host with `X-Forwarded-For: <an allowlisted address>`: still `403` with its real
  address.
- Check the isolation mechanism chosen for point 4 (with the reference profile: a direct
  connection to the API port from a non-nginx user is refused by the kernel, and the rule is
  loaded).

Test an allowlisted client only on a staging service whose worker is stopped or whose
recipient is non-routable (`@example.invalid`), so no real email is sent.
