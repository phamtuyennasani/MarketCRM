#!/usr/bin/env python3
"""Versioned, source-only baseline for the office frontend rewrite.

Never imports Laravel or connects to a database. Capture uses an immutable Git
revision, so concurrent presentation edits cannot silently rebaseline contracts.
The checker deliberately proves only source-hook parity, not runtime behavior.
"""

from __future__ import annotations

import argparse
from collections import Counter, defaultdict
import hashlib
import html
import io
import itertools
import json
from pathlib import Path
import re
import subprocess
import sys
import tarfile


ROOT = Path(__file__).resolve().parents[2]
VERSION = 1
TAG = re.compile(r'''<(?P<tag>[\w][\w:.-]*)(?P<attributes>(?:"[^"]*"|'[^']*'|[^'">])*?)\s*/?>''', re.S)
ATTRIBUTE = re.compile(r'''\s+(?P<name>[:@\w][\w:.@-]*)(?:\s*=\s*(?P<value>"[^"]*"|'[^']*'|[^\s>]+))?''')
PROTECTED_ATTRIBUTE = re.compile(
    r'''(?:wire:[\w.:-]+|dusk|data-test(?:id)?|data-command-source|data-crm-[\w-]+|data-flux-sidebar-item|x-[\w.:-]+|@(?:click|keydown|keyup|input|change|paste|composition[\w]*|beforeinput|blur|focus)[\w.:-]*|:(?:disabled|readonly|required|value|checked|name)|name|id|aria-controls|aria-labelledby)\Z'''
)
LITERAL = re.compile(r'''(['"])([^'"\n]+)\1''')
BASE_DIR = "docs/crm-ui-rebuild/baselines/494efc9-office"
DEFAULT_BASELINE = BASE_DIR + "/dom-contract.json"
DEFAULT_MAPPING = "docs/crm-ui-rebuild/presentation-mapping.json"
LIFECYCLE = {
    "mount", "hydrate", "dehydrate", "boot", "booted", "render", "rendering",
    "rendered", "exception", "placeholder", "__construct",
}


