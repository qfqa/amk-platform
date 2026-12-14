#!/usr/bin/env bash
# Syntax check every PHP and JavaScript file of the plugin.
set -u
cd "$(dirname "$0")/.." || exit 1
fail=0
while IFS= read -r f; do
	php -l "$f" > /dev/null 2>&1 || { echo "PHP error: $f"; php -l "$f"; fail=1; }
done < <(find . -name '*.php' -not -path './node_modules/*')
while IFS= read -r f; do
	node --check "$f" 2> /dev/null || { echo "JS error: $f"; fail=1; }
done < <(find . -name '*.js' -not -path './node_modules/*')
while IFS= read -r f; do
	php -r 'json_decode(file_get_contents($argv[1])); exit(json_last_error() ? 1 : 0);' "$f" || { echo "JSON error: $f"; fail=1; }
done < <(find . -name '*.json' -not -path './node_modules/*')
# Every PHP file must stop when loaded directly.
while IFS= read -r f; do
	head -40 "$f" | grep -q "defined( 'ABSPATH' )" || { echo "Missing ABSPATH check: $f"; fail=1; }
done < <(find . -name '*.php' -not -path './node_modules/*')
[ $fail -eq 0 ] && echo "All files pass."
exit $fail
