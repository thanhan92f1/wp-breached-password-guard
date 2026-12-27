#!/usr/bin/env bash
# Build the installable plugin zip and its SHA256SUMS into dist/.
# Usage: bin/build-zip.sh <version>
set -euo pipefail

version="${1:?usage: bin/build-zip.sh <version>}"
slug="wp-breached-password-guard"
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

rm -rf "${root}/build" "${root}/dist"
mkdir -p "${root}/build/${slug}" "${root}/dist"

cp -R \
  "${root}/wp-breached-password-guard.php" \
  "${root}/uninstall.php" \
  "${root}/readme.txt" \
  "${root}/LICENSE" \
  "${root}/src" \
  "${root}/build/${slug}/"

(cd "${root}/build" && zip -rqX "${root}/dist/${slug}-${version}.zip" "${slug}")
(cd "${root}/dist" && sha256sum -- *.zip > SHA256SUMS)

cat "${root}/dist/SHA256SUMS"