def digest(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def git(*args: str) -> bytes:
    return subprocess.check_output(["git", *args], cwd=ROOT)


def snapshot(revision: str) -> tuple[str, dict[str, str]]:
    revision = git("rev-parse", revision + "^{commit}").decode().strip()
    archive = git(
        "archive", revision, "backend/app", "backend/config/fortify.php",
        "backend/database/seeders", "backend/resources/views", "backend/resources/js",
        "backend/routes", "docs/crm-ui-rebuild/inventory.json",
        "docs/crm-office-workflow.md",
    )
    files = {}
    with tarfile.open(fileobj=io.BytesIO(archive)) as tar:
        for member in tar:
            if member.isfile():
                stream = tar.extractfile(member)
                assert stream is not None
                files[member.name] = stream.read().decode("utf-8")
    return revision, files


def hook_contract(source: str) -> list[dict]:
    """Keep wiring, not utility classes, colors, typography or DOM nesting."""
    # HTML/Blade comments are documentation, not controls.
    source = re.sub(r"{{--.*?--}}|<!--.*?-->", "", source, flags=re.S)
    hooks = Counter()
    for tag in TAG.finditer(source):
        for match in ATTRIBUTE.finditer(tag.group("attributes")):
            name, value = match.group("name", "value")
            if not PROTECTED_ATTRIBUTE.fullmatch(name):
                native_form = tag.group("tag") == "form" and name in {"method", "action", "enctype"}
                field_semantics = tag.group("tag") in {"input", "select", "textarea", "flux:input", "flux:select", "flux:textarea", "flux:checkbox"} and name in {"type", "inputmode", "autocomplete", "required", "readonly", "disabled", ":disabled", ":readonly", ":required"}
                if not native_form and not field_semantics:
                    continue
            if value is not None:
                value = html.unescape(value[1:-1] if value[:1] in {"'", '"'} else value)
                value = re.sub(r"\s+", " ", value).strip()
            else:
                value = True
            # Empty static wire:model is captured, not treated as a boolean.
            hooks[(name, json.dumps(value, ensure_ascii=False))] += 1
    # Route names are part of navigation/form/download wiring, not styling.
    for match in re.finditer(r'''\broute\(\s*['"]([^'"]+)['"]''', source):
        hooks[("route()", json.dumps(match.group(1), ensure_ascii=False))] += 1
    return [
        {"attribute": name, "value": json.loads(value), "count": count}
        for (name, value), count in sorted(hooks.items())
    ]


def form_contract(source: str) -> list[dict]:
    forms = []
    source = re.sub(r"{{--.*?--}}|<!--.*?-->", lambda m: "\n" * m.group().count("\n"), source, flags=re.S)
    for tag in TAG.finditer(source):
        if tag.group("tag") != "form":
            continue
        attrs = {}
        for match in ATTRIBUTE.finditer(tag.group("attributes")):
            value = match.group("value")
            attrs[match.group("name")] = value[1:-1] if value and value[:1] in {"'", '"'} else value
        if not any(a in attrs for a in ["method", "action", "wire:submit", "wire:submit.prevent"]):
            continue
        end = source.find("</form>", tag.end())
        body = source[tag.end():end] if end >= 0 else ""
        forms.append({
            "line": source.count("\n", 0, tag.start()) + 1,
            "http_method": (attrs.get("method") or "GET").upper(),
            "action_expression": attrs.get("action"),
            "action_route_names": re.findall(r'''route\(\s*['"]([^'"]+)['"]''', attrs.get("action") or ""),
            "livewire_submit": attrs.get("wire:submit", attrs.get("wire:submit.prevent")),
            "csrf_directive_present": "@csrf" in body,
            "source_only": True,
        })
    return forms


def public_properties(source: str) -> list[dict]:
    mask = php_mask(source)
    properties = []
    for match in re.finditer(r"\bpublic\s+(?:(?:static|readonly)\s+)*(?:[?\\\w|]+\s+)?\$(\w+)\s*(?:[=;])", mask):
        previous = source[max(0, match.start() - 100):match.start()]
        attrs = re.search(r"((?:\s*#\[[^\]]+\]\s*)+)$", previous)
        properties.append({"name": match.group(1), "line": source.count("\n", 0, match.start()) + 1,
                           "attributes": re.findall(r"#\[([^\]]+)\]", attrs.group(1)) if attrs else []})
    return properties


def php_mask(source: str) -> str:
    """Mask PHP strings/comments preserving offsets for method brace scanning."""
    pattern = re.compile(r"/\*.*?\*/|//[^\n]*|(?<!:)\#[^\[\n][^\n]*|'(?:\\.|[^'\\])*'|\"(?:\\.|[^\"\\])*\"", re.S)
    return pattern.sub(lambda m: re.sub(r"[^\n]", " ", m.group()), source)


def php_methods(source: str) -> list[dict]:
    mask = php_mask(source)
    methods = []
    pattern = re.compile(r"\b(public|protected|private)\s+(?:(?:final|static|abstract)\s+)*function\s+(\w+)\s*\(")
    for match in pattern.finditer(mask):
        brace = mask.find("{", match.end())
        semicolon = mask.find(";", match.end())
        if brace == -1 or (semicolon != -1 and semicolon < brace):
            continue
        depth, end = 1, brace + 1
        while depth and end < len(mask):
            depth += (mask[end] == "{") - (mask[end] == "}")
            end += 1
        if depth:
            raise ValueError("Unbalanced PHP method " + match.group(2))
        methods.append({
            "name": match.group(2), "visibility": match.group(1),
            "line": source.count("\n", 0, match.start()) + 1,
            "source": source[match.start():end],
        })
    return methods


def php_classes(files: dict[str, str]) -> dict[str, dict]:
    classes = {}
    for path, source in files.items():
        if not path.startswith("backend/app/") or not path.endswith(".php"):
            continue
        ns = re.search(r"\bnamespace\s+([^;]+);", source)
        cls = re.search(r"\b(class|trait)\s+(\w+)(?:\s+extends\s+([\\\w]+))?", php_mask(source))
        if not ns or not cls:
            continue
        namespace = ns.group(1)
        uses = {}
        for match in re.finditer(r"^use\s+([^;{}]+);", source[:cls.start()], re.M):
            raw = match.group(1).strip()
            imported, _, alias = raw.partition(" as ")
            uses[alias or imported.split("\\")[-1]] = imported

        def resolve(name: str) -> str:
            if name.startswith("\\"):
                return name[1:]
            head, _, rest = name.partition("\\")
            return (uses[head] + ("\\" + rest if rest else "")) if head in uses else namespace + "\\" + name

        traits = []
        for match in re.finditer(r"^\s+use\s+([\\\w, ]+);", source[cls.end():], re.M):
            traits.extend(resolve(x.strip()) for x in match.group(1).split(","))
        name = namespace + "\\" + cls.group(2)
        methods = {m["name"]: m for m in php_methods(source)}
        classes[name] = {
            "class": name, "path": path, "sha256": digest(source.encode()),
            "declaration_type": cls.group(1),
            "parent": resolve(cls.group(3)) if cls.group(3) else None,
            "traits": traits, "methods": methods, "source": source,
        }
    return classes


def lineage(name: str, classes: dict) -> list[str]:
    if name not in classes:
        return []
    result = [name]
    for trait in classes[name]["traits"]:
        if trait in classes:
            result.extend(lineage(trait, classes))
    parent = classes[name]["parent"]
    if parent in classes:
        result.extend(lineage(parent, classes))
    return list(dict.fromkeys(result))


def view_key(path: str) -> str:
    return path.removeprefix("backend/resources/views/").removesuffix(".blade.php").replace("/", ".").replace("⚡", "")


def resolve_view(name: str, views: dict) -> str | None:
    name = name.replace("layouts::", "layouts.").replace("pages::", "pages.")
    return views.get(name)


def literal_views(source: str) -> list[str]:
    return sorted(set(re.findall(r"(?:\bview|->layout|\b(?:loginView|registerView|requestPasswordResetLinkView|resetPasswordView|confirmPasswordView|verifyEmailView|twoFactorChallengeView))\s*\(\s*['\"]([^'\"]+)['\"]", source)))


def line_hits(source: str, terms: list[str]) -> list[dict]:
    return [
        {"line": i, "text": text.strip()}
        for i, text in enumerate(source.splitlines(), 1)
        if any(term in text for term in terms)
    ]


def state_profile(source: str, family: str, field_blocked: bool) -> dict:
    signals = {
        "loading": ["wire:loading", "placeholder", "defer", "lazy"],
        "empty": ["@empty", "empty-state", "isEmpty()", "=== []", "count() === 0"],
        "error": ["@error", "filterError", "errorCode", "DomainError", "errors->", "$message"],
        "validation": ["validate(", "ValidationException", "@error", "validation"],
        "permission": ["authorize", "allows(", "sitesWith(", "canWrite", "canManage", "403"],
        "pending": ["pending", "lookup(", "requestKey", "request_key", "confirmedInput"],
        "stale": ["STALE", "stale", "expectedVersion", "expected_version"],
        "null_or_missing": ["??", "=== null", "is_null(", "missing_cost", "unknown"],
        "success": ["Flux::toast", "success", "result", "redirect(", "redirectRoute("],
    }
    observed = {state: sum(term in source for term in terms) for state, terms in signals.items()}
    return {
        "profile": "field_denial" if field_blocked else family,
        "required_plan_states": ["403_initial", "403_signed_snapshot", "no_field_command"] if field_blocked else ["full", "loading", "empty", "error", "permission"],
        "source_signals": {state: count for state, count in observed.items() if count},
        "conditional_test_states": [state for state in ["validation", "pending", "stale", "null_or_missing", "success"] if observed[state]],
        "interpretation": "Signals are source candidates; full/empty/error and transaction fixtures must be executed before claiming runtime coverage.",
    }


def capture(revision: str, output: Path) -> dict:
    revision, files = snapshot(revision)
    old = json.loads(files["docs/crm-ui-rebuild/inventory.json"])
    classes = php_classes(files)
    views = {view_key(p): p for p in files if p.startswith("backend/resources/views/") and p.endswith(".blade.php")}
    edges = defaultdict(list)
    references = defaultdict(list)
    unresolved = []

    def edge(consumer: str, name: str, kind: str, line: int):
        path = resolve_view(name, views)
        record = {"consumer": consumer, "kind": kind, "line": line, "expression": name}
        if path:
            edges[consumer].append(path)
            references[path].append(record)
        else:
            unresolved.append(record)

    for path, source in files.items():
        if not (path.endswith(".blade.php") or path.startswith(("backend/app/", "backend/routes/"))):
            continue
        for match in re.finditer(r"(?:(?<!::)\bview|->layout|@include(?:If|When|Unless)?|@extends|@component)\s*\(\s*['\"]([^'\"]+)['\"]", source):
            edge(path, match.group(1), "literal_view_or_layout", source.count("\n", 0, match.start()) + 1)
        for match in re.finditer(r"<x-([\w.:-]+)", source):
            name = match.group(1)
            if name == "slot" or name.startswith("slot:"):
                continue  # Named slots are Blade syntax, not missing views.
            key = name.replace("::", ".") if "::" in name else "components." + name
            edge(path, key, "blade_component", source.count("\n", 0, match.start()) + 1)
        for match in re.finditer(r"<livewire:([\w.:-]+)", source):
            if "::" in match.group(1):
                edge(path, match.group(1).replace("::", "."), "single_file_livewire_component", source.count("\n", 0, match.start()) + 1)
                continue
            name = "App\\Livewire\\" + "\\".join("".join(x.title() for x in part.split("-")) for part in match.group(1).split("."))
            if name in classes:
                edges[path].append(classes[name]["path"])
            else:
                unresolved.append({"consumer": path, "kind": "livewire_component", "expression": match.group(1)})

    # Shared render() lives in base classes for catalog, identity, transfer and
    # money workflows. Recording these edges makes inherited consumers explicit.
    for name, cls in classes.items():
        for ancestor in lineage(name, classes)[1:]:
            edges[cls["path"]].append(classes[ancestor]["path"])

    # Fortify resolves these templates in callbacks, not Route::view.
    auth_views = {
        "login": "pages.auth.login", "password.request": "pages.auth.forgot-password",
        "password.reset": "pages.auth.reset-password", "password.confirm": "pages.auth.confirm-password",
    }
    page_views = {"profile.edit": "pages.settings.profile", "security.edit": "pages.settings.security", "appearance.edit": "pages.settings.appearance"}
    defaults = {"crm.cash-handovers.create": {"decision": "create"}, "crm.cutovers.prepare": {"decision": "prepare"}, "crm.return-financial-resolutions.return-register": {"kind": "RETURN"}, "crm.return-financial-resolutions.void-register": {"kind": "VOID"}}
    family = lambda name: "report" if name.startswith(("crm.reports.", "dashboard")) else "decision" if any(x in name for x in [".decision", ".approve", ".form", ".prepare", ".apply", ".cancel", ".close"]) else "management_form" if name.endswith((".create", ".edit")) else "record" if name.endswith(".show") else "listing"
    class_records, route_variants, root_views = {}, [], {}
    single_file_contracts = {}
    permission_words = set()
    for path, source in files.items():
        if path.startswith("backend/database/seeders/"):
            permission_words.update(x for _, x in LITERAL.findall(source) if re.fullmatch(r"[a-z][a-z0-9.-]+\.[a-z][a-z0-9.-]+", x))
    for name, cls in classes.items():
        if not name.startswith("App\\Livewire\\"):
            continue
        ancestors = lineage(name, classes)
        effective = {}
        for ancestor in ancestors:
            for method, data in classes[ancestor]["methods"].items():
                effective.setdefault(method, {**data, "declared_in": ancestor, "path": classes[ancestor]["path"]})
        combined = "\n".join(classes[a]["source"] for a in ancestors)
        public = []
        for method, data in sorted(effective.items()):
            if data["visibility"] != "public":
                continue
            lifecycle = method in LIFECYCLE or method.startswith(("updated", "updating", "boot", "hydrate", "dehydrate"))
            unconditional = bool(re.match(r"[^\{]*\{\s*OfficeChannel::fieldOnly\(\);", data["source"], re.S))
            public.append({
                "name": method, "declared_in": data["declared_in"], "source": data["path"] + ":" + str(data["line"]),
                "kind": "lifecycle_or_reactive_hook" if lifecycle else "public_method_review_surface",
                "direct_field_denial": unconditional,
                "office_guard_call_present": "OfficeChannel::fieldOnly()" in data["source"] or "assertOffice" in data["source"],
                "runtime_verification": "not_run",
            })
        render = effective.get("render")
        declared_views = literal_views(render["source"]) if render else []
        read_views = [resolve_view(v, views) for v in declared_views]
        class_records[name] = {
            "source": cls["path"], "source_sha256": cls["sha256"],
            "declaration_type": cls["declaration_type"],
            "lineage": ancestors, "render_declared_in": render["declared_in"] if render else None,
            "render_views": [p for p in read_views if p],
            "render_view_expressions": declared_views,
            "field_only_trait": "App\\Livewire\\Concerns\\RequiresFieldApp" in ancestors,
            "public_methods": public,
            "public_properties": [
                {**prop, "declared_in": a, "source": classes[a]["path"]}
                for a in ancestors for prop in public_properties(classes[a]["source"])
            ],
            "literal_permission_candidates": sorted(set(x for _, x in LITERAL.findall(combined) if x in permission_words)),
            "guard_evidence": [
                {"path": classes[a]["path"], **hit}
                for a in ancestors for hit in line_hits(classes[a]["source"], ["OfficeChannel::fieldOnly", "assertOffice", "use RequiresFieldApp"])
            ],
            "mode_literals": sorted(set(re.findall(r"\b(?:STOCK_ONLY|STOCK_AND_CASH)\b", combined))),
            "document_status_literals": sorted(set(x for _, x in LITERAL.findall(combined) if re.fullmatch(r"[A-Z][A-Z_]{2,30}", x))),
            "state_assessment": "source_only; modes/statuses are candidates, not a substitute for domain fixture verification",
        }

    for name, path in views.items():
        source = files[path]
        if not re.search(r"new\s+(?:#\[[^\]]*\]\s*)*class\s+extends\s+Component", source):
            continue
        single_file_contracts[name] = {
            "source": path, "sha256": digest(source.encode()),
            "registration_name": name.replace("pages.", "pages::", 1),
            "public_properties": public_properties(source),
            "public_methods": [
                {"name": m["name"], "line": m["line"],
                 "kind": "lifecycle_or_reactive_hook" if m["name"] in LIFECYCLE else "public_method_review_surface",
                 "runtime_verification": "not_run"}
                for m in php_methods(source) if m["visibility"] == "public"
            ],
            "external_layout_note": "Default Livewire full-page layout is vendor/config dependent; source reachability does not certify the resolved runtime layout.",
            "feature_guards": line_hits(source, ["Features::", "Fortify::", "canManage", "abort_"]),
            "feature_verification": "source_only; disabled feature markup/methods must remain unreachable under current config",
        }

    def closure(starts: list[str]) -> list[str]:
        todo, seen = starts[:], set()
        while todo:
            path = todo.pop()
            if path in seen:
                continue
            seen.add(path)
            todo.extend(edges[path])
        return sorted(seen)

    for route in old["routes"]:
        name = route["name"]
        class_name = route["action"].split("@", 1)[0]
        starts = []
        if class_name in classes:
            starts.append(classes[class_name]["path"])
        if name == "dashboard":
            starts.append(views["dashboard"])
        if name in auth_views:
            starts.append(views[auth_views[name]])
        if name in page_views:
            starts.append(views[page_views[name]])
        reachable_sources = closure(starts)
        descendants = [p for p in reachable_sources if p.endswith(".blade.php")]
        root_views[name] = descendants
        variants = route.get("variants", [])
        parameters = defaultdict(list)
        for variant in variants:
            parameters[variant["parameter"]].append(variant)
        products = list(itertools.product(*parameters.values())) if parameters else [()]
        for product in products:
            args = {v["parameter"]: v["value"] for v in product} | defaults.get(name, {})
            channel = next((v["channel"] for v in product), route["channel"])
            body = "\n".join(files[p] for p in descendants)
            if class_name in class_records:
                body += "\n" + "\n".join(classes[a]["source"] for a in class_records[class_name]["lineage"])
            route_variants.append({
                "id": name + ("[" + ",".join(k + "=" + v for k, v in sorted(args.items())) + "]" if args else ""),
                "route_name": name, "uri": route["uri"], "kind": route["kind"],
                "parameters": args, "channel": channel, "owner_wave": route["owner_wave"],
                "livewire_contract": class_name if class_name in class_records else None,
                "single_file_livewire_contract": page_views.get(name) if page_views.get(name) in single_file_contracts else None,
                "inherited_or_embedded_livewire_source_contracts": sorted(c for c, data in class_records.items() if data["source"] in reachable_sources),
                "middleware": route["middleware"], "constraints": route["constraints"],
                "reachable_views": descendants,
                "role_profile": "guest_auth" if name in auth_views else "authenticated_office_acl" if route["kind"] == "screen" else "endpoint_acl",
                "mode_requirement": "STOCK_ONLY/STOCK_AND_CASH only where the document/domain supports each; exact fixture matrix required",
                "source_mode_literals": class_records.get(class_name, {}).get("mode_literals", []),
                "source_permission_candidates": class_records.get(class_name, {}).get("literal_permission_candidates", []),
                "channel_evidence": class_records.get(class_name, {}).get("guard_evidence", []),
                "state_profile": state_profile(body, family(name), channel == "field_blocked_office"),
                "verification": "source_resolved_not_runtime_verified",
            })

    routes_by_view = defaultdict(list)
    for variant in route_variants:
        for path in variant["reachable_views"]:
            routes_by_view[path].append(variant["id"])
    view_records = []
    original_owners = {v["path"]: v["owner_wave"] for v in old["views"]}
    for name, path in sorted(views.items()):
        source = files[path]
        feature = None
        if name in {"pages.auth.register", "pages.auth.verify-email", "pages.auth.two-factor-challenge", "pages.settings.two-factor-setup-modal", "pages.settings.two-factor.recovery-codes"}:
            feature = "conditional_auth_feature_currently_disabled; retain disabled state"
        consumer_status = "reachable_from_route_source" if routes_by_view[path] else "referenced_by_source_without_resolved_route" if references[path] else "no_static_consumer_found_requires_runtime_audit"
        if path.startswith("backend/resources/views/errors/"):
            consumer_status = "framework_error_renderer"
        view_records.append({
            "path": path, "sha256": digest(source.encode()), "view_name": name,
            "owner_wave": original_owners[path],
            "consumer_status": consumer_status, "direct_consumers": references[path],
            "route_variant_consumers": sorted(routes_by_view[path]),
            "feature_condition": feature,
            "forms": form_contract(source),
            "wire_action_expressions": sorted(set(h["value"] for h in hook_contract(source) if h["attribute"].startswith(("wire:click", "wire:submit", "wire:change", "wire:keydown")) and isinstance(h["value"], str))),
            "dynamic_expressions": [
                {"line": i, "text": text.strip()}
                for i, text in enumerate(source.splitlines(), 1)
                if re.search(r"@include[^\(]*\(\s*\$|<x-dynamic|<livewire:dynamic|:component=", text)
            ],
            "render_verification": "not_run",
        })
    contract_views = [{"path": path, "sha256": digest(files[path].encode()), "hooks": hook_contract(files[path])} for path in sorted(views.values())]
    semantic_paths = [
        "backend/resources/js/app.js", "backend/resources/js/money-input.js", "backend/resources/js/navigation-feedback.js",
        "backend/resources/views/components/crm/financial-command.blade.php",
        "backend/app/Livewire/Payments/FinancialCommandForm.php",
        "backend/app/Livewire/Concerns/RequiresFieldApp.php", "backend/app/Support/Crm/OfficeChannel.php",
        "backend/app/Support/Display/MoneyFormatter.php",
        "backend/resources/views/components/crm/money-input.blade.php",
    ]
    common = {
        "schema_version": VERSION, "source_revision": revision,
        "scope": "static source baseline; no application boot, HTTP, SQL or runtime ACL/state verification",
        "database_queries": 0,
    }
    registration_paths = ["backend/routes", "backend/config/fortify.php", "backend/app/Providers/FortifyServiceProvider.php"]
    registration_diff = git("diff", "--name-only", old["route_metadata_provenance"]["source_revision"], revision, "--", *registration_paths).decode().splitlines()
    result = {
        **common, "route_metadata_provenance": {**old["route_metadata_provenance"],
            "checked_at_revision": revision, "registration_files_unchanged_at_current_revision": not registration_diff,
            "changed_registration_files": registration_diff,
            "runtime_route_list_at_current_revision": "not_run; template identity inherited from historic route-list only when source registration hashes match"},
        "input_sha256": {path: digest(source.encode()) for path, source in sorted(files.items()) if path.startswith(("backend/routes/", "backend/config/fortify", "backend/app/Providers/Fortify"))},
        "role_profiles": {
            "authenticated_office_acl": {
                "subjects": ["manager", "leader", "staff", "restricted_assigned_site", "inactive_or_revoked"],
                "rule": "Role names are test subjects, never access grants. Evaluate current global/site permissions + document ACL + state on server; no source-only PASS.",
                "checks": ["aggregate_authorized_sites", "local_site_filter", "unassigned_site_denial", "no_private_snapshot_leak", "revoked_access"],
            },
            "guest_auth": {"subjects": ["guest", "active_account", "inactive_account"], "checks": ["redirect", "validation", "csrf", "rate_limit", "session_expired"], "rule": "Do not enable disabled register/verification/2FA/passkey features"},
            "endpoint_acl": {"checks": ["private_download_authorization", "same_filter_scope", "correct_status_or_json_envelope"]},
        },
        "route_templates": len(old["routes"]), "expanded_route_variants": len(route_variants),
        "route_variants": route_variants, "livewire_classes": class_records,
        "single_file_livewire_contracts": single_file_contracts,
        "post_transport": {
            "livewire": "Source public method + wire action inventory is recorded per class/view. Vendor Livewire POST registration, middleware and signed-snapshot dispatch require runtime verification; no literal endpoint is assumed.",
            "browser_forms": "Every source form target/method appears in views[].forms, including Fortify login/reset/confirm/logout and conditional auth forms. Vendor POST alias registration is not certified by this source snapshot.",
            "api": "Flutter API registrations are outside this office screen inventory; do not derive office access grants from API route presence.",
        },
        "views": view_records,
        "unresolved_reference_candidates": unresolved,
        "follow_up": [
            "Execute RW00.03 browser baseline and role/state/mode fixtures; this artifact cannot prove runtime state coverage.",
            "Framework Flux/vendor components and dynamic route/query/permission branches require browser/Feature/API checks.",
            "Public method list is a review surface, not a promise Livewire may invoke lifecycle/computed methods as commands.",
            "Candidate unreferenced views are not certified unused; search framework callbacks and conditional features before retirement.",
            "Default full-page SFC layouts, Flux dynamic icon overrides and inherited render branches require runtime resolution; their source candidates are retained.",
        ],
    }
    dom = {
        **common, "views": contract_views,
        "semantic_contracts": [{"path": path, "sha256": digest(files[path].encode()),
                                "check": "hook_parity_and_runtime" if path.endswith(".blade.php") else "source_checksum"} for path in semantic_paths],
        "mandatory_behavior": [
            "OfficeChannel rejects field-only initial and hydrated/signed-snapshot commands and uploads.",
            "Server ACL/scoped data never delegated to hidden presentation controls.",
            "Financial pending lookup/retry preserves request key and canonical payload; stale requires a fresh review.",
            "Money input uses decimal strings, IME/paste/caret and canonical Livewire synchronization.",
            "Navigation pending feedback, skip-link and crm-main-content focus work before/after response.",
            "Private image/export endpoints remain private; null/negative/as-of/cost-as-of meanings remain intact.",
        ],
        "checker": "scripts/ui/office-contracts.py check --mapping docs/crm-ui-rebuild/presentation-mapping.json",
    }
    output.mkdir(parents=True, exist_ok=True)
    (output / "route-state-matrix.json").write_text(json.dumps(result, ensure_ascii=False, indent=2) + "\n")
    (output / "dom-contract.json").write_text(json.dumps(dom, ensure_ascii=False, indent=2) + "\n")
    inputs = {**common, "files": {path: digest(source.encode()) for path, source in sorted(files.items())}}
    (output / "source-inputs.json").write_text(json.dumps(inputs, ensure_ascii=False, indent=2) + "\n")
    manifest = {**common,
        "capture_command": f"python3 scripts/ui/office-contracts.py capture --revision {revision}",
        "generator_sha256": digest(Path(__file__).read_bytes()),
        "artifacts": {name: digest((output / name).read_bytes()) for name in ["route-state-matrix.json", "dom-contract.json", "source-inputs.json"]},
        "runtime_evidence": {"verification": "not_run_by_source_capture", "scope": "no browser, no HTTP, no Artisan, no database", "completion_gate": "Attach separately versioned runtime role/state/mode/route evidence and its checksum; source capture alone cannot close RW00.04/05."},
    }
    (output / "manifest.json").write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + "\n")
    return {
        "source_revision": revision, "route_templates": len(old["routes"]),
        "route_variants": len(route_variants), "livewire_classes": len(class_records),
        "livewire_declaration_types": dict(Counter(c["declaration_type"] for c in class_records.values())),
        "view_count": len(view_records), "view_status_counts": dict(Counter(v["consumer_status"] for v in view_records)),
        "single_file_livewire_components": len(single_file_contracts),
        "public_methods_including_inheritance": sum(len(c["public_methods"]) for c in class_records.values()),
        "unresolved_reference_candidates": len(unresolved),
        "hooks": sum(h["count"] for v in contract_views for h in v["hooks"]),
        "runtime_verified": False,
    }


