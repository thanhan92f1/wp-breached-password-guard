#!/usr/bin/env bash
# Fail unless the plugin header, the version constant and the readme "Stable tag" all equal <version>.
# Usage: bin/check-version.sh <version>
set -euo pipefail

expected="${1:?usage: bin/check-version.sh <version>}"
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

header="$(sed -n 's/^ \* Version:[[:space:]]*//p' "${root}/wp-breached-password-guard.php")"
constant="$(sed -n "s/^define( 'BPGUARD_VERSION', '\([^']*\)' );/\1/p" "${root}/wp-breached-password-guard.php")"
stable="$(sed -n 's/^Stable tag:[[:space:]]*//p' "${root}/readme.txt")"

status=0
for pair in "plugin header:${header}" "BPGUARD_VERSION:${constant}" "readme Stable tag:${stable}"; do
  name="${pair%%:*}"
  value="${pair#*:}"
  if [ "${value}" != "${expected}" ]; then
    echo "::error::${name} is '${value}', expected '${expected}'"
    status=1
  fi
done

if ! grep -q "^## \[${expected}\]" "${root}/CHANGELOG.md"; then
  echo "::error::CHANGELOG.md has no section for ${expected}"
  status=1
fi

exit "${status}"
