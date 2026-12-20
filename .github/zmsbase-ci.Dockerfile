# CI jobs read this pin. It lives outside .github/workflows so the digest pull
# request can update it with GITHUB_TOKEN.
FROM ghcr.io/it-at-m/eappointment/zmsbase:8.4-dev@sha256:7d8e4988cc2f7e16a5c1a15d5c2853b9b9db4774810452887865acf84e77765d
