# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN. The Dockerfile name keeps the digest
# visible to Renovate.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:89a4c07be7f10d17a51e386bde71d2b790373d6ea483c7fa7c5bdeee3d401987
