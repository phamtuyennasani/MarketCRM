"""Check that presentation changes preserve the captured Livewire/Alpine hooks.

This source check supplements real Livewire/browser tests. It does not prove
authorization, event ordering, or correct transaction behavior by itself.
"""
from collections import Counter
from pathlib import Path
import json
import re
import sys

root = Path(__file__).resolve().parents[2]
baseline = json.loads((root/'docs/evidence/assets/crm-ui-source-baseline-20261204.json').read_text(encoding='utf-8'))
pattern = re.compile(r'''\b(?:wire:[\w.:-]+|dusk|data-test|data-command-source|data-crm-[\w-]+|x-on:[\w.:-]+|x-bind:[\w.:-]+|x-data|x-show|x-model[\w.:-]*)\s*=\s*(?:"[^"]*"|'[^']*')''')
failures = []
for view in baseline['views']:
    path = root/view['path']
    if not path.is_file():
        failures.append({'path':view['path'],'reason':'Baseline view removed; review its consumers explicitly.'})
        continue
    expected = Counter(dict(view['binding_contract']))
    current = Counter(pattern.findall(path.read_text(encoding='utf-8')))
    missing = expected-current
    if missing:
        failures.append({'path':view['path'],'missing_bindings':dict(missing)})
result = {'status':'FAIL' if failures else 'PASS','baseline_views':len(baseline['views']),'failures':failures,'scope':'source hooks only; run module behavior tests separately'}
print(json.dumps(result,ensure_ascii=False,indent=2))
sys.exit(bool(failures))
