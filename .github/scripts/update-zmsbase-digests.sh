#!/usr/bin/env bash
# Rewrite pinned zmsbase PHP_VERSION-dev, PHP_VERSION-base, and local digests after a successful image build.
# Usage: update-zmsbase-digests.sh <dev-digest> <base-digest> <local-amd64-digest> <local-arm64-digest>
#        update-zmsbase-digests.sh --dev-base <dev-digest> <base-digest>
#        update-zmsbase-digests.sh --local <local-amd64-digest> <local-arm64-digest>
#        update-zmsbase-digests.sh --php-version
# Digests must be sha256:<64 hex chars>.
# Change PHP_VERSION here when the pinned PHP line changes.
set -euo pipefail

PHP_VERSION="8.4"

if [[ "${1:-}" == "--php-version" ]]; then
  printf '%s\n' "${PHP_VERSION}"
  exit 0
fi

UPDATE_DEV_BASE=true
UPDATE_LOCAL=true
if [[ "${1:-}" == "--dev-base" ]]; then
  UPDATE_LOCAL=false
  DEV_DIGEST="${2:-}"
  BASE_DIGEST="${3:-}"
  LOCAL_AMD64_DIGEST=""
  LOCAL_ARM64_DIGEST=""
elif [[ "${1:-}" == "--local" ]]; then
  UPDATE_DEV_BASE=false
  DEV_DIGEST=""
  BASE_DIGEST=""
  LOCAL_AMD64_DIGEST="${2:-}"
  LOCAL_ARM64_DIGEST="${3:-}"
else
  DEV_DIGEST="${1:-}"
  BASE_DIGEST="${2:-}"
  LOCAL_AMD64_DIGEST="${3:-}"
  LOCAL_ARM64_DIGEST="${4:-}"
fi
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"

digest_re='^sha256:[0-9a-f]{64}$'
php_version_re='^[0-9]+\.[0-9]+$'
if [[ ! "${PHP_VERSION}" =~ ${php_version_re} ]]; then
  echo "Invalid PHP_VERSION: ${PHP_VERSION}" >&2
  exit 1
fi
if [[ "${UPDATE_DEV_BASE}" == "true" && ! "${DEV_DIGEST}" =~ ${digest_re} ]]; then
  echo "Invalid ${PHP_VERSION}-dev digest: ${DEV_DIGEST}" >&2
  exit 1
fi
if [[ "${UPDATE_DEV_BASE}" == "true" && ! "${BASE_DIGEST}" =~ ${digest_re} ]]; then
  echo "Invalid ${PHP_VERSION}-base digest: ${BASE_DIGEST}" >&2
  exit 1
fi
if [[ "${UPDATE_LOCAL}" == "true" && ! "${LOCAL_AMD64_DIGEST}" =~ ${digest_re} ]]; then
  echo "Invalid ${PHP_VERSION}-local-amd64 digest: ${LOCAL_AMD64_DIGEST}" >&2
  exit 1
fi
if [[ "${UPDATE_LOCAL}" == "true" && ! "${LOCAL_ARM64_DIGEST}" =~ ${digest_re} ]]; then
  echo "Invalid ${PHP_VERSION}-local-arm64 digest: ${LOCAL_ARM64_DIGEST}" >&2
  exit 1
fi

php_version_pattern="${PHP_VERSION//./\\.}"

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
  .github/zmsbase-ci.Dockerfile
)

LOCAL_AMD64_FILES=(
  .devcontainer/docker-compose.yaml
)

LOCAL_ARM64_FILES=(
  .devcontainer/docker-compose.yaml
  .devcontainer/docker-compose.arm64.yaml
)

if [[ "${UPDATE_DEV_BASE}" == "true" ]]; then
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
      "ghcr.io/it-at-m/eappointment/zmsbase:${php_version_pattern}-dev@sha256:[0-9a-f]{64}" \
      "ghcr.io/it-at-m/eappointment/zmsbase:${PHP_VERSION}-dev@${DEV_DIGEST}"
  done
fi

if [[ "${UPDATE_LOCAL}" == "true" ]]; then
  for file in "${LOCAL_AMD64_FILES[@]}"; do
    replace_in_file "${file}" \
      "ghcr.io/it-at-m/eappointment/zmsbase:${php_version_pattern}-local-amd64@sha256:[0-9a-f]{64}" \
      "ghcr.io/it-at-m/eappointment/zmsbase:${PHP_VERSION}-local-amd64@${LOCAL_AMD64_DIGEST}"
  done

  for file in "${LOCAL_ARM64_FILES[@]}"; do
    replace_in_file "${file}" \
      "ghcr.io/it-at-m/eappointment/zmsbase:${php_version_pattern}-local-arm64@sha256:[0-9a-f]{64}" \
      "ghcr.io/it-at-m/eappointment/zmsbase:${PHP_VERSION}-local-arm64@${LOCAL_ARM64_DIGEST}"
  done
fi

echo "Updated zmsbase digests:"
if [[ "${UPDATE_DEV_BASE}" == "true" ]]; then
  echo "  ${PHP_VERSION}-dev  ${DEV_DIGEST}"
  echo "  ${PHP_VERSION}-base ${BASE_DIGEST}"
fi
if [[ "${UPDATE_LOCAL}" == "true" ]]; then
  echo "  ${PHP_VERSION}-local-amd64  ${LOCAL_AMD64_DIGEST}"
  echo "  ${PHP_VERSION}-local-arm64  ${LOCAL_ARM64_DIGEST}"
fi
