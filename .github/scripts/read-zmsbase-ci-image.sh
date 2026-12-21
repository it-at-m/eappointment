#!/usr/bin/env bash
# Print the digest-pinned zmsbase image used by CI container jobs.
# Usage: read-zmsbase-ci-image.sh
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
FILE="${ROOT}/.github/zmsbase-ci.Dockerfile"
image="$(awk '/^FROM[[:space:]]+/ { print $2; exit }' "${FILE}")"

if [[ ! "${image}" =~ ^ghcr\.io/it-at-m/eappointment/zmsbase:[0-9]+\.[0-9]+-dev@sha256:[0-9a-f]{64}$ ]]; then
  echo "Invalid zmsbase CI image pin in ${FILE}: ${image}" >&2
  exit 1
fi

printf '%s\n' "${image}"
