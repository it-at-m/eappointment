# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:4c79fc2fe434dbc1372905c35475497402a2f3237c13dbce4c4c03ec76aed3f6
