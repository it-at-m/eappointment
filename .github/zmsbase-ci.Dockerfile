# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:072ffab1a88e0db01bd460354e16c85dc77f27fa42c23da6c8b6bbd5fd2ffcad