def check(baseline: Path, mapping_path: Path, only: list[str]) -> dict:
    baseline_data = json.loads(baseline.read_text())
    mapping = json.loads(mapping_path.read_text()) if mapping_path.exists() else {"views": {}}
    failures, reviewed, checked = [], [], 0
    if mapping.get("source_revision") not in {None, baseline_data["source_revision"]}:
        failures.append({"reason": "Migration map references a different baseline revision"})
    cache = {}
    for view in baseline_data["views"]:
        source_path = view["path"]
        if only and not any(source_path.startswith(prefix) for prefix in only):
            continue
        spec = mapping.get("views", {}).get(source_path, {})
        targets = spec.get("targets", [source_path])
        expected = Counter({(h["attribute"], json.dumps(h["value"], ensure_ascii=False)): h["count"] for h in view["hooks"]})
        observed = Counter()
        for target in targets:
            path = ROOT / target
            if not path.is_file():
                failures.append({"source": source_path, "target": target, "reason": "Mapped presentation source missing"})
                continue
            if target not in cache:
                cache[target] = hook_contract(path.read_text())
            observed.update({(h["attribute"], json.dumps(h["value"], ensure_ascii=False)): h["count"] for h in cache[target]})
        missing = expected - observed
        for change in spec.get("reviewed_changes", []):
            required = ["attribute", "value", "count", "reason", "behavior_evidence", "disposition"]
            if any(not change.get(key) for key in required):
                failures.append({"source": source_path, "reason": "Incomplete reviewed-change entry", "entry": change})
                continue
            key = change["attribute"], json.dumps(change["value"], ensure_ascii=False)
            count = int(change["count"])
            if count > missing[key]:
                failures.append({"source": source_path, "reason": "Reviewed change exceeds missing contract count", "entry": change})
                continue
            # A review is evidence only if its named artifact exists. It still
            # remains visible in output; this checker never certifies behavior.
            if not (ROOT / change["behavior_evidence"].split(":", 1)[0]).is_file():
                failures.append({"source": source_path, "reason": "Behavior evidence path missing", "entry": change})
                continue
            missing[key] -= count
            reviewed.append({"source": source_path, **change})
        missing = +missing
        if missing:
            failures.append({"source": source_path, "targets": targets, "missing": [{"attribute": k[0], "value": json.loads(k[1]), "count": n} for k, n in sorted(missing.items())]})
        checked += 1
    semantic_checked, semantic_changes = 0, []
    for entry in baseline_data["semantic_contracts"]:
        if entry["check"] != "source_checksum" or (only and not any(entry["path"].startswith(prefix) for prefix in only)):
            continue
        semantic_checked += 1
        path = ROOT / entry["path"]
        actual = digest(path.read_bytes()) if path.is_file() else None
        if actual == entry["sha256"]:
            continue
        review = mapping.get("semantic_reviews", {}).get(entry["path"], {})
        if not review.get("reason") or review.get("reviewed_sha256") != actual or not review.get("behavior_evidence") or not (ROOT / review["behavior_evidence"].split(":", 1)[0]).is_file():
            failures.append({"source": entry["path"], "reason": "Behavior source changed; explicit review and behavior evidence required", "baseline_sha256": entry["sha256"], "current_sha256": actual})
        semantic_changes.append({"source": entry["path"], "baseline_sha256": entry["sha256"], "current_sha256": actual, "review": review})
    return {
        "status": "FAIL" if failures else "PASS", "scope": "source hook parity only; no runtime/auth/transaction guarantee",
        "baseline_revision": baseline_data["source_revision"], "checked_views": checked,
        "semantic_source_files_checked": semantic_checked, "semantic_source_changes": semantic_changes,
        "reviewed_changes": reviewed, "failures": failures,
        "mandatory_next_checks": baseline_data["mandatory_behavior"],
    }


