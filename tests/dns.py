"""Pretended DNS providers for the tests, written after their public documentation. One store, seven faces, and a name server on port 53.

    python dns.py <cert.pem> <key.pem>

TLS on 443, told apart by the name that was asked for: api.cloudflare.com, desec.io, api.hetzner.cloud, api.digitalocean.com,
api.porkbun.com, eu.api.ovh.com, api.bunny.net. Plain HTTP on 8081: PowerDNS and /control for the tests.
Keys: good-key-1234 may do all, read-key-1234 only read, else-key-1234 sees no zone, all others are wrong.
"""
import hashlib, json, re, socket, ssl, struct, sys, threading, time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, unquote, urlsplit

ZONES = {'games.test': 'a' * 32, 'example-two.test': 'b' * 32, 'example.com': 'c' * 32, 'example.net': 'd' * 32}
START = [('A', 'games.test', '198.51.100.7', 300, ''), ('A', 'www.games.test', '198.51.100.7', 300, ''), ('MX', 'games.test', '10 mail.games.test', 300, ''), ('TXT', 'verify.games.test', '"hello"', 300, ''), ('SRV', '_minecraft._tcp.oldies.games.test', '0 5 25570 games.test', 300, '')]
lock = threading.RLock()
records, log = {}, []
mode = {}
number = [1000]


def add(kind, host, content, ttl, note):
    number[0] += 1
    key = str(number[0])
    records[key] = {'id': key, 'type': kind, 'host': host.lower().rstrip('.'), 'content': content, 'ttl': int(ttl), 'note': note}
    return records[key]


def reset():
    records.clear(); log.clear(); mode.clear()
    for one in START:
        add(*one)


def bare(kind, content):
    return content.rstrip('.') if kind in ('CNAME', 'SRV') else content


def dotted(one):
    return one['content'] + '.' if one['type'] in ('CNAME', 'SRV') and not one['content'].endswith('.') else one['content']


class Stop(Exception):
    def __init__(self, status, body, headers=None):
        self.status, self.body, self.headers = status, body, headers or {}


