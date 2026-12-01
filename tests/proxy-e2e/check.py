#!/usr/bin/env python3
"""Client side of the 1.x proxy end-to-end check (v1 enqueue; accepted jobs stay pending). Run inside the e2e network with a fixed address.

Each case sends a v1 enqueue request (no worker, no SMTP: nothing is sent) and asserts the status and, for a 403, the
address the service attributed the request to. Exits non-zero on the first mismatch.
"""
import http.client
import json
import sys

ROLE = sys.argv[1]
REPLACE, APPEND, EDGE, APP = ('172.31.250.10', 80), ('172.31.250.11', 80), ('172.31.250.12', 80), ('172.31.250.20', 8080)
ALLOWED, OTHER = '172.31.250.30', '172.31.250.31'
BODY = b'{"entity_type":"user","entity_id":"e2e","recipient":"e2e@example.invalid","template_key":"welcome","language":"en","sender_type":1,"context":{"user_name":"E2E","activation_link":"https://example.invalid/activate"}}'  # 1.x v1 enqueue; no worker or SMTP runs in the check


def call(target, key, headers=(), path='/api/v1/email/enqueue'):
    connection = http.client.HTTPConnection(*target, timeout=10)
    connection.putrequest('POST', path)
    connection.putheader('X-Api-Key', key)
    connection.putheader('Content-Type', 'application/json')
    connection.putheader('Content-Length', str(len(BODY)))
    for name, value in headers:  # repeated names are sent as separate header lines
        connection.putheader(name, value)
    connection.endheaders(BODY)
    response = connection.getresponse()
    return response.status, response.read().decode()


def expect(name, result, status, contains=None):
    code, body = result
    ok = code == status and (contains is None or contains in body)
    print(f"[{ROLE}] {'PASS' if ok else 'FAIL'} {name}: {code} {body[:120]}", flush=True)
    if not ok:
        sys.exit(1)


if ROLE == 'allowed':
    expect('allowed client via replacing proxy', call(REPLACE, 'e2e-client-key'), 202, '"queued"')
    expect('allowed client via appending proxy', call(APPEND, 'e2e-client-key'), 202, '"queued"')
    expect('allowed client via a two-proxy chain', call(EDGE, 'e2e-client-key'), 202, '"queued"')
    expect('proxy address key never matches a proxied client', call(REPLACE, 'e2e-proxy-key'), 403, f'IP not allowed: {ALLOWED}')
elif ROLE == 'other':
    spoof = [('X-Forwarded-For', ALLOWED)]
    expect('spoofed header via replacing proxy', call(REPLACE, 'e2e-client-key', spoof), 403, f'IP not allowed: {OTHER}')
    expect('spoofed header via appending proxy', call(APPEND, 'e2e-client-key', spoof), 403, f'IP not allowed: {OTHER}')
    expect('several spoofed header lines via appending proxy',
           call(APPEND, 'e2e-client-key', [('X-Forwarded-For', ALLOWED), ('X-Forwarded-For', f'{ALLOWED}, 172.31.250.10')]),
           403, f'IP not allowed: {OTHER}')
    expect('spoofed X-Real-IP is ignored', call(REPLACE, 'e2e-client-key', [('X-Real-IP', ALLOWED)]), 403, f'IP not allowed: {OTHER}')
    expect('direct to the backend with a spoofed header', call(APP, 'e2e-client-key', spoof), 403, f'IP not allowed: {OTHER}')
    expect('spoofed header via a two-proxy chain', call(EDGE, 'e2e-client-key', spoof), 403, f'IP not allowed: {OTHER}')
    expect('proxy-address key via a two-proxy chain', call(EDGE, 'e2e-proxy-key'), 403, f'IP not allowed: {OTHER}')
    expect('trusted proxy without client identity fails closed',
           call(REPLACE, 'e2e-proxy-key', path='/no-client-identity/api/v1/email/enqueue'), 403, 'Client IP could not be determined')
    expect('trusted proxy without client identity, client key', call(REPLACE, 'e2e-client-key', path='/no-client-identity/api/v1/email/enqueue'),
           403, 'Client IP could not be determined')
else:
    sys.exit(f'unknown role {ROLE}')
print(f'[{ROLE}] all cases passed', flush=True)