def verify_manifest(manifest_path: Path) -> dict:
    manifest = json.loads(manifest_path.read_text())
    failures = []
    for name, expected in manifest["artifacts"].items():
        path = manifest_path.parent / name
        actual = digest(path.read_bytes()) if path.is_file() else None
        if actual != expected:
            failures.append({"artifact": name, "expected_sha256": expected, "actual_sha256": actual})
    return {"status": "FAIL" if failures else "PASS", "scope": "versioned source artifact checksum only; runtime evidence is separate",
            "source_revision": manifest["source_revision"], "artifacts_checked": len(manifest["artifacts"]), "failures": failures,
            "runtime_evidence": manifest["runtime_evidence"]}


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    sub = parser.add_subparsers(dest="command", required=True)
    create = sub.add_parser("capture", help="Capture from immutable Git revision; never working-tree UI")
    create.add_argument("--revision", required=True)
    create.add_argument("--output", default=BASE_DIR)
    verify = sub.add_parser("check", help="Compare presentation wiring with explicit migration map")
    verify.add_argument("--baseline", default=DEFAULT_BASELINE)
    verify.add_argument("--mapping", default=DEFAULT_MAPPING)
    verify.add_argument("--only", action="append", default=[])
    integrity = sub.add_parser("verify-manifest", help="Verify immutable source snapshot artifact checksums")
    integrity.add_argument("--manifest", default=BASE_DIR + "/manifest.json")
    args = parser.parse_args()
    if args.command == "capture":
        result = capture(args.revision, ROOT / args.output)
    elif args.command == "verify-manifest":
        result = verify_manifest(ROOT / args.manifest)
    else:
        result = check(ROOT / args.baseline, ROOT / args.mapping, args.only)
    print(json.dumps(result, ensure_ascii=False, indent=2))
    return int(result.get("status") == "FAIL")


if __name__ == "__main__":
    sys.exit(main())
