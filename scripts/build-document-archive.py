#!/usr/bin/env python3
"""Rebuild the contest-only ZIP using byte-identical PDFs listed in the manifest."""
import hashlib
import json
from pathlib import Path
import zipfile

root = Path(__file__).resolve().parents[1]
docs = root / 'assets' / 'docs'
manifest = json.loads((docs / 'manifest.json').read_text())
# Validate every input before opening/truncating the output.
inputs = []
for item in manifest['contest']:
    content = (docs / item['file']).read_bytes()
    if len(content) != item['bytes'] or hashlib.sha256(content).hexdigest() != item['sha256']:
        raise ValueError(f"PDF differs from supplied original: {item['file']}")
    inputs.append((item['file'], content))
with zipfile.ZipFile(docs / 'contest-2027.zip', 'w', compression=zipfile.ZIP_DEFLATED) as archive:
    for name, content in inputs:
        info = zipfile.ZipInfo(name, date_time=(2026, 1, 1, 0, 0, 0))
        info.compress_type = zipfile.ZIP_DEFLATED
        info.external_attr = 0o644 << 16
        archive.writestr(info, content)
print(f'assets/docs/contest-2027.zip: {len(inputs)} original PDFs')