class Face(BaseHTTPRequestHandler):
    protocol_version = 'HTTP/1.1'

    def log_message(self, *a):
        pass

    def go(self):
        parts = urlsplit(self.path)
        self.where, self.q = unquote(parts.path), {k: v[0] for k, v in parse_qs(parts.query, keep_blank_values=True).items()}
        self.raw = self.rfile.read(int(self.headers.get('Content-Length') or 0)).decode()
        self.data = json.loads(self.raw) if self.raw else {}
        host = (self.headers.get('Host') or '').split(':')[0]
        lost = False
        try:
            if self.where == '/control':
                return self.control()
            with lock:
                log.append([host, self.command, self.path])
            if mode.get('slow'):
                time.sleep(mode['slow'])
            if mode.get('down'):
                raise Stop(502, '<html>Bad gateway</html>')
            if mode.get('busy'):
                raise Stop(429, self.error(host, 971, 'Please wait and consider throttling your request speed'), {'Retry-After': '120'})
            writes = self.command != 'GET' and not (host == 'api.porkbun.com' and ('/retrieve/' in self.where or '/getNs/' in self.where))
            lost = (mode.get('lose') and (self.command == 'POST' or (self.command == 'PUT' and 'dnszone' in self.path))) or (mode.get('loseall') and writes)
            if mode.get('drop') and writes:
                # Never arrives.
                self.close_connection = True
                self.connection.close()
                return
            if mode.get('norefresh') and self.where.endswith('/refresh'):
                raise Stop(500, {'message': 'Internal error'})
            deletes = self.command == 'DELETE' or '/dns/delete/' in self.where or any(one.get('changetype') == 'DELETE' for one in (self.data.get('rrsets') or [] if isinstance(self.data, dict) else []))
            if mode.get('nodelete') and deletes:
                raise Stop(403, self.error(host, 10000, 'Not allowed to delete'))
            face = {'api.cloudflare.com': self.cloudflare, 'desec.io': self.desec, 'api.hetzner.cloud': self.hetzner, 'api.digitalocean.com': self.digitalocean, 'api.porkbun.com': self.porkbun, 'eu.api.ovh.com': self.ovh, 'api.bunny.net': self.bunny}.get(host, self.powerdns)
            with lock:
                status, body = face(writes)
            headers = getattr(self, 'more', {})
        except Stop as stop:
            status, body, headers = stop.status, stop.body, stop.headers
        self.more = {}
        if lost and status < 300:
            # Made, but nobody hears of it.
            self.close_connection = True
            self.connection.close()
            return
        self.answer(status, body, headers)

    do_GET = do_POST = do_PUT = do_PATCH = do_DELETE = go

    def answer(self, status, body, headers=None):
        text = b'' if body is None else (body if isinstance(body, str) else json.dumps(body)).encode()
        self.send_response(status)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(text)))
        for key, value in (headers or {}).items():
            self.send_header(key, value)
        self.end_headers()
        self.wfile.write(text)

    def control(self):
        with lock:
            if self.data.get('reset'):
                reset()
            mode.update(self.data.get('mode', {}))
            for one in self.data.get('add', []):
                add(*one)
            for key in self.data.get('remove', []):
                records.pop(key, None)
            for key, content in self.data.get('change', {}).items():
                records[key]['content'] = content
            if self.data.get('forget'):
                log.clear()
            self.answer(200, {'records': list(records.values()), 'log': log})

    def error(self, host, code, text):
        if host == 'api.cloudflare.com':
            return {'success': False, 'errors': [{'code': code, 'message': text}], 'messages': [], 'result': None}
        if host == 'api.hetzner.cloud':
            return {'error': {'code': 'error', 'message': text}}
        if host == 'desec.io':
            return {'detail': text}
        if host == 'api.porkbun.com':
            return {'status': 'ERROR', 'message': text}
        if host == 'api.bunny.net':
            return {'ErrorKey': 'x', 'Field': None, 'Message': text}
        return {'message': text, 'error': text}

    def key(self, given, writes, host, wrong=(401, 1000, 'Invalid API Token'), rights=(403, 10000, 'Authentication error')):
        if given not in ('good-key-1234', 'read-key-1234', 'else-key-1234'):
            raise Stop(wrong[0], self.error(host, wrong[1], wrong[2]))
        if writes and given == 'read-key-1234':
            raise Stop(rights[0], self.error(host, rights[1], rights[2]))
        return given != 'else-key-1234'

    def zone(self, name, sees, host):
        if name not in ZONES or not sees:
            raise Stop(404, self.error(host, 7003, 'Not found'))
        return name

    def inside(self, zone):
        return [one for one in records.values() if one['host'] == zone or one['host'].endswith('.' + zone)]

    # Cloudflare

    def cloudflare(self, writes):
        me = 'api.cloudflare.com'
        ok = lambda result, info=None: (200, {'success': True, 'errors': [], 'messages': [], 'result': result, **({'result_info': info} if info else {})})
        path = self.where.removeprefix('/client/v4')
        token = (self.headers.get('Authorization') or '').removeprefix('Bearer ')
        if path == '/user/tokens/verify':
            self.key(token, False, me)
            return ok({'id': 'c' * 32, 'status': 'active'})
        if len(token) < 10:
            raise Stop(400, self.error(me, 6003, 'Invalid request headers'))
        sees = self.key(token, writes, me, (403, 9109, 'Invalid access token'))
        if path == '/zones':
            found = [{'id': i, 'name': n, 'status': 'pending' if n == 'example-two.test' else 'active'} for n, i in ZONES.items() if sees and self.q.get('name', n) == n]
            return ok(found, {'page': 1, 'per_page': 20, 'total_pages': 1, 'count': len(found), 'total_count': len(found)})
        parts = path.split('/')
        zone = next((n for n, i in ZONES.items() if i == parts[2] and sees), None)
        if not zone or parts[3] != 'dns_records':
            raise Stop(403, self.error(me, 10000, 'Authentication error'))

        def show(one):
            shown = {'id': one['id'].rjust(32, '0'), 'name': one['host'], 'type': one['type'], 'content': one['content'], 'ttl': one['ttl'], 'proxied': False, 'comment': one['note'] or None}
            if one['type'] == 'SRV':
                p, w, port, target = one['content'].split(' ')
                shown['data'] = {'priority': int(p), 'weight': int(w), 'port': int(port), 'target': target}
                shown['content'] = f'{w} {port} {target}'
            return shown

        def take(old=None):
            d = self.data
            if d['ttl'] != 1 and not 60 <= d['ttl'] <= 86400:
                raise Stop(400, self.error(me, 9021, 'Invalid TTL. Must be between 60 and 86400 seconds, or 1 for Automatic.'))
            if d['type'] == 'SRV':
                if d.get('content') or not {'priority', 'weight', 'port', 'target'} <= set(d.get('data', {})):
                    raise Stop(400, self.error(me, 9100, 'SRV needs data'))
                content = '{priority} {weight} {port} {target}'.format(**d['data'])
            else:
                content = d['content']
            for one in self.inside(zone):
                if one is not old and one['host'] == d['name']:
                    if 'CNAME' in (one['type'], d['type']):
                        raise Stop(400, self.error(me, 81053, 'An A, AAAA, or CNAME record with that host already exists.'))
                    if one['type'] == d['type'] and one['content'] == content:
                        raise Stop(400, self.error(me, 81058, 'An identical record already exists.'))
            return content

        if len(parts) == 4 and self.command == 'GET':
            size, page = int(self.q.get('per_page', 100)), int(self.q.get('page', 1))
            size = min(size, mode.get('page', size))
            found = sorted((one for one in self.inside(zone) if self.q.get('name', one['host']).lower() == one['host']), key=lambda one: one['host'])
            return ok([show(one) for one in found[(page - 1) * size:page * size]], {'page': page, 'per_page': size, 'count': len(found), 'total_count': len(found), 'total_pages': max(1, -(-len(found) // size))})
        if len(parts) == 4 and self.command == 'POST':
            if mode.get('full'):
                raise Stop(400, self.error(me, 81045, 'Record quota exceeded.'))
            return ok(show(add(self.data['type'], self.data['name'], take(), self.data['ttl'], self.data.get('comment', ''))))
        one = records.get(parts[4].lstrip('0'))
        if not one:
            raise Stop(404, self.error(me, 81044, 'Record does not exist.'))
        if self.command == 'DELETE':
            del records[one['id']]
            return ok({'id': parts[4]})
        if self.command == 'PATCH':
            one.update(content=take(one), ttl=self.data['ttl'], note=self.data.get('comment', one['note']))
            return ok(show(one))
        raise Stop(405, self.error(me, 10405, 'Method not allowed'))

    # Sets

    def sets(self, zone, host=None):
        found = {}
        for one in self.inside(zone):
            if host is None or one['host'] == host:
                found.setdefault((one['host'], one['type']), []).append(one)
        return found

    def replace(self, host, kind, ttl, values, notes=None):
        for one in [one for one in records.values() if (one['host'], one['type']) == (host, kind)]:
            del records[one['id']]
        for n, value in enumerate(values):
            add(kind, host, bare(kind, value), ttl, notes[n] if notes else '')

    def clash(self, zone, host, kind):
        return any('CNAME' in (k, kind) and k != kind for h, k in self.sets(zone, host))

    @staticmethod
    def full(name, zone):
        return zone if name in ('', '@') else f'{name}.{zone}'

    def desec(self, writes):
        me = 'desec.io'
        sees = self.key((self.headers.get('Authorization') or '').removeprefix('Token '), writes, me, (401, 0, 'Invalid token.'), (403, 0, 'You do not have permission to perform this action.'))
        parts = self.where.removeprefix('/api/v1/domains/').strip('/').split('/')
        zone = self.zone(parts[0], sees, me)
        show = lambda key, all: {'domain': zone, 'subname': key[0].removesuffix(zone).rstrip('.'), 'name': key[0] + '.', 'type': key[1], 'ttl': all[0]['ttl'], 'records': [dotted(one) for one in all]}
        if len(parts) == 1:
            return 200, {'name': zone, 'minimum_ttl': 900}
        if len(parts) == 2 and self.command == 'GET':
            found = [show(k, v) for k, v in self.sets(zone, None if 'subname' not in self.q else self.full(self.q['subname'], zone)).items()]
            if 'subname' not in self.q:
                if 'cursor' not in self.q and len(found) > 3:
                    raise Stop(400, {'detail': 'Pagination required.'})
                start = int(self.q['cursor'] or 0)
                if start + 3 < len(found):
                    self.more = {'Link': f'<https://desec.io/api/v1/domains/{zone}/rrsets/?cursor=>; rel="first", <https://desec.io/api/v1/domains/{zone}/rrsets/?cursor={start + 3}>; rel="next"'}
                found = found[start:start + 3]
            return 200, found
        if len(parts) == 2:
            host, kind = self.full(self.data['subname'], zone), self.data['type']
        else:
            host, kind = self.full(parts[2], zone), parts[3]
        there = self.sets(zone, host).get((host, kind))
        if self.command == 'DELETE':
            self.replace(host, kind, 0, [])
            return 204, None
        if self.data.get('ttl', 900) < 900:
            raise Stop(400, {'ttl': ['Ensure this value is greater than or equal to 900.']})
        if any(kind in ('CNAME', 'SRV') and not value.endswith('.') for value in self.data['records']):
            raise Stop(400, {'records': ['Hostname must be fully qualified (i.e., end in a dot: "example.com.")']})
        if self.command == 'POST':
            if there or self.clash(zone, host, kind):
                raise Stop(400, {'non_field_errors': ['Another RRset with the same subdomain and type exists for this domain. (Try modifying it.)' if there else 'RRset with conflicting type present: database (conflict).']})
        elif not there:
            raise Stop(404, {'detail': 'Not found.'})
        self.replace(host, kind, self.data.get('ttl') or there[0]['ttl'], self.data['records'])
        return 201 if self.command == 'POST' else 200, show((host, kind), self.sets(zone, host)[(host, kind)])

    def hetzner(self, writes):
        me = 'api.hetzner.cloud'
        sees = self.key((self.headers.get('Authorization') or '').removeprefix('Bearer '), writes, me)
        if self.where.startswith('/v1/actions/'):
            return 200, {'action': {'id': 1, 'status': 'success', 'error': None}}
        parts = self.where.removeprefix('/v1/zones/').split('/')
        zone = self.zone({'42': 'games.test', '43': 'example-two.test'}.get(parts[0], parts[0]), sees, me)
        show = lambda key, all: {'id': f'{key[0].removesuffix(zone).rstrip(".") or "@"}/{key[1]}', 'name': key[0].removesuffix(zone).rstrip('.') or '@', 'type': key[1], 'ttl': all[0]['ttl'], 'records': [{'value': dotted(one), **({'comment': one['note']} if one['note'] else {})} for one in all]}
        if len(parts) == 1:
            return 200, {'zone': {'id': 42 if zone == 'games.test' else 43, 'name': zone, 'mode': 'primary' if zone == 'games.test' else 'secondary', 'ttl': 3600}}
        if len(parts) == 2 and self.command == 'GET':
            found = [show(k, v) for k, v in self.sets(zone, None if 'name' not in self.q else self.full(self.q['name'], zone)).items()]
            size, page = min(int(self.q['per_page']), mode.get('page', 50)), int(self.q['page'])
            return 200, {'rrsets': found[(page - 1) * size:page * size], 'meta': {'pagination': {'page': page, 'per_page': size, 'next_page': page + 1 if page * size < len(found) else None}}}
        done = {'action': {'id': 1, 'status': 'running'}}
        if len(parts) == 2:
            name, kind = self.data['name'], self.data['type']
            host = self.full(name, zone)
            if name.endswith(zone) or name != name.lower():
                raise Stop(422, self.error(me, 0, 'invalid input in field name'))
            if (host, kind) in self.sets(zone, host) or self.clash(zone, host, kind):
                raise Stop(409, self.error(me, 0, 'uniqueness error'))
            self.replace(host, kind, self.data['ttl'], [one['value'] for one in self.data['records']], [one.get('comment', '') for one in self.data['records']])
            return 201, {'rrset': show((host, kind), self.sets(zone, host)[(host, kind)]), **done}
        host, kind = self.full(parts[2], zone), parts[3]
        there = self.sets(zone, host).get((host, kind))
        if not there:
            raise Stop(404, self.error(me, 0, 'rrset not found'))
        if self.command == 'DELETE':
            self.replace(host, kind, 0, [])
        elif parts[-1] == 'set_records':
            self.replace(host, kind, there[0]['ttl'], [one['value'] for one in self.data['records']], [one.get('comment', '') for one in self.data['records']])
        elif parts[-1] == 'change_ttl':
            for one in there:
                one['ttl'] = self.data['ttl']
        return 201, done

    def powerdns(self, writes):
        me = 'powerdns'
        sees = self.key(self.headers.get('X-API-Key'), writes, me, (401, 0, 'Unauthorized'))
        zone = self.zone(self.where.removeprefix('/api/v1/servers/localhost/zones/').rstrip('.'), sees, me)
        if self.command == 'GET':
            sets = [] if self.q.get('rrsets') == 'false' else [{'name': k[0] + '.', 'type': k[1], 'ttl': v[0]['ttl'], 'records': [{'content': dotted(one), 'disabled': False} for one in v]} for k, v in self.sets(zone, self.q['rrset_name'].rstrip('.') if 'rrset_name' in self.q else None).items()]
            return 200, {'id': zone + '.', 'name': zone + '.', 'kind': 'Native', 'rrsets': sets}
        for one in self.data['rrsets']:
            host = one['name'].rstrip('.')
            if not one['name'].endswith('.'):
                raise Stop(422, {'error': 'Name is not canonical'})
            if one['changetype'] == 'DELETE':
                self.replace(host, one['type'], 0, [])
                continue
            if self.clash(zone, host, one['type']):
                raise Stop(422, {'error': f'RRset {one["name"]} IN {one["type"]}: Conflicts with pre-existing RRset'})
            self.replace(host, one['type'], one['ttl'], [line['content'] for line in one['records']])
        return 204, None

    # One number for each record

    def digitalocean(self, writes):
        me = 'api.digitalocean.com'
        sees = self.key((self.headers.get('Authorization') or '').removeprefix('Bearer '), writes, me, (401, 0, 'Unable to authenticate you'), (403, 0, 'You are missing the required permission domain:create'))
        parts = self.where.removeprefix('/v2/domains/').split('/')
        zone = self.zone(parts[0], sees, me)

        def show(one):
            shown = {'id': int(one['id']), 'type': one['type'], 'name': one['host'].removesuffix(zone).rstrip('.') or '@', 'data': one['content'], 'ttl': one['ttl'], 'priority': None, 'port': None, 'weight': None, 'flags': None, 'tag': None}
            if one['type'] == 'SRV':
                p, w, port, target = one['content'].split(' ')
                shown.update(priority=int(p), weight=int(w), port=int(port), data=target)
            return shown

        def content(d):
            if d['type'] in ('CNAME', 'SRV') and not d['data'].endswith('.'):
                raise Stop(422, {'id': 'unprocessable_entity', 'message': 'Data needs to end with a dot (.)'})
            return f"{d['priority']} {d['weight']} {d['port']} {d['data'].rstrip('.')}" if d['type'] == 'SRV' else bare(d['type'], d['data'])

        if len(parts) == 1:
            return 200, {'domain': {'name': zone, 'ttl': 1800}}
        if len(parts) == 2 and self.command == 'GET':
            found = [show(one) for one in self.inside(zone) if self.q.get('name', one['host']) == one['host']]
            size, page = min(int(self.q['per_page']), mode.get('page', 200)), int(self.q['page'])
            return 200, {'domain_records': found[(page - 1) * size:page * size], 'links': {'pages': {'next': 'https://…'}} if page * size < len(found) else {}, 'meta': {'total': len(found)}}
        if len(parts) == 2:
            host = self.full(self.data['name'], zone)
            if self.clash(zone, host, self.data['type']):
                raise Stop(422, {'message': 'CNAME records cannot share a name with other records'})
            return 201, {'domain_record': show(add(self.data['type'], host, content(self.data), self.data['ttl'], ''))}
        one = records.get(parts[2])
        if not one:
            raise Stop(404, {'id': 'not_found', 'message': 'The resource you were accessing could not be found.'})
        if self.command == 'DELETE':
            del records[one['id']]
            return 204, None
        one.update(content=content(self.data), ttl=self.data['ttl'])
        return 200, {'domain_record': show(one)}

    def porkbun(self, writes):
        fail = lambda code, text, status=400: Stop(status, {'status': 'ERROR', 'code': code, 'message': text})
        d = self.data
        if d.get('apikey') != 'pk1_test' or d.get('secretapikey') not in ('good-key-1234', 'read-key-1234', 'else-key-1234'):
            raise fail('INVALID_API_KEYS_001', 'Invalid API key. (001)')
        if writes and d['secretapikey'] == 'read-key-1234':
            raise fail('DOMAIN_NOT_ALLOWED', 'This key may not change this domain.', 403)
        if self.where.startswith('/api/json/v3/domain/getNs/'):
            return 200, {'status': 'SUCCESS', 'ns': mode.get('ns', ['curitiba.ns.porkbun.com', 'fortaleza.ns.porkbun.com'])}
        parts = self.where.removeprefix('/api/json/v3/dns/').split('/')
        zone = parts[1]
        if zone not in ZONES or d['secretapikey'] == 'else-key-1234':
            raise fail('INVALID_DOMAIN', 'Invalid domain.')
        content = lambda: f"{d.get('prio', 0)} {d['content']}" if d['type'] == 'SRV' else d['content']
        if parts[0] == 'retrieve':
            show = lambda one: {'id': one['id'], 'name': one['host'], 'type': one['type'], 'content': one['content'].split(' ', 1)[1] if one['type'] in ('SRV', 'MX') else one['content'], 'prio': one['content'].split(' ')[0] if one['type'] in ('SRV', 'MX') else None, 'ttl': str(one['ttl']), 'notes': one['note'] or None}
            return 200, {'status': 'SUCCESS', 'cloudflare': 'enabled', 'records': [show(one) for one in self.inside(zone)]}
        if parts[0] == 'create':
            return 200, {'status': 'SUCCESS', 'id': int(add(d['type'], self.full(d['name'], zone), content(), max(600, d['ttl']), d.get('notes', ''))['id'])}
        one = records.get(parts[2])
        if not one:
            raise fail('INVALID_RECORD_ID', 'Invalid record ID.')
        if parts[0] == 'delete':
            del records[one['id']]
        else:
            one.update(content=content(), ttl=max(600, d['ttl']), note=d.get('notes') if d.get('notes') is not None else one['note'])
        return 200, {'status': 'SUCCESS'}

    def bunny(self, writes):
        me, kinds = 'api.bunny.net', ['A', 'AAAA', 'CNAME', 'TXT', 'MX', 'R', 'F', 'P', 'SRV']
        sees = self.key(self.headers.get('AccessKey'), writes, me)
        parts, d, ids = self.where.strip('/').split('/'), self.data, {str(700 + i): name for i, name in enumerate(ZONES)}
        if len(parts) == 1:
            found = [{'Id': int(i), 'Domain': name, 'NameserversDetected': mode.get('detected', True)} for i, name in ids.items() if sees and self.q.get('search', '') in name] + ([{'Id': 9, 'Domain': 'not-' + self.q.get('search', '')}] if sees else [])
            size, page = mode.get('page', int(self.q['perPage'])), int(self.q['page'])
            return 200, {'Items': found[::-1][(page - 1) * size:page * size], 'HasMoreItems': page * size < len(found), 'TotalItems': len(found), 'CurrentPage': page}
        zone = ids.get(parts[1])
        if not zone or not sees:
            raise Stop(404, self.error(me, 0, 'The requested DNS zone was not found'))
        def show(one):
            bits = one['content'].split(' ')
            more = {'Priority': int(bits[0]), 'Weight': int(bits[1]), 'Port': int(bits[2]), 'Value': bits[3]} if one['type'] == 'SRV' else {'Priority': int(bits[0]), 'Value': bits[1]} if one['type'] == 'MX' else {'Value': one['content']}
            return {'Id': int(one['id']), 'Type': kinds.index(one['type']), 'Name': one['host'].removesuffix(zone).rstrip('.'), 'Ttl': one['ttl'], 'Comment': one['note'] or None} | more
        content = lambda: f"{d['Priority']} {d['Weight']} {d['Port']} {d['Value']}" if d['Type'] == 8 else d['Value']
        if len(parts) == 2:
            return 200, {'Id': int(parts[1]), 'Domain': zone, 'Records': [show(one) for one in self.inside(zone)]}
        if mode.get('zonebusy'):
            raise Stop(409, self.error(me, 0, 'The DNS Zone is being modified by another request.'))
        if self.command == 'PUT' and len(parts) == 3:
            return 201, show(add(kinds[d['Type']], self.full(d['Name'], zone), content(), d['Ttl'], d.get('Comment', '')))
        one = records.get(parts[3])
        if not one:
            raise Stop(404, self.error(me, 0, 'The requested record was not found'))
        if self.command == 'DELETE':
            del records[one['id']]
        else:
            one.update(content=content(), ttl=d['Ttl'], note=d.get('Comment', ''))
        return 204, None

    def ovh(self, writes):
        me = 'eu.api.ovh.com'
        if self.where == '/1.0/auth/time':
            return 200, int(time.time()) + mode.get('clock', 0)
        ck, now = self.headers.get('X-Ovh-Consumer'), self.headers.get('X-Ovh-Timestamp')
        signed = '+'.join(['app-secret', ck or '', self.command, f'https://{me}{self.path}', self.raw, now or ''])
        if self.headers.get('X-Ovh-Signature') != '$1$' + hashlib.sha1(signed.encode()).hexdigest() or self.headers.get('X-Ovh-Application') != 'app-key':
            raise Stop(400, {'class': 'Client::BadRequest', 'message': 'Invalid signature'})
        sees = self.key(ck, writes, me, (403, 0, 'This credential does not exist'), (403, 0, 'This call has not been granted'))
        parts = self.where.removeprefix('/1.0/domain/zone/').split('/')
        zone = self.zone(parts[0], sees, me)
        show = lambda one: {'id': int(one['id']), 'zone': zone, 'fieldType': one['type'], 'subDomain': one['host'].removesuffix(zone).rstrip('.'), 'target': dotted(one), 'ttl': one['ttl']}
        if parts[1] == 'refresh':
            mode['refreshed'] = mode.get('refreshed', 0) + 1
            return 200, None
        if len(parts) == 2 and self.command == 'GET':
            # The real API knows no SOA here (RecordTypeEnum in domain.json).
            if self.q.get('fieldType') == 'SOA':
                raise Stop(400, {'class': 'Client::BadRequest', 'message': 'Invalid fieldType'})
            if abs(int(now) - int(time.time()) - mode.get('clock', 0)) > 30:
                raise Stop(400, {'errorCode': 'QUERY_TIME_OUT', 'message': 'Query out of time frame'})
            return 200, [int(one['id']) for one in self.inside(zone) if self.q.get('fieldType', one['type']) == one['type'] and self.full(self.q['subDomain'], zone) == one['host']] if 'subDomain' in self.q else [1]
        if len(parts) == 2:
            return 200, show(add(self.data['fieldType'], self.full(self.data['subDomain'], zone), bare(self.data['fieldType'], self.data['target']), self.data['ttl'], ''))
        one = records.get(parts[2])
        if not one:
            raise Stop(404, {'message': f'The requested object (id = {parts[2]}) does not exist'})
        if self.command == 'GET':
            return 200, show(one)
        if self.command == 'DELETE':
            del records[one['id']]
        else:
            one.update(content=bare(one['type'], self.data['target']), ttl=self.data['ttl'])
        return 200, None


def names():
    """A name server for what is in the store."""
    kinds = {'A': 1, 'NS': 2, 'CNAME': 5, 'AAAA': 28, 'SRV': 33}
    wire = lambda name: b''.join(bytes([len(part)]) + part.encode() for part in name.split('.')) + b'\0'
    udp = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
    udp.bind(('0.0.0.0', 53))
    while True:
        ask, who = udp.recvfrom(512)
        at, parts = 12, []
        while ask[at]:
            parts.append(ask[at + 1:at + 1 + ask[at]].decode())
            at += ask[at] + 1
        host, kind = '.'.join(parts).lower(), struct.unpack('!H', ask[at + 1:at + 3])[0]
        with lock:
            here = [one for one in records.values() if one['host'] == host]
        body, count = b'', 0
        for one in here:
            if kinds.get(one['type']) != kind:
                continue
            if one['type'] == 'SRV':
                p, w, port, target = one['content'].split(' ')
                data = struct.pack('!3H', int(p), int(w), int(port)) + wire(target)
            elif one['type'] == 'CNAME':
                data = wire(one['content'])
            else:
                data = socket.inet_pton(socket.AF_INET6 if one['type'] == 'AAAA' else socket.AF_INET, one['content'])
            body += b'\xc0\x0c' + struct.pack('!HHIH', kind, 1, one['ttl'], len(data)) + data
            count += 1
        udp.sendto(ask[:2] + struct.pack('!H', 0x8480 | (0 if here else 3)) + struct.pack('!4H', 1, count, 0, 0) + ask[12:at + 5] + body, who)


reset()
threading.Thread(target=names, daemon=True).start()
threading.Thread(target=ThreadingHTTPServer(('0.0.0.0', 8081), Face).serve_forever, daemon=True).start()
secure = ThreadingHTTPServer(('0.0.0.0', 443), Face)
context = ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER)
context.load_cert_chain(sys.argv[1], sys.argv[2])
secure.socket = context.wrap_socket(secure.socket, server_side=True)
print('ready', flush=True)
secure.serve_forever()
