#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/../.." && pwd)"
tmp="$(mktemp -d)"; server=''
trap 'if [[ -n "$server" ]]; then kill "$server" 2>/dev/null || true; fi; rm -rf "$tmp"' EXIT
mkdir -p "$tmp/evidence"
# Disposable package copy only: avoid duplicate legacy 1.0 RC header confusing
# WordPress dependency resolution. Never edit the canonical repo/live plugin.
cp -a "$root/plugin" "$tmp/platform"
rm "$tmp/platform/algonquian-real-estate.php"
if [[ -n "${PLAYGROUND_CLI:-}" ]]; then cmd=("$PLAYGROUND_CLI"); else cmd=(npx --yes --package @wp-playground/cli@3.1.73 wp-playground-cli); fi
"${cmd[@]}" server --port=9488 --workers=1 --php=8.2 --wp=6.8 \
 --mount="$root/tests/are-revenue-01:/tests" --mount="$tmp/evidence:/evidence" \
 --mount="$root/tests/are-revenue-01/mail-sink.php:/wordpress/wp-content/mu-plugins/are-mail-sink.php" \
 --mount="$tmp/platform:/wordpress/wp-content/plugins/algonquian-real-estate-platform" \
 --mount="$root/plugins/algq-deal-intake:/wordpress/wp-content/plugins/algq-deal-intake" \
 --mount="$root/plugins/algq-buyer-portal:/wordpress/wp-content/plugins/algq-buyer-portal" \
 --mount="$root/plugins/algq-property-stewardship:/wordpress/wp-content/plugins/algq-property-stewardship" \
 --mount="$root/plugins/algq-customer-workflows:/wordpress/wp-content/plugins/algq-customer-workflows" \
 --blueprint="$root/tests/are-revenue-01/http-blueprint.json" >"$tmp/server.log" 2>&1 &
server=$!
for i in $(seq 1 120); do
 if grep -q 'Ready! WordPress is running' "$tmp/server.log"; then break; fi
 if ! kill -0 "$server" 2>/dev/null; then cat "$tmp/server.log"; exit 1; fi
 sleep 1
done
grep -q 'Ready! WordPress is running' "$tmp/server.log" || { cat "$tmp/server.log"; exit 1; }
python3 "$root/tests/are-revenue-01/http-test.py"
[[ "$(wc -l <"$tmp/evidence/http-mail.log")" -eq 2 ]]
echo "Exactly two test mail notifications intercepted; no external delivery."
