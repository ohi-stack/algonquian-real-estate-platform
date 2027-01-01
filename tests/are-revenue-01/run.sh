#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
out="$(mktemp -d)"; trap 'rm -rf "$out"' EXIT
if [[ -n "${PLAYGROUND_CLI:-}" ]]; then cmd=("$PLAYGROUND_CLI"); else cmd=(npx --yes --package @wp-playground/cli@3.1.73 wp-playground-cli); fi
"${cmd[@]}" run-blueprint --php=8.2 --wp=6.8 \
  --mount="$root/tests/are-revenue-01:/tests" --mount="$out:/evidence" \
  --mount="$root/plugins/algq-customer-workflows:/wordpress/wp-content/plugins/algq-customer-workflows" \
  --mount="$root/plugins/algq-property-stewardship:/wordpress/wp-content/plugins/algq-property-stewardship" \
  --mount="$root/plugins/algq-deal-intake:/wordpress/wp-content/plugins/algq-deal-intake" \
  --mount="$root/plugins/algq-buyer-portal:/wordpress/wp-content/plugins/algq-buyer-portal" \
  --blueprint="$root/tests/are-revenue-01/blueprint.json"
cat "$out/assertions.txt"
grep -Fxq 'ARE-REVENUE-01 CONTRACT PASSED' "$out/pass.txt"
echo "All $(grep -c '^PASS:' "$out/assertions.txt") isolated WordPress assertions passed."
