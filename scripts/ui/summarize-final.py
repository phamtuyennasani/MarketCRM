"""Compare the final role/viewport review with the recorded UI00 fixture."""
from collections import defaultdict
from pathlib import Path
import argparse
import json
import statistics

root = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser()
parser.add_argument('stage')
parser.add_argument('--metrics', type=Path, required=True)
parser.add_argument('--session-driver', choices=['database', 'file'], default='database')
parser.add_argument('--baseline-session-driver', choices=['database', 'file'], default='file')
args = parser.parse_args()
if not args.stage.replace('-', '').isalnum():
    raise SystemExit('Use an evidence stage basename')
folder = root / 'docs/evidence/assets' / ('crm-ui-' + args.stage)
baseline_folder = root / 'docs/evidence/assets/crm-ui-baseline-final-20261204'
screens = json.loads((folder / 'screens.json').read_text(encoding='utf-8'))
baseline = json.loads((baseline_folder / 'screens.json').read_text(encoding='utf-8'))
before_http = json.loads((baseline_folder / 'summary.json').read_text(encoding='utf-8'))['http']
assert len(screens) == 117, f'Expected 117 final captures, got {len(screens)}'
assert all((folder / (name + '.png')).is_file() for name in screens)
overflow = [name for name, data in screens.items() if data['scrollWidth'] > data['clientWidth']]
paired = []
for name, data in baseline.items():
    parts = name.rsplit('-', 1)
    final_name = parts[0] + '-light-' + parts[1]
    after = screens[final_name]
    paired.append({'baseline': name, 'final': final_name,
                   'table_rows_before': data['tableRows'], 'table_rows_after': after['tableRows'],
                   'livewire_before': data['livewireRequests'], 'livewire_after': after['livewireRequests'],
                   'resources_before': data['resources'], 'resources_after': after['resources'],
                   'document_ms_before': data['documentMs'], 'document_ms_after': after['documentMs']})
groups = defaultdict(list)
for line in args.metrics.read_text(encoding='utf-8').splitlines():
    row = json.loads(line)
    if row['method'] == 'GET' and row.get('route'):
        groups[(row['route'], row['status'])].append(row)
http = []
for before in before_http:
    rows = groups[(before['route'], before['status'])]
    assert rows, f'Missing HTTP route/status {before}'
    http.append({'route': before['route'], 'status': before['status'], 'samples': len(rows),
                 'query_min_before': before['query_count_min'], 'query_max_before': before['query_count_max'],
                 'query_min_after': min(x['queries'] for x in rows), 'query_max_after': max(x['queries'] for x in rows),
                 'response_ms_median_before': before['response_ms_median'],
                 'response_ms_median_after': round(statistics.median(x['total_ms'] for x in rows), 2)})
result = {'stage': args.stage, 'screenshots': len(screens), 'paired_baseline_screens': len(paired),
          'session_drivers': {'baseline': args.baseline_session_driver, 'review': args.session_driver},
          'query_counts_directly_comparable': args.session_driver == args.baseline_session_driver,
          'horizontal_overflow': overflow, 'http_comparison': http, 'paired_screens': paired,
          'layout_shift_max': max(x['layoutShift'] or 0 for x in screens.values()),
          'layout_shift_over_0_1': [name for name, x in screens.items() if (x['layoutShift'] or 0) > 0.1],
          'method': 'Same SettlementCorrectionsBrowserTestCase fixture and roles; local HTTP timings are observations, not a controlled benchmark. UI00 did not record CLS; only the final absolute value is reported. Final width checks use clientWidth.',
          'metrics_scope': 'Owned test HTTP server; no SQL, bindings, cookies, credentials or request bodies published'}
(folder / 'summary.json').write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
print(json.dumps({k: v for k, v in result.items() if k not in ('paired_screens',)}, ensure_ascii=False))
assert not overflow
