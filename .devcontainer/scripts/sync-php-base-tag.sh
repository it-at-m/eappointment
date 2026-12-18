#!/usr/bin/env bash
# Writes a Dev Container Compose override for the host architecture, then pulls
# that pinned image if it is missing. The generated filename is not auto-loaded
# by plain Compose, so a leftover override cannot shadow later digest pins.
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

rm -f "${LEGACY_OVERRIDE_FILE}"

cat > "${OVERRIDE_FILE}" <<EOF
services:
  web:
    image: ${IMAGE}
EOF

if [ -f "${ENV_FILE}" ]; then
  tmp="${ENV_FILE}.tmp.$$"
  grep -v '^ZMS_PHP_BASE_TAG=' "${ENV_FILE}" >"${tmp}" || true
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
