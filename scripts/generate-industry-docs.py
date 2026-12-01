#!/usr/bin/env python3
"""Generates docs/industry-configuration/<code>.md from the industry template JSON files.
Run after changing a template:  python3 scripts/generate-industry-docs.py"""
import json, pathlib

ROOT = pathlib.Path(__file__).resolve().parents[1]
SRC = ROOT / 'backend/resources/templates'
OUT = ROOT / 'docs/industry-configuration'
OUT.mkdir(parents=True, exist_ok=True)

def tree(nodes, depth=0, out=None):
    out = [] if out is None else out
    for n in nodes:
        out.append(f"{'  ' * depth}- `{n.get('code', '')}` {n['name']} *({n.get('level', '').replace('_', ' ')})*")
        tree(n.get('children', []), depth + 1, out)
    return out

index = []
for f in sorted(SRC.glob('*/*.json')):
    t = json.loads(f.read_text())
    code, name = t['code'], t['name']
    L = [f"# {name} (`{code}` v{t['version']})", "", "_Generated from `backend/resources/templates/%s/%s` by `scripts/generate-industry-docs.py` — edit the template, not this page._" % (code, f.name), "", t.get('description', ''), ""]
    if code != 'generic':
        L += ["Applied on top of the **generic** template: everything below adds to or renames the generic configuration.", ""]
    L += [f"- **Regulated industry:** {'yes — AI may not state safety, GMP/regulatory compliance, product release or medical verdicts; such text is phrased as *potential observation for review*.' if t.get('regulated') else 'no'}"]
    if t.get('methodologies'):
        L += [f"- **Methodologies offered first:** {', '.join('`%s`' % m for m in t['methodologies'])}"]
    L.append("")
    if t.get('terminology'):
        L += ["## Terminology", "", "| Concept | Singular | Plural |", "| --- | --- | --- |"]
        L += [f"| {k} | {v.get('one', '')} | {v.get('other', '')} |" for k, v in t['terminology'].items()]
        L.append("")
    for sec, title in (('org_levels', 'Organisation hierarchy levels'), ('process_levels', 'Process hierarchy levels')):
        if t.get(sec):
            L += [f"## {title}", "", "| Code | Name | Placed under | Capturable |", "| --- | --- | --- | --- |"]
            L += [f"| `{l['code']}` | {l['name']} | {', '.join(l.get('parents', [])) or 'top level'} | {'yes' if l.get('capturable') else ''} |" for l in t[sec]]
            L.append("")
    if t.get('classification_schemes'):
        L += ["## Classifications", ""]
        for s in t['classification_schemes']:
            vals = ', '.join(f"{v['label']}" + (f" _({v['semantic']})_" if v.get('semantic') else '') for v in s.get('values', []))
            L.append(f"- **{s['name']}** (`{s['code']}`): {vals}")
        L.append("")
    if t.get('custom_fields'):
        L += ["## Custom fields", "", "| Entity | Field | Type |", "| --- | --- | --- |"]
        L += [f"| {c['entity']} | {c['label']} (`{c['key']}`) | {c['type']}{(': ' + ', '.join(map(str, c['options']))) if c.get('options') else ''} |" for c in t['custom_fields']]
        L.append("")
    if t.get('kpis'):
        L += ["## KPI definitions", "", "| Code | Name | Formula | Unit | Methodologies | Target / warning / critical |", "| --- | --- | --- | --- | --- | --- |"]
        L += [f"| `{k['code']}` | {k['name']} | `{k['formula']}` | {k.get('unit') or ''} | {', '.join(k.get('methodologies') or ['all'])} | {k.get('target', '—')} / {k.get('warning', '—')} / {k.get('critical', '—')} |" for k in t['kpis']]
        L.append("")
    if t.get('report_templates'):
        L += ["## Report templates", ""]
        L += [f"- **{r['name']}** (`{r['code']}`, {r.get('scope', 'study')}): " + ' → '.join(s['type'] for s in r.get('sections', [])) for r in t['report_templates']]
        L.append("")
    if t.get('process_library'):
        L += ["## Process library", "", "Imported per organization from *Process library → Import from industry library*.", ""] + tree(t['process_library']) + [""]
    if t.get('ai_context'):
        L += ["## AI context", "", t['ai_context'].get('domain_notes', ''), ""]
        for g in t['ai_context'].get('glossary', []):
            L.append(f"- **{g['term']}** — {g['meaning']}")
        L.append("")
    (OUT / f"{code}.md").write_text("\n".join(L))
    index.append((code, name, t.get('regulated', False), t.get('description', '')))

print("\n".join(f"{c}: {n}" for c, n, *_ in index))
