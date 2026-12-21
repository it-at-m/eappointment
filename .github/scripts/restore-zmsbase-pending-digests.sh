#!/usr/bin/env bash
# Apply pending digest-only changes from an open digest pull request onto the current files.
# Usage: restore-zmsbase-pending-digests.sh <pr-branch> <file>...
# The current files stay in place. Only sha256 pin values move to the pending pull request values.
set -euo pipefail

BRANCH="${1:-}"
shift || true

if [[ -z "${BRANCH}" || "$#" -eq 0 ]]; then
  echo "Usage: restore-zmsbase-pending-digests.sh <pr-branch> <file>..." >&2
  exit 1
fi

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
DIGEST_RE='sha256:[0-9a-f]{64}'

if ! git -C "${ROOT}" rev-parse --verify "origin/${BRANCH}" >/dev/null 2>&1; then
  echo "Missing pending digest branch: origin/${BRANCH}" >&2
  exit 1
fi

base="$(git -C "${ROOT}" merge-base HEAD "origin/${BRANCH}")"

digest_skeleton() {
  printf '%s\n' "$1" | sed -E "s/${DIGEST_RE}/sha256:DIGEST/g"
}

extract_digests() {
  printf '%s\n' "$1" | grep -Eo "${DIGEST_RE}" || true
}

for file in "$@"; do
  if [[ ! -f "${ROOT}/${file}" ]]; then
    echo "Missing file: ${file}" >&2
    exit 1
  fi

  if ! git -C "${ROOT}" cat-file -e "origin/${BRANCH}:${file}" 2>/dev/null; then
    echo "Pending digest branch is missing ${file}" >&2
    exit 1
  fi

  pending_diff="$(git -C "${ROOT}" diff -U0 "${base}" "origin/${BRANCH}" -- "${file}")"
  if [[ -z "${pending_diff}" ]]; then
    continue
  fi

  old_lines=()
  new_lines=()
  while IFS= read -r line || [[ -n "${line}" ]]; do
    case "${line}" in
      ---*|+++*|@@*)
        continue
        ;;
      -*)
        old_lines+=("${line#-}")
        ;;
      +*)
        new_lines+=("${line#+}")
        ;;
    esac
  done <<< "${pending_diff}"

  if [[ "${#old_lines[@]}" -ne "${#new_lines[@]}" ]]; then
    echo "Pending digest change in ${file} is not a digest-only update" >&2
    exit 1
  fi

  for i in "${!old_lines[@]}"; do
    old_line="${old_lines[$i]}"
    new_line="${new_lines[$i]}"
    if [[ "$(digest_skeleton "${old_line}")" != "$(digest_skeleton "${new_line}")" ]]; then
      echo "Pending digest change in ${file} is not a digest-only update" >&2
      exit 1
    fi

    old_digests=()
    new_digests=()
    while IFS= read -r digest; do
      [[ -n "${digest}" ]] && old_digests+=("${digest}")
    done < <(extract_digests "${old_line}")
    while IFS= read -r digest; do
      [[ -n "${digest}" ]] && new_digests+=("${digest}")
    done < <(extract_digests "${new_line}")

    if [[ "${#old_digests[@]}" -eq 0 || "${#old_digests[@]}" -ne "${#new_digests[@]}" ]]; then
      echo "Pending digest change in ${file} is not a digest-only update" >&2
      exit 1
    fi

    for j in "${!old_digests[@]}"; do
      old_digest="${old_digests[$j]}"
      new_digest="${new_digests[$j]}"
      if [[ "${old_digest}" == "${new_digest}" ]]; then
        continue
      fi
      if grep -Fq "${new_digest}" "${ROOT}/${file}"; then
        continue
      fi
      if ! grep -Fq "${old_digest}" "${ROOT}/${file}"; then
        echo "Could not apply pending digest ${old_digest} -> ${new_digest} in ${file}" >&2
        exit 1
      fi
      tmp="$(mktemp)"
      sed "s|${old_digest}|${new_digest}|g" "${ROOT}/${file}" > "${tmp}"
      mv "${tmp}" "${ROOT}/${file}"
    done
  done
done
