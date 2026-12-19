# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:4267af5f852acd5a613287e0971fdb9da6e78c5ca22a460119d27383e26c8913
