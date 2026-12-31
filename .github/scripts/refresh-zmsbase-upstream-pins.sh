#!/usr/bin/env bash
# Refresh digest pins in zmsbase Dockerfiles from the current registry tags.
# Usage: refresh-zmsbase-upstream-pins.sh
# Prints one changed_<name>=true|false line per Dockerfile, then changed_node and changed.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
DIGEST_RE='^sha256:[0-9a-f]{64}$'
FROM_RE='^FROM[[:space:]]+([^[:space:]@]+)@sha256:[0-9a-f]{64}'
NODE_PIN_RE='^# node:26-trixie digest: (sha256:[0-9a-f]{64})$'
NODE_IMAGE='node:26-trixie'
REMOTE_DOCKERFILES=(
  zmsbase/php84/Dockerfile
  zmsbase/php86/Dockerfile
)

DOCKERFILES=(
  zmsbase/php84/Dockerfile
  zmsbase/php84-local/Dockerfile
  zmsbase/php86/Dockerfile
  zmsbase/php86-local/Dockerfile
)

digest_cache_dir="$(mktemp -d)"
trap 'rm -rf "${digest_cache_dir}"' EXIT

registry_token() {
  local registry="$1"
  local repository="$2"
  local token_url token

  case "${registry}" in
    docker.io)
      token_url="https://auth.docker.io/token?service=registry.docker.io&scope=repository:${repository}:pull"
      ;;
    ghcr.io)
      token_url="https://ghcr.io/token?service=ghcr.io&scope=repository:${repository}:pull"
      ;;
    *)
      echo "Unsupported registry: ${registry}" >&2
      return 1
      ;;
  esac

  token="$(curl -fsSL "${token_url}" | jq -r '.token // empty')"
  if [[ -z "${token}" ]]; then
    echo "Could not get pull token for ${registry}/${repository}" >&2
    return 1
  fi
  printf '%s\n' "${token}"
}

registry_digest() {
  local image="$1"
  local registry repository tag token digest header

  if [[ "${image}" == ghcr.io/* ]]; then
    registry="ghcr.io"
    repository="${image#ghcr.io/}"
    repository="${repository%:*}"
    tag="${image##*:}"
  elif [[ "${image}" == */* ]]; then
    echo "Unsupported image reference: ${image}" >&2
    return 1
  else
    registry="docker.io"
    if [[ "${image}" == *:* ]]; then
      repository="library/${image%:*}"
      tag="${image##*:}"
    else
      repository="library/${image}"
      tag="latest"
    fi
  fi

  token="$(registry_token "${registry}" "${repository}")"
  registry_host="${registry}"
  if [[ "${registry}" == "docker.io" ]]; then
    registry_host="registry-1.docker.io"
  fi
  header="$(
    curl -fsSI \
      -H "Authorization: Bearer ${token}" \
      -H "Accept: application/vnd.oci.image.index.v1+json, application/vnd.docker.distribution.manifest.list.v2+json, application/vnd.oci.image.manifest.v1+json, application/vnd.docker.distribution.manifest.v2+json" \
      "https://${registry_host}/v2/${repository}/manifests/${tag}"
  )"
  digest="$(printf '%s\n' "${header}" | awk 'BEGIN{IGNORECASE=1} /^docker-content-digest:/ {gsub("\r","",$2); print $2; exit}')"
  if [[ ! "${digest}" =~ ${DIGEST_RE} ]]; then
    echo "Could not read digest for ${image}: ${digest}" >&2
    return 1
  fi
  printf '%s\n' "${digest}"
}

cached_digest() {
  local image="$1"
  local cache_file digest

  cache_file="${digest_cache_dir}/$(printf '%s' "${image}" | sha256sum | awk '{print $1}')"
  if [[ -f "${cache_file}" ]]; then
    cat "${cache_file}"
    return 0
  fi

  digest="$(registry_digest "${image}")"
  if [[ ! "${digest}" =~ ${DIGEST_RE} ]]; then
    echo "Could not cache digest for ${image}: ${digest}" >&2
    return 1
  fi
  printf '%s\n' "${digest}" > "${cache_file}"
  printf '%s\n' "${digest}"
}

