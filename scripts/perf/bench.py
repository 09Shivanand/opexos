#!/usr/bin/env python3
"""
OpExOS performance benchmark (hardening §12.4).

Prerequisite: a high-volume workspace, e.g.
    php artisan opexos:generate-load-data load-test        # 20 studies × 10,000 observations
Usage:
    python3 scripts/perf/bench.py --base http://127.0.0.1:8001 --workspace load-test [--json out.json]

Targets: list endpoints p95 < 300 ms · live capture (20 observers syncing every ~10 s) p95 < 500 ms
         backlog upload ≥ 50 observations/s · cached analysis < 2 s · report < 2 min.
         The simultaneous burst (every device uploading 50 at the same instant) is reported, not gated:
         its latency is queueing on the available CPUs and scales with workers.
Sections: --only lists|capture|report.
"""
import argparse, json, random, statistics, sys, threading, time, urllib.error, urllib.request, uuid
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta, timezone

PASSWORD = 'OpExOS-Demo-2026'


class Api:
    def __init__(self, base, ws):
        self.base, self.ws, self.token = base.rstrip('/'), ws, None
        self.sent = []

    def _pace(self):
        # Stay under the per-user API budget (300/min) so latency, not throttling, is measured.
        now = time.monotonic()
        self.sent = [t for t in self.sent if now - t < 60]
        if len(self.sent) >= 280:
            time.sleep(60 - (now - self.sent[0]) + 0.05)
        self.sent.append(time.monotonic())

    def call(self, method, path, body=None, expect=None):
        req = urllib.request.Request(f"{self.base}/api/v1{path}", method=method, data=json.dumps(body).encode() if body is not None else None)
        req.add_header('Accept', 'application/json'); req.add_header('X-Tenant', self.ws)
        if body is not None:
            req.add_header('Content-Type', 'application/json')
        if self.token:
            req.add_header('Authorization', f'Bearer {self.token}')
        self._pace()
        t0 = time.perf_counter()
        try:
            with urllib.request.urlopen(req, timeout=300) as r:
                data = json.loads(r.read() or b'null'); status = r.status
        except urllib.error.HTTPError as e:
            data = json.loads(e.read() or b'null'); status = e.code
        ms = (time.perf_counter() - t0) * 1000
        if expect and status != expect:
            raise RuntimeError(f"{method} {path} → {status}: {str(data)[:300]}")
        return status, data, ms

    def login(self, email):
        _, d, _ = self.call('POST', '/auth/login', {'email': email, 'password': PASSWORD, 'device_name': 'bench'}, expect=200)
        self.token = d['data']['token']
        return self


def pct(values, p):
    v = sorted(values)
    return v[min(len(v) - 1, int(round(p / 100 * (len(v) - 1))))]


def measure(api, path, n=30, warm=2):
    for _ in range(warm):
        api.call('GET', path, expect=200)
    times = [api.call('GET', path, expect=200)[2] for _ in range(n)]
    return {'p50': round(statistics.median(times)), 'p95': round(pct(times, 95)), 'max': round(max(times)), 'n': n}


def capture(a, results, targets):
    observers = []
    for i in range(1, a.observers + 1):
        observers.append(Api(a.base, a.workspace).login(f'observer{i:02d}@{a.workspace}.demo'))
    mine = []
    for o in observers:
        my = [s for s in o.call('GET', '/studies?per_page=100', expect=200)[1]['data'] if s['status'] == 'in_progress']
        mine.append((o, my[0]['id'] if my else None))
    nodes = {}
    def elements(o, sid):
        if sid not in nodes:
            nodes[sid] = [e['process_node_id'] for e in o.call('GET', f'/studies/{sid}/elements', expect=200)[1]['data'] if e.get('process_node_id')][1:]
        return nodes[sid]
    start = datetime(2026, 9, 1, 6, 0, tzinfo=timezone.utc)
    counter = iter(range(10**9))

    def scenario(name, size, jobs, workers, interval=0.0):
        times, errors, lock = [], [], threading.Lock()

        def upload(o, sid):
            if interval:
                time.sleep(random.uniform(0.5, 1.5) * interval)  # devices sync on their own clock, not in lock-step
            els = elements(o, sid)
            t = start + timedelta(minutes=next(counter) * 30)
            items = []
            for j in range(size):
                dur = 30 + j % 40
                items.append({'client_uuid': str(uuid.uuid4()), 'process_node_id': els[j % len(els)], 'started_at': t.isoformat(),
                              'ended_at': (t + timedelta(seconds=dur)).isoformat(), 'duration_ms': dur * 1000, 'submit': True})
                t += timedelta(seconds=dur + 3)
            status, data, ms = o.call('POST', f'/studies/{sid}/observations/batch', {'items': items})
            with lock:
                times.append(ms)
                if status != 200 or any(r['status'] not in ('created', 'existing') for r in data['data']):
                    errors.append((status, str(data)[:200]))

        t0 = time.perf_counter()
        with ThreadPoolExecutor(workers) as ex:
            list(ex.map(lambda j: upload(*j), jobs))
        wall = time.perf_counter() - t0
        r = {'p50': round(statistics.median(times)), 'p95': round(pct(times, 95)), 'max': round(max(times)), 'requests': len(times),
             'batch_size': size, 'concurrency': workers, 'mean_interval_s': interval, 'errors': len(errors), 'observations_per_s': round(len(times) * size / wall)}
        print(f"{name:32s} {r}")
        if errors:
            print('  errors:', errors[:3])
        return r

    active = [(o, sid) for (o, sid) in mine if sid]
    per_observer = lambda n: [x for _ in range(n) for x in active]
    results['capture'] = {
        'single 50-observation batch': scenario('capture 50, one observer', 50, [active[0]] * 10, 1),
        # Realistic: 20 observers in the field, each syncing ~5 observations every `interval` seconds.
        'field sync: 20 observers × 5, paced': scenario('field sync 20 × 5, paced', 5, per_observer(a.batches * 2), a.observers, a.interval),
        # Worst case: every device uploads 50 at the same instant (e.g. reconnecting after an outage).
        'burst: 20 observers × 50 at once': scenario('burst 20 × 50 at once', 50, per_observer(a.batches), a.observers),
    }
    sync = results['capture']['field sync: 20 observers × 5, paced']
    backlog = results['capture']['single 50-observation batch']
    targets['live capture: paced field sync p95 < 500 ms'] = sync['p95'] < 500 and not sync['errors']
    # A backlog upload (device back online) is judged by throughput: 200 queued rows in < 4 s.
    targets['backlog upload ≥ 50 observations/s'] = backlog['observations_per_s'] >= 50 and not backlog['errors']
    targets['burst completes without errors'] = not results['capture']['burst: 20 observers × 50 at once']['errors']



