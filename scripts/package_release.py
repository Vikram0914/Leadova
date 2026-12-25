"""Create reviewed source archives for private deployment; never publish the ZIPs."""

from __future__ import annotations

import hashlib
import json
import re
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile


ROOT = Path(__file__).resolve().parents[1]
OUTPUT = ROOT / "release"
INCLUDE = {
    "frontend": [
        "src", "public", "next.config.ts", "package.json", "package-lock.json",
        "tsconfig.json", "components.json", "eslint.config.mjs", "next-env.d.ts",
    ],
    "backend": [
        "app", "bootstrap/app.php", "bootstrap/providers.php", "config",
        "database/migrations", "routes", "resources", "public/index.php",
        "public/.htaccess", "public/robots.txt", "public/favicon.ico",
        "artisan", "composer.json", "composer.lock",
    ],
}
FORBIDDEN_PARTS = {".git", "node_modules", "vendor", ".next", "tests", "test", "cache", "logs"}
FORBIDDEN_SUFFIXES = {".zip", ".7z", ".rar", ".tar", ".gz", ".bak", ".sql", ".sqlite", ".map", ".pem", ".key", ".log"}
SECRET_PATTERNS = [
    re.compile(rb"AIza[0-9A-Za-z_-]{30,}"),
    re.compile(rb"(?:sk_live_|ghp_|gho_|github_pat_)[0-9A-Za-z_-]{16,}"),
]


def files_for(name: str) -> list[Path]:
    base = ROOT / name
    files: list[Path] = []
    for entry in INCLUDE[name]:
        path = base / entry
        if not path.exists():
            raise SystemExit(f"Required release path missing: {name}/{entry}")
        files.extend(path.rglob("*") if path.is_dir() else [path])
    result = []
    for path in sorted(set(files)):
        if not path.is_file():
            continue
        relative = path.relative_to(base)
        if name == "backend" and relative.as_posix() == "resources/views/welcome.blade.php":
            print(f"Excluded development page: {name}/{relative}")
            continue
        if any(part.lower() in FORBIDDEN_PARTS or part.lower().startswith(".env") for part in relative.parts):
            print(f"Excluded forbidden path: {name}/{relative}")
            continue
        if path.suffix.lower() in FORBIDDEN_SUFFIXES:
            print(f"Excluded forbidden file: {name}/{relative}")
            continue
        if path.is_symlink():
            raise SystemExit(f"Symlink in release: {name}/{relative}")
        data = path.read_bytes()
        if any(pattern.search(data) for pattern in SECRET_PATTERNS):
            raise SystemExit(f"Possible hardcoded secret in release: {name}/{relative}")
        result.append(path)
    return result


def main() -> None:
    OUTPUT.mkdir(exist_ok=True)
    for name in INCLUDE:
        files = files_for(name)
        manifest = []
        archive_path = OUTPUT / f"leadova-{name}-source.zip"
        with ZipFile(archive_path, "w", ZIP_DEFLATED) as archive:
            license_data = (ROOT / "LICENSE").read_bytes()
            archive.writestr("LICENSE", license_data)
            manifest.append({"path": "LICENSE", "bytes": len(license_data), "sha256": hashlib.sha256(license_data).hexdigest()})
            for path in files:
                relative = path.relative_to(ROOT / name).as_posix()
                data = path.read_bytes()
                archive.writestr(relative, data)
                manifest.append({"path": relative, "bytes": len(data), "sha256": hashlib.sha256(data).hexdigest()})
        manifest_path = OUTPUT / f"leadova-{name}-manifest.json"
        manifest_path.write_text(json.dumps(manifest, indent=2) + "\n", encoding="utf-8")
        print(f"{archive_path}: {len(manifest)} reviewed files; inspect {manifest_path} before upload")


if __name__ == "__main__":
    main()
