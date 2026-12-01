# Backup and restore drill — 2026-10-06

Result: **PASSED** · source `opexos` → scratch `opexos_restore_drill` · script `scripts/ops/backup-restore-drill.sh`

| Check | Source | Restored | |
| --- | --- | --- | --- |
| Tables | 72 | 72 | ✅ |
| Rows (all tables) | 509971 | 509971 | ✅ |
| Raw observations checksum | `0f9f30076e1f…` | `0f9f30076e1f…` | ✅ |
| Stored files | 9 | 9 | ✅ |
| Schema version | `2026_10_06_020000_data_protection` | `2026_10_06_020000_data_protection` | ✅ |
| Security gate as `opexos` (RLS, triggers, grants) | — | passed | ✅ |

| Timing | |
| --- | --- |
| Backup (dump + file archive) | 4.1 s · database 31.6 MB, files 0.0 MB |
| Restore (database + files) | 8.6 s |

Security gate output on the restored database:

```text
OK    database   Role opexos is subject to row-level security.
OK    database   The runtime role owns no tables (no DDL possible).
OK    isolation  60 tenant tables: RLS enabled, forced and tenant-bound.
OK    integrity  Audit log, raw observations, AI interactions and comments are append-only.
WARN  config     Uploaded files are not virus-scanned (FILES_VIRUS_SCANNER=clamav).
Security checks passed.
```

