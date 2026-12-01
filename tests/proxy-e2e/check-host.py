#!/usr/bin/env python3
"""Local-client side of the host boundary check (see host-check.sh)."""
import http.client
import sys

STAGE = sys.argv[1]
BODY = b'{"entity_type":"user","entity_id":"e2e","recipient":"e2e@example.invalid","template_key":"welcome","language":"en","sender_type":1,"context":{"user_name":"E2E","activation_link":"https://example.invalid/activate"}}'  # 1.x v1 enqueue; no worker or SMTP runs in the check


def call(port, key='e2e-local-key', headers=(), source=None):
    connection = http.client.HTTPConnection('127.0.0.1', port, timeout=5, source_address=(source, 0) if source else None)
    connection.putrequest('POST', '/api/v1/email/enqueue')
    connection.putheader('X-Api-Key', key)
    connection.putheader('Content-Type', 'application/json')
    connection.putheader('Content-Length', str(len(BODY)))
    for name, value in headers:
        connection.putheader(name, value)
    connection.endheaders(BODY)
    response = connection.getresponse()
    return response.status, response.read().decode()


def expect(name, run, status=None, contains=None, refused=False):
    try:
        code, body = run()
        ok = not refused and code == status and (contains is None or contains in body)
        shown = f'{code} {body[:100]}'
    except (ConnectionRefusedError, ConnectionResetError) as error:
        ok, shown = refused, f'connection refused by the kernel ({type(error).__name__})'
    print(f"[{STAGE}] {'PASS' if ok else 'FAIL'} {name}: {shown}", flush=True)
    if not ok:
        sys.exit(1)


REMOTE_CLIENT = '172.31.250.30'  # allowlisted for e2e-client-key only
spoof = [('X-Forwarded-For', REMOTE_CLIENT)]
if STAGE == 'before-rule':
    # The gap the rule closes: a local process borrows the proxy's source address and
    # passes as an allowlisted remote client. proxy_bind alone does not prevent this.
    expect('WITHOUT the rule a borrowed 127.0.0.2 passes the allowlist (gap shown)',
           lambda: call(8080, key='e2e-client-key', source='127.0.0.2', headers=spoof), 202, '"queued"')
    expect('without the rule the backend is reachable directly', lambda: call(8080), 202, '"queued"')
elif STAGE == 'rule-lost':
    # Loss of the boundary (rule removed, not loaded after reboot or reload): direct access
    # works again. Deployments must verify the rule at startup and after every reload.
    expect('without the rule the backend is reachable again', lambda: call(8080, key='e2e-proxy-key'), 403, 'IP not allowed: 127.0.0.1')
elif STAGE in ('after-rule', 'after-rule-root'):
    expect('local client through nginx', lambda: call(80), 202, '"queued"')
    expect('local client through nginx cannot claim another address', lambda: call(80, key='e2e-client-key', headers=spoof), 403, 'IP not allowed: 127.0.0.1')
    expect('borrowed 127.0.0.2 is refused by the kernel', lambda: call(8080, key='e2e-client-key', source='127.0.0.2', headers=spoof), refused=True)
    expect('direct to the backend is refused by the kernel', lambda: call(8080, headers=spoof), refused=True)
    expect('direct from another loopback source is refused', lambda: call(8080, source='127.0.0.3'), refused=True)
else:
    sys.exit(f'unknown stage {STAGE}')
print(f'[{STAGE}] all cases passed', flush=True)
