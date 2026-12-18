# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN. The Dockerfile name keeps the digest
# visible to Renovate.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:94a793ffaca719b94ba61d94f62074bb6b4d37ec9773e64133a5d404c920f475
