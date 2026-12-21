#!/usr/bin/env bash
# Print the digest of a local image from this runner after docker push.
# Usage: zmsbase-local-digest.sh <image-ref>
set -euo pipefail

REF="${1:-}"
if [[ -z "${REF}" ]]; then
  echo "usage: $0 <image-ref>" >&2
  exit 1
fi

repo_digest="$(docker image inspect --format '{{index .RepoDigests 0}}' "${REF}")"
digest="${repo_digest##*@}"
if [[ ! "${digest}" =~ ^sha256:[0-9a-f]{64}$ ]]; then
  echo "Could not read digest for ${REF}: ${repo_digest}" >&2
  exit 1
fi

printf '%s\n' "${digest}"
