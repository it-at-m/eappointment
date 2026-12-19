# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:4a18c6354844cdc254ecca291393cd0f9969904e92cdca0ffe5f4080d9db53b5
