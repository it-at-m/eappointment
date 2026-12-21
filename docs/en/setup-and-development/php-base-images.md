# E-Appointment PHP base images (`zmsbase`)

Infrastructure foundation: the [`zmsbase`](https://github.com/it-at-m/eappointment/tree/main/zmsbase) directory in this monorepo provides standardized, pre-built PHP runtime images for eappointment [module builds](https://github.com/it-at-m/eappointment/blob/main/.github/workflows/php-build-images.yaml) via the [Containerfile](https://github.com/it-at-m/eappointment/blob/main/.resources/Containerfile).

- Source: [`zmsbase/`](https://github.com/it-at-m/eappointment/tree/main/zmsbase) in [it-at-m/eappointment](https://github.com/it-at-m/eappointment)
- Historical standalone repo: [it-at-m/eappointment-php-base](https://github.com/it-at-m/eappointment-php-base) (superseded by `zmsbase`)
- Original Berlin repository: [gitlab.com/eappointment/php-base](https://gitlab.com/eappointment/php-base)

## Image variants and usage

Based on [`.github/workflows/zmsbase-build-images.yaml`](https://github.com/it-at-m/eappointment/blob/main/.github/workflows/zmsbase-build-images.yaml), the project publishes these images:

- `8.4-base` and `8.4-dev` from `zmsbase/php84/Dockerfile`
- `8.4-local-amd64` and `8.4-local-arm64` from `zmsbase/php84-local/Dockerfile`
- `8.6-base` and `8.6-dev` from `zmsbase/php86/Dockerfile` (PHP 8.6.0, released 19 November 2026)
- `8.6-local-amd64` and `8.6-local-arm64` from `zmsbase/php86-local/Dockerfile`

The role split is:

- `8.4-base` is the production runtime. Published module images copy the built application onto this image. It contains PHP-FPM, the required PHP extensions, and the runtime packages those images need.
- `8.4-dev` starts from `8.4-base` and adds the extra tools used to build and test: Composer, Node.js, Python, Xdebug, and the `de_DE.UTF-8` locale. Module image builds use it as the compile stage for `make live`. CI uses it for unit tests, code quality, database diagrams, and `zmsclient` tests. It stays out of production images.
- Local images (`8.4-local-*`) are intended for local development and `zmsautomation`. Devcontainer pins `8.4-local-amd64` and `8.4-local-arm64` by digest. `8.6-local-*` is available for trying PHP 8.6.
- `8.6-base` and `8.6-dev` follow the same split and are built alongside the 8.4 images. They are not wired into module images or CI yet.

Module Dockerfiles and [`.resources/Containerfile`](https://github.com/it-at-m/eappointment/blob/main/.resources/Containerfile) pin those two images with digest arguments. `ZMSBASE_DEV_DIGEST` pins `8.4-dev` for the compile stage that runs `make live`. `ZMSBASE_BASE_DIGEST` pins `8.4-base` for the published production image. The build copies the compiled module onto `8.4-base`, so `ZMSBASE_DEV_DIGEST` stays in the build and does not become the production runtime.

This dual-architecture local setup supports development on macOS Apple Silicon and other non-amd64 environments while still providing linux/amd64 compatibility.

## Local architecture support

The `php_v8_4_local` and `php_v8_6_local` jobs build single-architecture tags in a matrix:

- `linux/amd64` on `ubuntu-latest` -> `8.4-local-amd64` and `8.6-local-amd64`
- `linux/arm64` on `ubuntu-24.04-arm` -> `8.4-local-arm64` and `8.6-local-arm64`

Devcontainer selects the matching digest-pinned local image via [`.devcontainer/scripts/sync-php-base-tag.sh`](https://github.com/it-at-m/eappointment/blob/main/.devcontainer/scripts/sync-php-base-tag.sh) before Compose starts.

## Build and publish workflow behavior

Workflow: [🐳 Build ZMS base images](https://github.com/it-at-m/eappointment/blob/main/.github/workflows/zmsbase-build-images.yaml) (`zmsbase-build-images.yaml`).

It runs on:

- daily schedule at `0 4 * * *` UTC ≈ 06:00 Europe/Berlin in summer. GitHub starts scheduled workflows from the default branch `next`; the morning run checks out `main` and opens its pull request against `main`.
- manual `workflow_dispatch` on any branch (use after changing `zmsbase/` on a feature branch before CI needs new images). The `php_version` input builds `all`, `8.4`, or `8.6`; the daily schedule always builds every line.

The workflow first compares each digest pin in the `zmsbase` Dockerfiles with the digest that tag currently has on Docker Hub or GHCR. If a pin is stale, it rewrites that digest in the working copy and builds from those files. The committed Dockerfiles stay unchanged until the pull request below is merged.

Each image job logs in to GHCR, builds image targets, validates PHP startup (`php-fpm -t` or `php -v`), and pushes resulting tags to:

- `ghcr.io/it-at-m/eappointment/zmsbase`

After a successful PHP 8.4 build, or after a successful PHP 8.6-only build that still has pin changes, the workflow opens one pull request against the same branch it ran on. The pull request updates refreshed `zmsbase` Dockerfile pins only for PHP lines whose remote and local builds both succeeded, and, after a PHP 8.4 build, the pinned `8.4-dev`, `8.4-base`, `8.4-local-amd64`, and `8.4-local-arm64` digests in module Dockerfiles, `.github/zmsbase-ci.Dockerfile`, `zmsclient/docker-compose.yml`, and the local Compose files. CI jobs read the `8.4-dev` pin from that Dockerfile. GitHub Actions opens that pull request as `github-actions[bot]`. A pin refresh alone does not open the pull request if the PHP 8.4 build fails. An 8.6-only run opens it only when both 8.6 builds succeed and a pin or digest change remains after unbuilt lines are left unchanged.

Renovate and Dependabot leave these digest pins to that workflow. Renovate still keeps the current PHP, Node, Composer, and zmsbase 8.4 tags.

That GHCR publish is the public half of the [CI/CD flow](../operations/ci-cd.md) (Quay mirror, GitLab Helm, OpenShift).

## Module dependency context

```mermaid
%%{init: {"flowchart": {"defaultRenderer":"elk"}}}%%
graph TD
    subgraph InfrastructureFoundation["Infrastructure Foundation"]
        PHPBASE["zmsbase<br>PHP Docker Base Images<br>Runtime Environment"]
    end

    zmsbackend --> zmsslim
    zmsbackend --> zmsclient
    zmsbackend --> zmsdldb
    zmsbackend --> zmsentities

    zmsadmin --> mellon
    zmsadmin --> zmsclient
    zmsadmin --> zmsslim
    zmsadmin --> zmsentities

    zmscalldisplay --> mellon
    zmscalldisplay --> zmsclient
    zmscalldisplay --> zmsentities
    zmscalldisplay --> zmsslim

    zmsstatistic --> mellon
    zmsstatistic --> zmsentities
    zmsstatistic --> zmsslim
    zmsstatistic --> zmsclient

    zmsmessaging --> mellon
    zmsmessaging --> zmsclient
    zmsmessaging --> zmsentities
    zmsmessaging --> zmsslim


    zmsclient --> zmsentities
    zmsclient --> zmsslim
    zmsclient --> mellon

    zmsentities --> mellon
    zmsslim --> mellon

    zmscitizenapi --> mellon
    zmscitizenapi --> zmsslim
    zmscitizenapi --> zmsclient
    zmscitizenapi --> zmsentities

    zmscitizenapi -.-> zmsbackend
    refarch_gateway -.-> zmscitizenapi
    zmscitizenview -.-> refarch_gateway

    PHPBASE -->|provides runtime for| zmsbackend
    PHPBASE -->|provides runtime for| zmsadmin
    PHPBASE -->|provides runtime for| zmscalldisplay
    PHPBASE -->|provides runtime for| zmsstatistic
    PHPBASE -->|provides runtime for| zmsmessaging
    PHPBASE -->|provides runtime for| zmsclient
    PHPBASE -->|provides runtime for| zmsentities
    PHPBASE -->|provides runtime for| zmsslim
    PHPBASE -->|provides runtime for| zmsdldb
    PHPBASE -->|provides runtime for| mellon
    PHPBASE -->|provides runtime for| zmscitizenapi

    subgraph refarch["refarch"]
        style refarch stroke-dasharray:5
        refarch_gateway
        zmscitizenview
    end

    subgraph zms_modules["ZMS PHP Modules"]
        style zms_modules stroke-dasharray:5 5 1 5
        zmsbackend
        zmsadmin
        zmscalldisplay
        zmsstatistic
        zmsmessaging
        zmsclient
        zmsentities
        zmsslim
        zmsdldb
        mellon
        zmscitizenapi
    end

    classDef foundation fill:#e3f2fd,stroke:#0277bd,stroke-width:3px
    classDef citizenapi fill:#e1f5fe,stroke:#01579b,stroke-width:2px
    classDef gateway fill:#f3e5f5,stroke:#4a148c,stroke-width:2px
    classDef citizenview fill:#e8f5e8,stroke:#1b5e20,stroke-width:2px

    class PHPBASE foundation
    class zmscitizenapi citizenapi
    class refarch_gateway gateway
    class zmscitizenview citizenview
```
