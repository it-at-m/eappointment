# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:444497594cb256af6161907022e44d6e0ac705eb5deef78d2c2f9a317ba3562c
