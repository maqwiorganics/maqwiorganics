#!/usr/bin/env python3
"""Capture Maqwi zone routing evidence using only Cloudflare GET requests."""
import getpass
import json
import os
import sys
from urllib.error import HTTPError
from urllib.parse import urlencode
from urllib.request import HTTPRedirectHandler, Request, build_opener

ZONE = 'maqwiorganics.com'
API = 'https://api.cloudflare.com/client/v4'


class NoRedirect(HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def inspect(token):
    opener = build_opener(NoRedirect)

    def read(path):
        request = Request(f'{API}{path}', headers={'Authorization': f'Bearer {token}'}, method='GET')
        try:
            with opener.open(request, timeout=15) as response:
                data = json.load(response)
        except HTTPError as exc:
            return {'http_status': exc.code}
        if not data.get('success'):
            return {'cloudflare_error_codes': [x.get('code') for x in data.get('errors', [])]}
        return {'result': data['result']}

    zones = read('/zones?' + urlencode({'name': ZONE, 'status': 'active'}))
    matches = [zone for zone in zones.get('result', []) if zone.get('name') == ZONE]
    if len(matches) != 1:
        raise SystemExit(f'Maqwi active zone unavailable with this token ({zones.get("http_status", "no unique match")})')
    path = '/zones/' + matches[0]['id']
    result = {'zone': ZONE, 'ssl': read(path + '/settings/ssl'),
              'authenticated_origin_pulls': read(path + '/origin_tls_client_auth/settings'),
              'origin_rules': read(path + '/rulesets/phases/http_request_origin/entrypoint'),
              'worker_routes': read(path + '/workers/routes')}
    for host in (ZONE, 'www.' + ZONE):
        records = read(path + '/dns_records?' + urlencode({'name': host, 'per_page': '100'}))
        if 'result' in records:
            records = {'result': [
                {k: row[k] for k in ('type','name','content','proxied','ttl')}
                for row in records['result'] if row['type'] in ('A','AAAA','CNAME')
            ]}
        result[host] = records
    return result


if __name__ == '__main__':
    token = os.environ.get('CLOUDFLARE_API_TOKEN')
    if not token and sys.stdin.isatty():
        token = getpass.getpass('Maqwi read-only Cloudflare token: ')
    if not token:
        raise SystemExit('Read-only Cloudflare authentication is required.')
    print(json.dumps(inspect(token), indent=2, sort_keys=True))
