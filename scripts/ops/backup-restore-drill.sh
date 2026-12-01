#!/usr/bin/env bash
# Backup and restore drill (hardening §12.4). Proves a backup can be restored and used:
#   1. pg_dump the live database (custom format) and archive the file store;
#   2. restore both into scratch locations;
#   3. compare row counts of every table and a checksum of the raw observations;
#   4. run the application's security gate against the restored database AS THE RUNTIME ROLE
#      (proves RLS policies, append-only triggers and grants came back, not just the rows);
#   5. write a Markdown report with timings (RPO/RTO evidence).
#
# Usage (from the repository root):
#   PGHOST=127.0.0.1 PGUSER=postgres SOURCE_DB=opexos RUNTIME_USER=opexos RUNTIME_PASSWORD=… \
#   STORAGE_DIR=backend/storage/app scripts/ops/backup-restore-drill.sh [report.md]
# PGUSER must be able to read every row (superuser, or the owner role with app.bypass_tenant).
set -euo pipefail

SOURCE_DB=${SOURCE_DB:-opexos}
DRILL_DB=${DRILL_DB:-${SOURCE_DB}_restore_drill}
RUNTIME_USER=${RUNTIME_USER:-opexos_app}
STORAGE_DIR=${STORAGE_DIR:-backend/storage/app}
WORK=$(mktemp -d)
REPORT=${1:-docs/deployment/backup-restore-drill-$(date -u +%Y%m%d).md}
trap 'rm -rf "$WORK"' EXIT

psql_q() { psql -X -At -v ON_ERROR_STOP=1 "$@"; }
counts() {  # table|rows for every base table, read with RLS bypassed
  psql_q -d "$1" -c "select set_config('app.bypass_tenant','on',false)" >/dev/null
  for t in $(psql_q -d "$1" -c "select tablename from pg_tables where schemaname='public' order by 1"); do
    echo "$t|$(psql_q -d "$1" -c "select set_config('app.bypass_tenant','on',false); select count(*) from \"$t\"" | tail -1)"
  done
}
obs_checksum() {
  psql_q -d "$1" -c "select set_config('app.bypass_tenant','on',false); select md5(string_agg(id::text || ':' || duration_ms || ':' || status, ',' order by id)) from observations" | tail -1
}

echo "== 1. Backup"
t0=$(date +%s.%N)
pg_dump -Fc -d "$SOURCE_DB" -f "$WORK/db.dump"
tar -C "$STORAGE_DIR" -czf "$WORK/files.tgz" .
t1=$(date +%s.%N)
src_counts=$(counts "$SOURCE_DB"); src_sum=$(obs_checksum "$SOURCE_DB")
src_files=$(find "$STORAGE_DIR" -type f | wc -l)
src_migration=$(psql_q -d "$SOURCE_DB" -c "select migration from migrations order by id desc limit 1")

echo "== 2. Restore into $DRILL_DB"
t2=$(date +%s.%N)
dropdb --if-exists "$DRILL_DB"
createdb -T template0 "$DRILL_DB"
pg_restore -d "$DRILL_DB" --exit-on-error "$WORK/db.dump"
mkdir -p "$WORK/files" && tar -C "$WORK/files" -xzf "$WORK/files.tgz"
t3=$(date +%s.%N)

echo "== 3. Compare"
dst_counts=$(counts "$DRILL_DB"); dst_sum=$(obs_checksum "$DRILL_DB")
dst_files=$(find "$WORK/files" -type f | wc -l)
dst_migration=$(psql_q -d "$DRILL_DB" -c "select migration from migrations order by id desc limit 1")
diff_tables=$(diff <(echo "$src_counts") <(echo "$dst_counts") || true)
tables=$(echo "$src_counts" | wc -l); rows=$(echo "$src_counts" | awk -F'|' '{s+=$2} END {print s}')

echo "== 4. Security gate on the restored database (runtime role)"
gate=$(cd backend && DB_DATABASE="$DRILL_DB" DB_USERNAME="$RUNTIME_USER" DB_PASSWORD="${RUNTIME_PASSWORD:-}" APP_DEBUG=false \
  php artisan opexos:security-check 2>&1) && gate_ok=yes || gate_ok=no

ok=yes
[ -z "$diff_tables" ] || ok=no
[ "$src_sum" = "$dst_sum" ] || ok=no
[ "$src_files" = "$dst_files" ] || ok=no
[ "$src_migration" = "$dst_migration" ] || ok=no
[ "$gate_ok" = yes ] || ok=no

dump_mb=$(awk "BEGIN {printf \"%.1f\", $(stat -c %s "$WORK/db.dump")/1048576}")
files_mb=$(awk "BEGIN {printf \"%.1f\", $(stat -c %s "$WORK/files.tgz")/1048576}")
backup_s=$(awk "BEGIN {printf \"%.1f\", $t1-$t0}"); restore_s=$(awk "BEGIN {printf \"%.1f\", $t3-$t2}")

mkdir -p "$(dirname "$REPORT")"
cat > "$REPORT" <<MD
# Backup and restore drill — $(date -u +%Y-%m-%d)

Result: **$([ $ok = yes ] && echo 'PASSED' || echo 'FAILED')** · source \`$SOURCE_DB\` → scratch \`$DRILL_DB\` · script \`scripts/ops/backup-restore-drill.sh\`

| Check | Source | Restored | |
| --- | --- | --- | --- |
| Tables | $tables | $(echo "$dst_counts" | wc -l) | $([ -z "$diff_tables" ] && echo ✅ || echo ❌) |
| Rows (all tables) | $rows | $(echo "$dst_counts" | awk -F'|' '{s+=$2} END {print s}') | $([ -z "$diff_tables" ] && echo ✅ || echo ❌) |
| Raw observations checksum | \`${src_sum:0:12}…\` | \`${dst_sum:0:12}…\` | $([ "$src_sum" = "$dst_sum" ] && echo ✅ || echo ❌) |
| Stored files | $src_files | $dst_files | $([ "$src_files" = "$dst_files" ] && echo ✅ || echo ❌) |
| Schema version | \`$src_migration\` | \`$dst_migration\` | $([ "$src_migration" = "$dst_migration" ] && echo ✅ || echo ❌) |
| Security gate as \`$RUNTIME_USER\` (RLS, triggers, grants) | — | $([ $gate_ok = yes ] && echo passed || echo failed) | $([ $gate_ok = yes ] && echo ✅ || echo ❌) |

| Timing | |
| --- | --- |
| Backup (dump + file archive) | ${backup_s} s · database ${dump_mb} MB, files ${files_mb} MB |
| Restore (database + files) | ${restore_s} s |

Security gate output on the restored database:

\`\`\`text
$gate
\`\`\`
$( [ -n "$diff_tables" ] && printf '\nDifferences (source < > restored):\n\n```text\n%s\n```\n' "$diff_tables" )
MD
dropdb --if-exists "$DRILL_DB"
echo "Report: $REPORT ($([ $ok = yes ] && echo PASSED || echo FAILED))"
[ $ok = yes ]
