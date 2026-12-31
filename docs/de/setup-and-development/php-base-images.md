# E-Appointment PHP-Basis-Images (`zmsbase`)

Infrastrukturgrundlage: Das Verzeichnis [`zmsbase`](https://github.com/it-at-m/eappointment/tree/main/zmsbase) in diesem Monorepo stellt standardisierte, vorgebaute PHP-Laufzeit-Images für eappointment-[Modul-Builds](https://github.com/it-at-m/eappointment/blob/main/.github/workflows/php-build-images.yaml) über das [Containerfile](https://github.com/it-at-m/eappointment/blob/main/.resources/Containerfile) bereit.

- Quellcode: [`zmsbase/`](https://github.com/it-at-m/eappointment/tree/main/zmsbase) in [it-at-m/eappointment](https://github.com/it-at-m/eappointment)
- Früheres Standalone-Repository: [it-at-m/eappointment-php-base](https://github.com/it-at-m/eappointment-php-base) (ersetzt durch `zmsbase`)
- Ursprüngliches Berliner Repository: [gitlab.com/eappointment/php-base](https://gitlab.com/eappointment/php-base)

## Image-Varianten und Verwendung

Basierend auf [`.github/workflows/zmsbase-build-images.yaml`](https://github.com/it-at-m/eappointment/blob/main/.github/workflows/zmsbase-build-images.yaml) veröffentlicht das Projekt diese Images:

- `8.4-base` und `8.4-dev` aus `zmsbase/php84/Dockerfile`
- `8.4-local-amd64` und `8.4-local-arm64` aus `zmsbase/php84-local/Dockerfile`
- `8.6-base` und `8.6-dev` aus `zmsbase/php86/Dockerfile` (PHP 8.6.0, veröffentlicht am 19. November 2026)
- `8.6-local-amd64` und `8.6-local-arm64` aus `zmsbase/php86-local/Dockerfile`

Die Rollenaufteilung:

- `8.4-base` ist die Produktionslaufzeit. Veröffentlichte Modul-Images kopieren die gebaute Anwendung auf dieses Image. Es enthält PHP-FPM, die benötigten PHP-Erweiterungen und die Laufzeitpakete dieser Images.
- `8.4-dev` baut auf `8.4-base` auf und ergänzt die Werkzeuge zum Bauen und Testen: Composer, Node.js, Python, Xdebug und die Locale `de_DE.UTF-8`. Modul-Image-Builds nutzen es als Compile-Stufe für `make live`. CI nutzt es für Unit-Tests, Codequalität, Datenbankdiagramme und `zmsclient`-Tests. Es landet nicht in Produktions-Images.
- Lokale Images (`8.4-local-*`) sind für lokale Entwicklung und `zmsautomation` gedacht. Devcontainer pinnt `8.4-local-amd64` und `8.4-local-arm64` per Digest. `8.6-local-*` steht zum Ausprobieren von PHP 8.6 bereit.
- `8.6-base` und `8.6-dev` folgen derselben Aufteilung und werden parallel zu den 8.4-Images gebaut. Sie sind noch nicht in Modul-Images oder CI eingebunden.

Modul-Dockerfiles und das [Containerfile](https://github.com/it-at-m/eappointment/blob/main/.resources/Containerfile) pinnen diese beiden Images mit Digest-Argumenten. `ZMSBASE_DEV_DIGEST` pinnt `8.4-dev` für die Compile-Stufe, die `make live` ausführt. `ZMSBASE_BASE_DIGEST` pinnt `8.4-base` für das veröffentlichte Produktions-Image. Der Build kopiert das kompilierte Modul auf `8.4-base`, daher bleibt `ZMSBASE_DEV_DIGEST` im Build und wird nicht zur Produktionslaufzeit.

Diese duale lokale Architektur unterstützt die Entwicklung auf macOS Apple Silicon und anderen Nicht-amd64-Umgebungen und bietet zugleich linux/amd64-Kompatibilität.

## Lokale Architekturunterstützung

Die Jobs `php_v8_4_local` und `php_v8_6_local` bauen Single-Architecture-Tags in einer Matrix:

- `linux/amd64` auf `ubuntu-latest` → `8.4-local-amd64` und `8.6-local-amd64`
- `linux/arm64` auf `ubuntu-24.04-arm` → `8.4-local-arm64` und `8.6-local-arm64`

Devcontainer wählt das passende digest-gepinnte lokale Image über [`.devcontainer/scripts/sync-php-base-tag.sh`](https://github.com/it-at-m/eappointment/blob/main/.devcontainer/scripts/sync-php-base-tag.sh), bevor Compose startet.

## Verhalten des Build- und Veröffentlichungs-Workflows

Workflow: [🐳 Build ZMS base images](https://github.com/it-at-m/eappointment/blob/main/.github/workflows/zmsbase-build-images.yaml) (`zmsbase-build-images.yaml`).

Er läuft bei:

- täglichem Zeitplan um `0 4 * * *` UTC ≈ 06:00 Europe/Berlin im Sommer. GitHub startet geplante Workflows auf dem Default-Branch `next`; der Morgenlauf checkt `main` aus und öffnet den Pull Request gegen `main`.
- manuellem `workflow_dispatch` auf jedem Branch (nach Änderungen an `zmsbase/` auf einem Feature-Branch, bevor CI neue Images braucht). Die Eingabe `php_version` baut `all`, `8.4` oder `8.6`.

Der Workflow vergleicht zuerst jeden Digest-Pin in den `zmsbase`-Dockerfiles mit dem Digest, den das Tag aktuell auf Docker Hub oder GHCR hat. Ist ein Pin veraltet, schreibt er den neuen Digest in die Arbeitskopie. Der Tagesplan baut danach nur die Images, deren Dockerfile-Pins sich geändert haben, etwa `composer:2`, `node:26-trixie`, `php:*-trixie` oder `ghcr.io/php/pie:bin`. Eine Änderung des `node:26-trixie`-Pins aktualisiert auch den vermerkten Node-Digest in den PHP-8.4- und PHP-8.6-Remote-Dockerfiles und baut diese Images neu. Schlägt ein Remote-Build fehl, bleibt der Dockerfile-Pin unverändert, damit der nächste geplante Lauf ihn erneut versucht. Sind alle Pins aktuell und ist `force` nicht gesetzt, endet der Lauf nach dieser Prüfung und veröffentlicht keine neuen Images. Ein manueller Lauf baut die angeforderte PHP-Linie nur, wenn sich deren Pins geändert haben, außer `force` ist gesetzt. Mit `force` kann die angeforderte Linie nach einer Dockerfile-Änderung ohne neuen Upstream-Pin neu gebaut werden; dieser Rebuild veröffentlicht Images neu und kann einen Digest-Pull-Request öffnen. Die committeten Dockerfiles bleiben unverändert, bis der Pull Request unten gemerged ist.

Jeder Image-Job meldet sich bei GHCR an, baut die Image-Targets, validiert den PHP-Start (`php-fpm -t` oder `php -v`) und pusht die resultierenden Tags nach:

- `ghcr.io/it-at-m/eappointment/zmsbase`

Nach einem erfolgreichen Image-Build öffnet der Workflow einen Pull Request gegen denselben Branch, auf dem er gelaufen ist, wenn sich ein Pin oder Digest geändert hat. Der Pull Request aktualisiert geänderte `zmsbase`-Dockerfile-Pins nur für Images, deren Build erfolgreich war. Nach einem PHP-8.4-Remote-Build aktualisiert er die gepinnten `8.4-dev`- und `8.4-base`-Digests in Modul-Dockerfiles, `.github/zmsbase-ci.Dockerfile` und `zmsclient/docker-compose.yml`. Nach einem PHP-8.4-Local-Build aktualisiert er `8.4-local-amd64` und `8.4-local-arm64` in den lokalen Compose-Dateien. CI-Jobs lesen den `8.4-dev`-Pin aus diesem Dockerfile. GitHub Actions öffnet diesen Pull Request als `github-actions[bot]`. Ein Lauf ohne veraltete Upstream-Pins öffnet keinen Pull Request, außer `force` veröffentlicht Images mit geänderten Digests neu. Eine Pin-Aktualisierung allein öffnet den Pull Request nicht, wenn der zugehörige Image-Build fehlschlägt.

Renovate und Dependabot überlassen diese Digest-Pins diesem Workflow. Renovate hält weiterhin die aktuellen PHP-, Node-, Composer- und zmsbase-8.4-Tags.

Dieser GHCR-Publish ist die öffentliche Hälfte des [CI/CD-Ablaufs](../operations/ci-cd.md) (Quay-Spiegel, GitLab-Helm, OpenShift).

## Modul-Abhängigkeitskontext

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

    PHPBASE -->|stellt Laufzeit bereit für| zmsbackend
    PHPBASE -->|stellt Laufzeit bereit für| zmsadmin
    PHPBASE -->|stellt Laufzeit bereit für| zmscalldisplay
    PHPBASE -->|stellt Laufzeit bereit für| zmsstatistic
    PHPBASE -->|stellt Laufzeit bereit für| zmsmessaging
    PHPBASE -->|stellt Laufzeit bereit für| zmsclient
    PHPBASE -->|stellt Laufzeit bereit für| zmsentities
    PHPBASE -->|stellt Laufzeit bereit für| zmsslim
    PHPBASE -->|stellt Laufzeit bereit für| zmsdldb
    PHPBASE -->|stellt Laufzeit bereit für| mellon
    PHPBASE -->|stellt Laufzeit bereit für| zmscitizenapi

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
