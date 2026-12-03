"""Check semantic palette pairs; supplements rendered keyboard/visual checks."""
from pathlib import Path
import json
import re
import sys

root = Path(__file__).resolve().parents[2]
source = (root / 'backend/resources/css/design-tokens.css').read_text(encoding='utf-8')


def luminance(color):
    channels = [int(color[i:i + 2], 16) / 255 for i in (1, 3, 5)]
    linear = [v / 12.92 if v <= .04045 else ((v + .055) / 1.055) ** 2.4 for v in channels]
    return sum(v * weight for v, weight in zip(linear, (.2126, .7152, .0722)))


checks = []
for theme, block in zip(('light', 'dark'), source.split('.dark .crm-app')):
    colors = dict(re.findall(r'--crm-([a-z-]+): (#[0-9a-f]{6});', block))
    pairs = [('ink', 'page', 4.5), ('muted', 'surface', 4.5), ('muted', 'soft', 4.5),
             ('on-accent', 'accent', 4.5), ('on-accent', 'accent-hover', 4.5),
             ('accent', 'surface', 4.5), ('danger', 'danger-soft', 4.5),
             ('warning', 'warning-soft', 4.5), ('control-line', 'surface', 3),
             ('accent', 'page', 3), ('accent', 'soft', 3)]
    for foreground, background, minimum in pairs:
        a, b = sorted((luminance(colors[foreground]), luminance(colors[background])))
        ratio = (b + .05) / (a + .05)
        checks.append(dict(theme=theme, foreground=foreground, background=background,
                           ratio=round(ratio, 2), minimum=minimum, passed=ratio >= minimum))

result = dict(status='PASS' if all(c['passed'] for c in checks) else 'FAIL', checks=checks,
              scope='Semantic token pairs only; inspect rendered states and text separately.')
print(json.dumps(result, ensure_ascii=False, indent=2))
if len(sys.argv) > 1:
    (root / sys.argv[1]).write_text(json.dumps(result, ensure_ascii=False, indent=2) + '\n', encoding='utf-8')
sys.exit(result['status'] != 'PASS')