replace_digest() {
  local file="$1"
  local image="$2"
  local digest="$3"
  local tmp escaped

  escaped="$(printf '%s' "${image}" | sed 's/[.[\*^$()+?{|]/\\&/g')"
  tmp="$(mktemp)"
  sed -E "s|(FROM[[:space:]]+${escaped})@sha256:[0-9a-f]{64}|\\1@${digest}|g" "${ROOT}/${file}" > "${tmp}"
  mv "${tmp}" "${ROOT}/${file}"
}

changed=false
changed_node=false
declare -A file_changed=()

for file in "${DOCKERFILES[@]}"; do
  file_changed["${file}"]=false
  if [[ ! -f "${ROOT}/${file}" ]]; then
    echo "Missing file: ${file}" >&2
    exit 1
  fi

  from_lines=()
  while IFS= read -r line || [[ -n "${line}" ]]; do
    if [[ "${line}" =~ ^FROM[[:space:]] ]]; then
      from_lines+=("${line}")
    fi
  done < "${ROOT}/${file}"

  if [[ "${#from_lines[@]}" -eq 0 ]]; then
    echo "No FROM lines in ${file}" >&2
    exit 1
  fi

  for line in "${from_lines[@]}"; do
    image_token="$(printf '%s\n' "${line}" | awk '{print $2}')"
    # Stage aliases such as "FROM base AS dev" are not registry images.
    if [[ "${image_token}" != *:* && "${image_token}" != */* && "${image_token}" != *.* ]]; then
      continue
    fi
    if [[ ! "${line}" =~ ${FROM_RE} ]]; then
      echo "Unpinned FROM in ${file}: ${line}" >&2
      exit 1
    fi
    image="${BASH_REMATCH[1]}"
    current_digest="$(cached_digest "${image}")"
    if [[ ! "${current_digest}" =~ ${DIGEST_RE} ]]; then
      echo "Could not refresh ${image} in ${file}: ${current_digest}" >&2
      exit 1
    fi
    pinned_digest="$(printf '%s\n' "${line}" | sed -E 's/^.*@(sha256:[0-9a-f]{64}).*$/\1/')"
    if [[ "${pinned_digest}" != "${current_digest}" ]]; then
      echo "Updating ${file}: ${image} ${pinned_digest} -> ${current_digest}"
      replace_digest "${file}" "${image}" "${current_digest}"
      file_changed["${file}"]=true
      changed=true
      if [[ "${image}" == node:* ]]; then
        changed_node=true
      fi
    else
      echo "Current ${file}: ${image} ${pinned_digest}"
    fi
  done
done

for file in "${REMOTE_DOCKERFILES[@]}"; do
  node_pin_line=""
  while IFS= read -r line || [[ -n "${line}" ]]; do
    if [[ "${line}" =~ ${NODE_PIN_RE} ]]; then
      node_pin_line="${line}"
      break
    fi
  done < "${ROOT}/${file}"
  if [[ -z "${node_pin_line}" ]]; then
    echo "Missing node:26-trixie digest comment in ${file}" >&2
    exit 1
  fi
  pinned_digest="${node_pin_line##*: }"
  current_digest="$(cached_digest "${NODE_IMAGE}")"
  if [[ ! "${current_digest}" =~ ${DIGEST_RE} ]]; then
    echo "Could not refresh ${NODE_IMAGE} in ${file}: ${current_digest}" >&2
    exit 1
  fi
  if [[ "${pinned_digest}" != "${current_digest}" ]]; then
    echo "Updating ${file}: ${NODE_IMAGE} ${pinned_digest} -> ${current_digest}"
    tmp="$(mktemp)"
    sed -E "s|^# node:26-trixie digest: sha256:[0-9a-f]{64}$|# node:26-trixie digest: ${current_digest}|" "${ROOT}/${file}" > "${tmp}"
    mv "${tmp}" "${ROOT}/${file}"
    file_changed["${file}"]=true
    changed=true
    changed_node=true
  else
    echo "Current ${file}: ${NODE_IMAGE} ${pinned_digest}"
  fi
done

echo "changed_php84=${file_changed[zmsbase/php84/Dockerfile]}"
echo "changed_php84_local=${file_changed[zmsbase/php84-local/Dockerfile]}"
echo "changed_php86=${file_changed[zmsbase/php86/Dockerfile]}"
echo "changed_php86_local=${file_changed[zmsbase/php86-local/Dockerfile]}"
echo "changed_node=${changed_node}"
echo "changed=${changed}"
