"""Capture the Blade presentation/binding baseline without opening the application."""
from collections import Counter
from pathlib import Path
import hashlib
import json
import re

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / 'docs/evidence/assets/crm-ui-source-baseline-20261204.json'
VIEW_ROOT = ROOT / 'backend/resources/views'
inventory = json.loads((ROOT/'docs/evidence/assets/CRM-ui-refactor-inventory-20261204.json').read_text(encoding='utf-8'))
sources = [(path, path.read_text(encoding='utf-8')) for folder in ['backend/app', 'backend/resources/views', 'backend/routes'] for path in (ROOT/folder).rglob('*') if path.suffix in {'.php', '.js'}]

def phase(relative):
    parts = relative.split('/')
    if parts[0] in {'errors', 'pages'}:
        return 'UI14'
    if parts[0] in {'layouts','partials','components','flux'}:
        return 'UI01-UI03'
    if parts[0] == 'dashboard.blade.php':
        return 'UI04'
    if parts[0] == 'welcome.blade.php':
        return 'UI16'
    module = parts[1]
    return {
        'context':'UI02','catalog':'UI05','identity':'UI05','inventory':'UI06',
        'purchasing':'UI07','sales':'UI08','transfers':'UI09','transfer-resolutions':'UI09',
        'shifts':'UI10','opening-receivables':'UI11','debt-collections':'UI11',
        'payment-receipts':'UI11','settlement-corrections':'UI11','payments':'UI11',
        'return-financial-resolutions':'UI12','refund-obligations':'UI12','refund-payouts':'UI12',
        'cash':'UI13','cash-counts':'UI13','cash-sessions':'UI13','cash-fund-movements':'UI13',
        'cash-handovers':'UI13','cutovers':'UI13','notifications':'UI14',
        'reports':'UI15' if len(parts)>2 and parts[2] in {'payments','audit-page.blade.php'} else 'UI04',
    }[module]

bindings = re.compile(r'''\b(?:wire:[\w.:-]+|dusk|data-test|data-command-source|data-crm-[\w-]+|x-on:[\w.:-]+|x-bind:[\w.:-]+|x-data|x-show|x-model[\w.:-]*)\s*=\s*(?:"[^"]*"|'[^']*')''')
rows = []
for filename in inventory['views']:
    path = ROOT/filename
    content = path.read_text(encoding='utf-8')
    relative = path.relative_to(VIEW_ROOT).as_posix()
    name = relative.removesuffix('.blade.php').replace('/','.')
    names = {name, name.replace('layouts.','layouts::'), name.replace('pages.','pages::')}
    if '⚡' in name:
        names.add(name.replace('⚡','').replace('pages.','pages::'))
    refs = []
    for source, text in sources:
        if source == path:
            continue
        if any("'"+key+"'" in text or '"'+key+'"' in text for key in names):
            refs.append(source.relative_to(ROOT).as_posix())
    if relative.startswith('components/'):
        component = relative.removeprefix('components/').removesuffix('.blade.php').replace('/','.')
        refs += [source.relative_to(ROOT).as_posix() for source,text in sources if '<x-'+component in text]
    conditional = relative in {
        'pages/auth/register.blade.php','pages/auth/verify-email.blade.php','pages/auth/two-factor-challenge.blade.php',
        'pages/settings/⚡two-factor-setup-modal.blade.php','pages/settings/two-factor/⚡recovery-codes.blade.php',
        'components/passkey-registration.blade.php','components/passkey-verify.blade.php',
    }
    if relative == 'pages/settings/layout.blade.php':
        refs += [source.relative_to(ROOT).as_posix() for source,text in sources if '<x-pages::settings.layout' in text]
    if relative in {'welcome.blade.php','livewire/catalog/select-site.blade.php'}:
        classification = 'unused_no_registered_view_route'
    elif conditional:
        classification = 'conditional_auth_feature'
    elif relative.startswith(('layouts/auth/card','layouts/auth/split')) or relative == 'layouts/app/header.blade.php':
        classification = 'alternate_layout_keep_until_consumer_audit'
    elif relative.startswith(('components/','partials/','flux/','layouts/')):
        classification = 'shared_partial_or_layout'
    elif relative.startswith('errors/'):
        classification = 'exception_fallback'
    elif refs:
        classification = 'referenced_view_or_partial'
    else:
        classification = 'dynamic_view_requires_phase_review'
    states = {
        'loading': bool(re.search(r'wire:loading|loading|skeleton',content,re.I)),
        'empty': bool(re.search(r'@empty|@forelse|isEmpty|Chưa có|Không có',content)),
        'validation': bool(re.search(r'@error|errors|failure|filterError|field-error',content)),
        'permission': bool(re.search(r'@can|can[A-Z]|permission|quyền|authorize',content)),
        'pending': bool(re.search(r'pending|unresolved|unknown',content,re.I)),
        'stale': bool(re.search(r'stale|needsReview|đã thay đổi|cần kiểm tra lại',content,re.I)),
        'success': bool(re.search(r'result|thành công|notice|status',content,re.I)),
    }
    rows.append({
        'path':filename,'phase':phase(relative),'classification':classification,
        'references':sorted(set(refs)),'source_state_markers':states,
        'state_verification':'source markers only; runtime cases assigned to module gate',
        'sha256':hashlib.sha256(path.read_bytes()).hexdigest(),
        'binding_contract':sorted(Counter(bindings.findall(content)).items()),
    })

result = {
    'source_revision':inventory['source_revision'],'scope':'source audit; state markers are not runtime verification',
    'view_count':len(rows),'classifications':dict(Counter(row['classification'] for row in rows)),
    'route_variants':[{'uri':row['uri'],'phase':row['owner_phase'],'constraints':row['constraints'],'pilot':row['pilot_in_UI03']} for row in inventory['routes']],
    'views':rows,
}
if OUT.exists():
    raise SystemExit('Baseline already exists; preserve it and use a new revision-specific filename.')
OUT.write_text(json.dumps(result,ensure_ascii=False,indent=4)+'\n',encoding='utf-8')
print(json.dumps({'views':len(rows),'classifications':result['classifications']},ensure_ascii=False))
