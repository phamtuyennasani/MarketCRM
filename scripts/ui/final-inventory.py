"""Reconcile the final presentation against the immutable UI00 inventories."""
from collections import Counter
from pathlib import Path
import hashlib
import json
import subprocess

ROOT = Path(__file__).resolve().parents[2]
ASSETS = ROOT / 'docs/evidence/assets'
original = json.loads((ASSETS / 'CRM-ui-refactor-inventory-20261204.json').read_text(encoding='utf-8'))
baseline = json.loads((ASSETS / 'crm-ui-source-baseline-20261204.json').read_text(encoding='utf-8'))
views = {p.relative_to(ROOT).as_posix(): p for p in (ROOT / 'backend/resources/views').rglob('*.blade.php')}
old = {row['path']: row for row in baseline['views']}
assert len(old) == 155 and len(original['routes']) == 147
assert not set(old) - set(views), 'A baseline view disappeared without a removal review'
route_check = subprocess.run(['rtk', 'proxy', 'git', 'diff', '--exit-code', original['source_revision'], '--', 'backend/routes', 'backend/config/fortify.php'], cwd=ROOT, capture_output=True)
assert route_check.returncode == 0, 'Route/feature configuration changed; review actual registrations before accepting'
contract_scopes = ['backend/app/Modules', 'backend/app/Models', 'backend/app/Support/Database',
                   'backend/tests/Concurrency', 'backend/tests/Support', 'backend/database',
                   'backend/routes', 'backend/config']
contract_check = subprocess.run(['rtk', 'proxy', 'git', 'diff', '--exit-code', original['source_revision'], '--', *contract_scopes], cwd=ROOT, capture_output=True)
assert contract_check.returncode == 0, 'Transaction/migration contracts changed; review the concurrency scope again'

evidence = {
    'UI01-UI03': 'UI01-03-foundation-20261204.md', 'UI01': 'UI01-03-foundation-20261204.md',
    'UI02': 'UI01-03-foundation-20261204.md', 'UI03': 'UI01-03-foundation-20261204.md',
    'UI04': 'UI04-dashboard-reports-20261204.md', 'UI05': 'UI05-catalog-identity-20261204.md',
    'UI06': 'UI06-inventory-20261204.md', 'UI07': 'UI07-purchasing-pricing-20261204.md',
    'UI08': 'UI08-sales-returns-20261204.md', 'UI09': 'UI09-transfers-20261204.md',
    'UI10': 'UI10-periods-shifts-20261204.md', 'UI11': 'UI11-receivables-collections-20261204.md',
    'UI12': 'UI12-returns-refunds-20261204.md', 'UI13': 'UI13-cash-handovers-cutover-20261204.md',
    'UI14': 'UI14-inbox-account-auth-20261204.md', 'UI15': 'UI15-financial-reports-audit-20261204.md',
    'UI16': 'UI16-final-review-20261204.md',
}
unused = {'backend/resources/views/welcome.blade.php', 'backend/resources/views/livewire/catalog/select-site.blade.php'}
runtime_sources = [(p, p.read_text(encoding='utf-8')) for directory in ['backend/app', 'backend/routes', 'backend/resources', 'backend/tests'] for p in (ROOT / directory).rglob('*') if p.suffix in {'.php', '.js'}]
review = []
for name, p in sorted(views.items()):
    previous = old.get(name)
    phase = previous['phase'] if previous else 'UI01'
    if name.endswith('shifts/close-report.blade.php'):
        phase = 'UI13'
    if name.endswith(('reports/lot-costs.blade.php', 'reports/lot-cost-history.blade.php')):
        phase = 'UI07'
    classification = previous['classification'] if previous else 'new_shared_component'
    state = 'reviewed_module_view'
    if name in unused:
        token = 'welcome' if name.endswith('welcome.blade.php') else 'select-site'
        refs = [q.relative_to(ROOT).as_posix() for q, text in runtime_sources if q != p and token in text]
        assert not refs, (name, refs)
        state = 'retained_unused_no_runtime_reference'
        phase = 'UI16'
    elif classification == 'conditional_auth_feature':
        state = 'reviewed_conditional_disabled'
    elif classification == 'alternate_layout_keep_until_consumer_audit':
        state = 'retained_alternate_layout'
    elif classification == 'shared_partial_or_layout' or previous is None:
        state = 'reviewed_shared_component'
    elif classification == 'exception_fallback':
        state = 'reviewed_asset_independent_error_fallback'
    digest = hashlib.sha256(p.read_bytes()).hexdigest()
    review.append({'path': name, 'phase': phase, 'review_status': state, 'baseline_classification': classification,
                   'changed_since_baseline': previous is None or digest != previous['sha256'], 'sha256': digest,
                   'module_evidence': 'docs/evidence/' + evidence[phase]})

routes = [{**row, 'review_status': 'retained_contract', 'module_evidence': 'docs/evidence/' + evidence[row['owner_phase']]} for row in original['routes']]
result = {'baseline_revision': original['source_revision'], 'scope': 'Final source/ownership reconciliation; module and UI16 runtime evidence are separate',
          'route_registration_and_fortify_configuration': 'unchanged from original inventory (git diff verified)',
          'unchanged_transaction_and_migration_scopes': contract_scopes,
          'route_count': len(routes), 'route_counts_by_kind': dict(Counter(row['kind'] for row in routes)),
          'baseline_views': len(old), 'current_views': len(views), 'new_views': sorted(set(views) - set(old)),
          'view_counts_by_review_status': dict(Counter(row['review_status'] for row in review)),
          'financial_report_variants': original['financial_report_variants'], 'operational_report_variants': original['operational_report_variants'],
          'optional_auth_features': 'registration, email verification, two-factor and passkeys remain disabled; resetPasswords remains enabled',
          'routes': routes, 'views': review}
assert result['route_counts_by_kind'] == {'redirect': 1, 'resource': 8, 'screen': 137, 'json_endpoint': 1}
assert len(result['new_views']) == 7 and len(views) == 162
(ASSETS / 'crm-ui-final-inventory-20261204.json').write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
print(json.dumps({key: result[key] for key in ['route_count', 'route_counts_by_kind', 'baseline_views', 'current_views', 'view_counts_by_review_status']}, ensure_ascii=False))
