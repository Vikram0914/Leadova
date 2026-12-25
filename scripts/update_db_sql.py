"""Maintain the db.sql snapshot generated from a migrated MySQL database.

Usage:
    python scripts/update_db_sql.py --dump db.sql.generated
    python scripts/update_db_sql.py --check

The dump must come from a disposable MySQL 8 database after all Laravel
migrations have run. This script does not run migrations or connect to a database.
"""

from __future__ import annotations

import argparse
import hashlib
import re
from pathlib import Path


ROOT = Path(__file__).resolve().parents[1]
MIGRATIONS = ROOT / "backend" / "database" / "migrations"
SNAPSHOT = ROOT / "db.sql"


def migration_fingerprint() -> str:
    digest = hashlib.sha256()
    for migration in sorted(MIGRATIONS.glob("*.php")):
        digest.update(migration.name.encode("utf-8"))
        digest.update(b"\0")
        digest.update(migration.read_bytes().replace(b"\r\n", b"\n"))
        digest.update(b"\0")
    return digest.hexdigest()


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    action = parser.add_mutually_exclusive_group(required=True)
    action.add_argument("--dump", type=Path, help="Schema-only mysqldump of a fully migrated disposable MySQL 8 database")
    action.add_argument("--check", action="store_true", help="Check that db.sql matches the migration fingerprint")
    args = parser.parse_args()
    fingerprint = migration_fingerprint()

    if args.check:
        snapshot = SNAPSHOT.read_text(encoding="utf-8")
        if f"-- Migrations SHA-256: {fingerprint}" not in snapshot:
            parser.error("db.sql is stale: regenerate it after applying all migrations")
        print("db.sql matches the current migration fingerprint")
        return

    dump = args.dump.read_text(encoding="utf-8").replace("\r\n", "\n").strip() + "\n"
    table_count = len(re.findall(r"^CREATE TABLE `[^`]+` \(", dump, flags=re.MULTILINE))
    if table_count < 50 or re.search(r"^INSERT INTO |^REPLACE INTO |^DROP TABLE ", dump, flags=re.MULTILINE):
        parser.error("expected a complete schema-only dump without data or DROP TABLE statements")
    if "leadova_schema" in dump:
        parser.error("the disposable database name must not appear in the snapshot")

    header = (
        "-- Leadova MySQL 8.4 schema snapshot generated from Laravel migrations.\n"
        f"-- Migrations SHA-256: {fingerprint}\n"
        f"-- Tables: {table_count} (including Laravel infrastructure and migrations).\n"
        "-- Source of truth: backend/database/migrations. Regenerate after migration changes.\n"
        "-- No application data or credentials are included.\n"
        "-- Do not import this file into a Laravel-managed database; run php artisan migrate.\n\n"
    )
    SNAPSHOT.write_text(header + dump, encoding="utf-8", newline="\n")
    print(f"Updated {SNAPSHOT} with {table_count} tables")


if __name__ == "__main__":
    main()
