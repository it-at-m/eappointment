# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:f5cc5e5ff3102e7d5cd433d5e41be3382f5d71ee6b04c52637cf95c5d88e10af
