#!/usr/bin/env bash
# Writes a Dev Container Compose override for the host architecture, then pulls
# that pinned image if it is missing. The generated filename is not auto-loaded
# by plain Compose, so a leftover override cannot shadow later digest pins.
# A leftover docker-compose.override.yaml is deleted only when this script
# generated it; any other contents are moved aside and kept.
# Compose finds the digest locally. Ubuntu's Compose v1 otherwise pulls through
# Podman's API, drops the tag, and downloads the image again.
# Usage: .devcontainer/scripts/sync-php-base-tag.sh <path-to-.env>
# Invoked from Dev Containers (initializeCommand).
set -euo pipefail
ENV_FILE="${1:-}"
if [ -z "${ENV_FILE}" ]; then
  echo "usage: $0 <path-to-.env>" >&2
  exit 1
fi

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
COMPOSE_FILE="${ROOT}/docker-compose.yaml"
ARM_COMPOSE_FILE="${ROOT}/docker-compose.arm64.yaml"
OVERRIDE_FILE="${ROOT}/docker-compose.devcontainer.yaml"
LEGACY_OVERRIDE_FILE="${ROOT}/docker-compose.override.yaml"
LEGACY_OVERRIDE_BACKUP="${ROOT}/docker-compose.override.yaml.bak"

legacy_override_is_generated() {
  local file="$1"
  awk '
    NR == 1 && $0 == "services:" { next }
    NR == 2 && $0 == "  web:" { next }
    NR == 3 && $0 ~ /^    image: ghcr\.io\/it-at-m\/eappointment\/zmsbase:[0-9]+\.[0-9]+-local-(amd64|arm64)@sha256:[0-9a-f]{64}$/ { next }
    { exit 1 }
    END { if (NR != 3) exit 1 }
  ' "${file}"
}

migrate_legacy_override() {
  if [ ! -f "${LEGACY_OVERRIDE_FILE}" ]; then
    return 0
  fi
  if legacy_override_is_generated "${LEGACY_OVERRIDE_FILE}"; then
    rm -f "${LEGACY_OVERRIDE_FILE}"
    return 0
  fi
  if [ -e "${LEGACY_OVERRIDE_BACKUP}" ]; then
    LEGACY_OVERRIDE_BACKUP="$(mktemp "${LEGACY_OVERRIDE_FILE}.bak.XXXXXX")"
  fi
  mv "${LEGACY_OVERRIDE_FILE}" "${LEGACY_OVERRIDE_BACKUP}"
  echo "Moved existing ${LEGACY_OVERRIDE_FILE} to ${LEGACY_OVERRIDE_BACKUP} so it no longer shadows digest pins." >&2
}

image_from_compose() {
  local file="$1"
  local tag_suffix="$2"
  local image
  image="$(awk -v suffix="${tag_suffix}" '
    $1 == "image:" && $2 ~ ("ghcr.io/it-at-m/eappointment/zmsbase:[0-9]+\\.[0-9]+-local-" suffix "@sha256:") {
      print $2
      exit
    }
  ' "${file}")"
  if [ -z "${image}" ]; then
    echo "No zmsbase ${tag_suffix} image pin found in ${file}" >&2
    exit 1
  fi
  printf '%s\n' "${image}"
}

case "$(uname -m)" in
  aarch64 | arm64)
    IMAGE="$(image_from_compose "${ARM_COMPOSE_FILE}" "arm64")"
    ;;
  *)
    IMAGE="$(image_from_compose "${COMPOSE_FILE}" "amd64")"
    ;;
esac

migrate_legacy_override

cat > "${OVERRIDE_FILE}" <<EOF
services:
  web:
    image: ${IMAGE}
EOF

if [ -f "${ENV_FILE}" ]; then
  tmp="${ENV_FILE}.tmp.$$"
  grep_status=0
  grep -v '^ZMS_PHP_BASE_TAG=' "${ENV_FILE}" >"${tmp}" || grep_status=$?
  if [ "${grep_status}" -gt 1 ]; then
    rm -f "${tmp}"
    exit "${grep_status}"
  fi
  mv "${tmp}" "${ENV_FILE}"
fi

if command -v podman >/dev/null 2>&1; then
  cli=podman
elif command -v docker >/dev/null 2>&1; then
  cli=docker
else
  echo "podman or docker is required to pull ${IMAGE}" >&2
  exit 1
fi
if ! "${cli}" image inspect "${IMAGE}" >/dev/null 2>&1; then
  "${cli}" pull "${IMAGE}"
fi