def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--base', default='http://127.0.0.1:8001'); ap.add_argument('--workspace', default='load-test')
    ap.add_argument('--json'); ap.add_argument('--observers', type=int, default=20); ap.add_argument('--batches', type=int, default=5)
    ap.add_argument('--only', choices=['lists', 'capture', 'report'], help='run one section')
    ap.add_argument('--interval', type=float, default=10.0, help='mean seconds between syncs per observer (field sync)')
    a = ap.parse_args()
    results = {'when': datetime.now(timezone.utc).isoformat(timespec='seconds'), 'base': a.base, 'workspace': a.workspace}

    admin = Api(a.base, a.workspace).login(f'admin@{a.workspace}.demo')
    studies = admin.call('GET', '/studies?per_page=100', expect=200)[1]['data']
    total = sum(s.get('captured_observation_count') or 0 for s in studies)
    results['dataset'] = {'studies': len(studies), 'observations': total}
    s0 = studies[0]['id']
    print(f"dataset: {len(studies)} studies, {total} observations")

    run = lambda section: a.only in (None, section)
    targets = {}

    # 1. Cold analysis (first computation of a 10k-observation study), then cached reads.
    if run('lists'):
        t0 = time.perf_counter(); admin.call('GET', f'/studies/{s0}/analysis/time', expect=200); first = (time.perf_counter() - t0) * 1000
        results['analysis_first_read_ms'] = round(first)

        lists = {
            'studies list': '/studies?per_page=25',
            'observations page 1': f'/studies/{s0}/observations?per_page=100',
            'observations page 80 (deep)': f'/studies/{s0}/observations?per_page=100&page=80',
            'observations filtered': f"/studies/{s0}/observations?per_page=100&filter[status]=current&sort=-started_at",
            'study progress': f'/studies/{s0}/progress',
            'findings list': '/findings?per_page=25',
            'actions list': '/actions?per_page=25',
            'consultant dashboard': '/dashboards/consultant',
            'executive dashboard': '/dashboards/executive',
        }
        results['lists'] = {}
        for name, path in lists.items():
            results['lists'][name] = measure(admin, path)
            print(f"{name:32s} {results['lists'][name]}")

        results['analysis_cached'] = {}
        for kind in ['summary', 'time', 'cycle', 'motion', 'value', 'delays', 'bottleneck', 'comparison']:
            results['analysis_cached'][kind] = measure(admin, f'/studies/{s0}/analysis/{kind}', n=10, warm=1)
            print(f"analysis {kind:23s} {results['analysis_cached'][kind]}")
        results['kpis'] = measure(admin, f'/studies/{s0}/kpis', n=10, warm=1)
        print(f"{'study KPIs':32s} {results['kpis']}")
        targets['lists p95 < 300 ms'] = all(v['p95'] < 300 for v in results['lists'].values())
        targets['cached analysis < 2 s'] = all(v['p95'] < 2000 for v in results['analysis_cached'].values())

    # 2. Capture: N observers upload to their own studies.
    if run('capture'):
        capture(a, results, targets)

    # 3. Report: PDF of the 10k-observation study, queued → done (worker must be running).
    if run('report'):
        _, d, _ = admin.call('POST', f'/studies/{s0}/reports', {'format': 'pdf'}, expect=202)
        rid = d['data']['id']; t0 = time.perf_counter(); status = 'queued'
        while status in ('queued', 'running') and time.perf_counter() - t0 < 600:
            time.sleep(1); status = admin.call('GET', f'/report-runs/{rid}', expect=200)[1]['data']['status']
        results['report_pdf_s'] = {'seconds': round(time.perf_counter() - t0, 1), 'status': status}
        print(f"{'report (PDF, 10k obs)':32s} {results['report_pdf_s']}")
        targets['report < 2 min'] = status == 'done' and results['report_pdf_s']['seconds'] < 120

    results['targets'] = targets
    for k, v in targets.items():
        print(f"{'PASS' if v else 'FAIL'}  {k}")
    if a.json:
        json.dump(results, open(a.json, 'w'), indent=2)
    return 0 if all(targets.values()) else 1


if __name__ == '__main__':
    sys.exit(main())
