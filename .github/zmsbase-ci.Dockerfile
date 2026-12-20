# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:cf48bf9d180b66f195f29e31469ade0bb89f606395893b1ee0cd2be6f62b6d6a
