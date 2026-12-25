"""Compare documented OpenAPI methods and paths with Laravel's implemented routes.

Run from backend/: python scripts/check_api_contract.py
This intentionally reads the stable indentation emitted by docs/api/openapi.yaml.
"""

import json
import re
import subprocess
from pathlib import Path

root = Path(__file__).resolve().parents[1]
source = (root / "docs/api/openapi.yaml").read_text(encoding="utf-8")
routes = json.loads(
    subprocess.check_output(
        ["php", "artisan", "route:list", "--path=api/v1", "--json"],
        cwd=root,
        text=True,
    )
)

actual = {
    (method.lower(), "/" + row["uri"].removeprefix("api/v1/").strip("/"))
    for row in routes
    for method in row["method"].split("|")
    if method != "HEAD"
}
documented = set()
path = None
in_paths = False
for line in source.splitlines():
    if line == "paths:":
        in_paths = True
        continue
    if line == "components:":
        in_paths = False
    if not in_paths:
        continue
    match = re.fullmatch(r"  (/[^:]+):", line)
    if match:
        path = match.group(1)
        continue
    match = re.fullmatch(r"    (get|post|patch|put|delete):", line)
    if match and path and path != "/sanctum/csrf-cookie":
        documented.add((match.group(1), path))

missing = sorted(actual - documented)
stale = sorted(documented - actual)
if missing or stale:
    for method, route in missing:
        print(f"Undocumented Laravel route: {method.upper()} {route}")
    for method, route in stale:
        print(f"OpenAPI route not implemented: {method.upper()} {route}")
    raise SystemExit(1)
print(f"API contract covers all {len(actual)} Laravel operations.")
