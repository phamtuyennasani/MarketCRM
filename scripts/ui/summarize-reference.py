"""Summarize recorded UI snapshots and private payload-free HTTP metrics."""
from collections import defaultdict
from pathlib import Path
import argparse
import json
import statistics

root = Path(__file__).resolve().parents[2]
parser = argparse.ArgumentParser()
parser.add_argument('stage')
parser.add_argument('--metrics',type=Path,required=True)
args = parser.parse_args()
if not args.stage.replace('-','').isalnum():
    raise SystemExit('Use an evidence stage basename')
folder = root/'docs/evidence/assets'/('crm-ui-'+args.stage)
screens = json.loads((folder/'screens.json').read_text(encoding='utf-8'))
assert len(screens)==80, f'Expected 4 roles x 5 screens x 4 sizes, got {len(screens)}'
assert all((folder/(name+'.png')).is_file() for name in screens)
http = [json.loads(line) for line in args.metrics.read_text().splitlines()]
groups = defaultdict(list)
for row in http:
    if row['method']=='GET' and row.get('route'):
        groups[(row['route'],row['status'])].append(row)
summary = []
for (route,status),rows in sorted(groups.items()):
    summary.append({'route':route,'status':status,'samples':len(rows),
        'query_count_min':min(x['queries'] for x in rows),'query_count_max':max(x['queries'] for x in rows),
        'query_count_median':statistics.median(x['queries'] for x in rows),
        'response_ms_median':round(statistics.median(x['total_ms'] for x in rows),2)})
result = {'stage':args.stage,'screenshots':len(screens),'roles':['manager','leader','staff','restricted'],
    'pages':['dashboard','stock','sale','receipt','users'],'sizes':[[1440,900],[1280,720],[768,1024],[390,844]],
    'horizontal_overflow':[name for name,data in screens.items() if data['scrollWidth']>data['width']],
    'http':summary,'metrics_scope':'owned test HTTP server; no SQL text, bindings, cookies, request bodies or credentials stored'}
(folder/'summary.json').write_text(json.dumps(result,ensure_ascii=False,indent=4)+'\n',encoding='utf-8')
print(json.dumps({'screenshots':len(screens),'overflow':result['horizontal_overflow'],'route_groups':len(summary)},ensure_ascii=False))
