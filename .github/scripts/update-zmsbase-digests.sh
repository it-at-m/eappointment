#!/usr/bin/env bash
# Rewrite pinned zmsbase 8.4-dev and 8.4-base digests after a successful image build.
# Usage: update-zmsbase-digests.sh <dev-digest> <base-digest>
# Digests must be sha256:<64 hex chars>.
set -euo pipefail

DEV_DIGEST="${1:-}"
BASE_DIGEST="${2:-}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"

digest_re='^sha256:[0-9a-f]{64}$'
if [[ ! "${DEV_DIGEST}" =~ ${digest_re} ]]; then
  echo "Invalid 8.4-dev digest: ${DEV_DIGEST}" >&2
  exit 1
fi
if [[ ! "${BASE_DIGEST}" =~ ${digest_re} ]]; then
  echo "Invalid 8.4-base digest: ${BASE_DIGEST}" >&2
  exit 1
fi

replace_in_file() {
  local file="$1"
  local pattern="$2"
  local replacement="$3"
  local tmp
  if [[ ! -f "${ROOT}/${file}" ]]; then
    echo "Missing file: ${file}" >&2
    exit 1
  fi
  if ! grep -Eq "${pattern}" "${ROOT}/${file}"; then
    echo "Pattern not found in ${file}: ${pattern}" >&2
    exit 1
  fi
  tmp="$(mktemp)"
  sed -E "s|${pattern}|${replacement}|g" "${ROOT}/${file}" > "${tmp}"
  mv "${tmp}" "${ROOT}/${file}"
}

ARG_FILES=(
  .resources/Containerfile
  zmsadmin/Dockerfile
  zmsbackend/Dockerfile
  zmscalldisplay/Dockerfile
  zmsmessaging/Dockerfile
  zmsstatistic/Dockerfile
  zmsticketprinter/Dockerfile
)

DEV_IMAGE_FILES=(
  zmsclient/docker-compose.yml
  .github/workflows/php-unit-tests.yaml
  .github/workflows/php-code-quality.yaml
  .github/workflows/generate-database-er-model.yaml
)

for file in "${ARG_FILES[@]}"; do
  replace_in_file "${file}" \
    'ZMSBASE_DEV_DIGEST=sha256:[0-9a-f]{64}' \
    "ZMSBASE_DEV_DIGEST=${DEV_DIGEST}"
  replace_in_file "${file}" \
    'ZMSBASE_BASE_DIGEST=sha256:[0-9a-f]{64}' \
    "ZMSBASE_BASE_DIGEST=${BASE_DIGEST}"
done

for file in "${DEV_IMAGE_FILES[@]}"; do
  replace_in_file "${file}" \
    'ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:[0-9a-f]{64}' \
    "ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@${DEV_DIGEST}"
done

echo "Updated zmsbase digests:"
echo "  8.4-dev  ${DEV_DIGEST}"
echo "  8.4-base ${BASE_DIGEST}"
