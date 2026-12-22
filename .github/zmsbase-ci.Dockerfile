# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:60afea3e98a5a60cffbbe82369db0d12da386f1e93f8e5ded832d931a3841361
