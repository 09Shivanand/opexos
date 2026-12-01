#!/usr/bin/env bash
# Fails if industry vocabulary leaks into the core engine source (master prompt §4).
# Industry words belong in templates, configuration and demo data — never in core modules.
set -euo pipefail
cd "$(dirname "$0")/../backend"

CORE_DIRS=(app/Support app/Modules)
# Data/seed folders are excluded on purpose: they ARE configuration.
WORDS='\b(reel|paper ?machine|pulp|headbox|calender|filtration|granulation|compression|tablet|api plant|body ?shop|paint ?shop|press ?shop|assembly line|batch reactor|pharma|automotive)\b'

if grep -RniE "$WORDS" "${CORE_DIRS[@]}" --include='*.php'; then
  echo "✗ Industry-specific vocabulary found in core modules. Move it to templates/configuration." >&2
  exit 1
fi
echo "✓ Core modules are industry-neutral."
