# ZMS base (`zmsbase`)

PHP Docker base images for the [eappointment](https://github.com/it-at-m/eappointment) monorepo. Every PHP module image is built `FROM ghcr.io/it-at-m/eappointment/zmsbase:<tag>` (see [`.resources/Containerfile`](../.resources/Containerfile) and module `Dockerfile`s).

## Layout

| Path | Images |
|------|--------|
| `php84/` | `8.4-base` (production runtime for module images), `8.4-dev` (build stage and CI tests; extra tools, not for production) |
| `php84-local/` | `8.4-local-amd64`, `8.4-local-arm64` (local dev / zmsautomation) |
| `php86/` | `8.6-base`, `8.6-dev` (same base/dev split as 8.4; PHP 8.6.0, 19 November 2026) |
| `php86-local/` | `8.6-local-amd64`, `8.6-local-arm64` |
| `scripts/` | Helpers copied into image builds |

## Build and publish

CI workflow: [`.github/workflows/zmsbase-build-images.yaml`](../.github/workflows/zmsbase-build-images.yaml) (🐳 Build ZMS base images). The workflow refreshes stale Dockerfile digest pins and builds only the images whose upstream pins changed. It opens one pull request with the pin and image digest updates. It includes Dockerfile pin updates only for images whose builds succeeded. A run with current pins does not publish images or open that pull request unless `force` is enabled. Enable `force` on a manual run to rebuild after a Dockerfile edit that does not change an upstream pin; that rebuild can open a digest pull request if the published image digests change. A pin refresh alone does not open the pull request if the matching image build fails.

Registry: `ghcr.io/it-at-m/eappointment/zmsbase`

Handbook: [PHP base images (EN)](../docs/en/setup-and-development/php-base-images.md) · [PHP-Basis-Images (DE)](../docs/de/setup-and-development/php-base-images.md)

## History

- Former standalone repo: [it-at-m/eappointment-php-base](https://github.com/it-at-m/eappointment-php-base)
- Original Berlin sources: [gitlab.com/eappointment/php-base](https://gitlab.com/eappointment/php-base)

## License

MIT — see the [repository root LICENSE](../LICENSE).
