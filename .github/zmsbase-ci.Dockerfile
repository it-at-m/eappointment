# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:bc0d6b5ac24312365717492f188570d928d83e59f2f2cc44b898415892d9d1af
