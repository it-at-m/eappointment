#!/usr/bin/env python3
"""Scan Composer, npm, and Maven manifests and remove unused dependencies.

The scheduled workflow installs Composer dependencies first, then runs this
script. npm packages that already have a lockfile are installed here with
npm ci. Packages without a lockfile are scanned from source, and a removal
edits package.json only, so the job does not invent a package-lock.json.

Dry run writes the report and does not change files.
"""

from __future__ import annotations

import argparse
import json
import re
import subprocess
import sys
from pathlib import Path

COMPOSER_MODULES = (
    "mellon",
    "zmsadmin",
    "zmsbackend",
    "zmscalldisplay",
    "zmscitizenapi",
    "zmsclient",
    "zmsdldb",
    "zmsentities",
    "zmsmessaging",
    "zmsslim",
    "zmsstatistic",
    "zmsticketprinter",
)

NPM_MODULES = (
    "zmsadmin",
    "zmsbackend",
    "zmscalldisplay",
    "zmscitizenapi",
    "zmscitizenview",
    "zmsentities",
    "zmslayout/js",
    "zmslayout/scss",
    "zmsstatistic",
    "zmsticketprinter",
)

MAVEN_MODULE = "zmsautomation"

ECOSYSTEMS = ("composer", "npm", "maven")

DEPCHECK_SPEC = "depcheck@1.4.7"

DEPENDENCY_BLOCK = re.compile(
    r"[ \t]*<dependency>\s*.*?</dependency>[ \t]*\n?",
    re.DOTALL,
)
PLUGIN_OPEN = re.compile(r"<plugin(?:\s[^>]*)?>")
PLUGIN_CLOSE = re.compile(r"</plugin>")
MAVEN_COORDINATE = re.compile(
    r"([A-Za-z0-9_.-]+):([A-Za-z0-9_.-]+):(?:jar|war|pom|maven-plugin|ear|ejb):"
)


class CommandFailed(RuntimeError):
    pass


def load_ignores(text: str) -> dict[str, dict[str, set[str]]]:
    """Parse the small ignore file. Comments start with #."""
    ignores: dict[str, dict[str, set[str]]] = {name: {} for name in ECOSYSTEMS}
    ecosystem: str | None = None
    module: str | None = None

    for lineno, raw in enumerate(text.splitlines(), start=1):
        line = raw.split("#", 1)[0].rstrip()
        if not line.strip():
            continue

        if not line.startswith(" ") and re.fullmatch(r"[A-Za-z0-9_]+:", line.strip()):
            ecosystem = line.strip()[:-1]
            module = None
            if ecosystem not in ignores:
                raise ValueError(f"line {lineno}: unknown ecosystem {ecosystem!r}")
            continue

        module_match = re.fullmatch(r"  ([^:]+):\s*(?:\[\])?\s*", line)
        if module_match:
            if ecosystem is None:
                raise ValueError(f"line {lineno}: module listed before an ecosystem")
            module = module_match.group(1).strip()
            ignores[ecosystem].setdefault(module, set())
            continue

        package_match = re.fullmatch(r"    - (.+)", line)
        if package_match:
            if ecosystem is None or module is None:
                raise ValueError(f"line {lineno}: package listed before a module")
            package = package_match.group(1).strip().strip("'\"")
            if package:
                ignores[ecosystem][module].add(package)
            continue

        raise ValueError(f"line {lineno}: cannot parse {raw!r}")

    return ignores


def merge_ignores(
    *sources: dict[str, dict[str, set[str]]],
) -> dict[str, dict[str, set[str]]]:
    """Union package names. A later review on the open pull request stays excluded."""
    merged: dict[str, dict[str, set[str]]] = {name: {} for name in ECOSYSTEMS}
    for source in sources:
        for ecosystem, modules in source.items():
            for module, packages in modules.items():
                merged[ecosystem].setdefault(module, set()).update(packages)
    return merged


def render_ignores(existing: str, ignores: dict[str, dict[str, set[str]]]) -> str:
    """Rewrite package lists and keep the comment header of the current file."""
    header: list[str] = []
    for line in existing.splitlines():
        stripped = line.strip()
        if stripped.startswith("#") or stripped == "":
            header.append(line)
            continue
        break
    while header and header[-1].strip() == "":
        header.pop()

    known = {
        "composer": COMPOSER_MODULES,
        "npm": NPM_MODULES,
        "maven": (MAVEN_MODULE,),
    }
    lines = header + [""]
    for ecosystem in ECOSYSTEMS:
        lines.append(f"{ecosystem}:")
        for module in known[ecosystem]:
            packages = sorted(ignores.get(ecosystem, {}).get(module, set()))
            if not packages:
                lines.append(f"  {module}: []")
                continue
            lines.append(f"  {module}:")
            lines.extend(f"    - {package}" for package in packages)
        lines.append("")
    return "\n".join(lines).rstrip() + "\n"


def validate_ignores(ignores: dict[str, dict[str, set[str]]]) -> None:
    known = {
        "composer": set(COMPOSER_MODULES),
        "npm": set(NPM_MODULES),
        "maven": {MAVEN_MODULE},
    }
    for ecosystem, modules in ignores.items():
        unknown = sorted(set(modules) - known[ecosystem])
        if unknown:
            joined = ", ".join(unknown)
            raise ValueError(
                f"{ecosystem} ignore list names modules that are not scanned: {joined}"
            )


def parse_composer_unused(document: dict) -> list[str]:
    packages = document.get("unused-packages", [])
    if not isinstance(packages, list) or not all(isinstance(item, str) for item in packages):
        raise ValueError("composer-unused JSON has no unused-packages list")
    return sorted(set(packages))


def parse_depcheck(document: dict) -> list[str]:
    unused: set[str] = set()
    for key in ("dependencies", "devDependencies"):
        values = document.get(key, [])
        if not isinstance(values, list) or not all(isinstance(item, str) for item in values):
            raise ValueError(f"depcheck JSON field {key} is not a list of package names")
        unused.update(values)
    return sorted(unused)


def parse_maven_unused(log: str) -> list[tuple[str, str]]:
    """Coordinates from the 'Unused declared dependencies found' section only."""
    found: list[tuple[str, str]] = []
    in_section = False
    for line in log.splitlines():
        if "Unused declared dependencies found:" in line:
            in_section = True
            continue
        if not in_section:
            continue
        if (
            "Used undeclared dependencies found:" in line
            or "Non-test scoped test only dependencies found:" in line
            or "[INFO]" in line
        ):
            break
        match = MAVEN_COORDINATE.search(line)
        if match:
            found.append((match.group(1), match.group(2)))
    return sorted(set(found))


def inside_plugin(xml: str, index: int) -> bool:
    head = xml[:index]
    return len(PLUGIN_OPEN.findall(head)) > len(PLUGIN_CLOSE.findall(head))


def remove_maven_dependencies(xml: str, coordinates: set[tuple[str, str]]) -> str:
    """Drop matching project and profile dependencies. Plugin dependencies stay."""

    def replace(match: re.Match[str]) -> str:
        if not coordinates or inside_plugin(xml, match.start()):
            return match.group(0)
        group = re.search(r"<groupId>\s*([^<]+?)\s*</groupId>", match.group(0))
        artifact = re.search(r"<artifactId>\s*([^<]+?)\s*</artifactId>", match.group(0))
        if not group or not artifact:
            return match.group(0)
        key = (group.group(1), artifact.group(1))
        if key not in coordinates:
            return match.group(0)
        return ""

    return DEPENDENCY_BLOCK.sub(replace, xml)


def render_pr_body(findings: list[dict[str, str]], lockfiles: list[str], mode: str) -> str:
    lines = [
        "## Unused dependencies",
        "",
    ]
    if mode == "dry-run":
        lines.append("Dry run. No files were changed.")
        lines.append("")

    if not findings:
        lines.append("No unused Composer, npm, or Maven dependencies were reported.")
    else:
        if mode == "apply":
            lines.append(
                "Removes dependencies the scanners reported. "
                "`composer remove` and `npm uninstall` regenerate the lockfiles. "
                "Maven has no lockfile, so that change is only `zmsautomation/pom.xml`."
            )
        else:
            lines.append("These dependencies would be removed.")
        lines.append("")
        lines.append("| Module | Ecosystem | Package | Tool |")
        lines.append("|---|---|---|---|")
        for finding in findings:
            lines.append(
                "| {module} | {ecosystem} | `{package}` | {tool} |".format(**finding)
            )

    if lockfiles:
        lines.extend(["", "Lockfiles rewritten in this pull request:", ""])
        for path in lockfiles:
            lines.append(f"- `{path}`")
        lines.append("")
        lines.append(
            "A lockfile diff also drops transitive packages that were present only because of a removed dependency."
        )

    lines.extend(
        [
            "",
            "A package that should stay is added to `.github/unused-dependencies.yml` in this pull request.",
            "The next run reads that file from `next`.",
            "",
            "Closing this pull request without merging does not suppress a package. The next weekly run opens it again.",
            "",
        ]
    )
    return "\n".join(lines)


def _run(cmd: list[str], cwd: Path) -> subprocess.CompletedProcess[str]:
    return subprocess.run(
        cmd,
        cwd=cwd,
        text=True,
        capture_output=True,
        check=False,
    )


def _fail(cmd: list[str], proc: subprocess.CompletedProcess[str]) -> None:
    detail = (proc.stderr or proc.stdout or "").strip()
    rendered = " ".join(cmd)
    raise CommandFailed(f"command failed ({proc.returncode}): {rendered}\n{detail}")


def _read_json(path: Path) -> dict:
    try:
        document = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as exc:
        raise CommandFailed(f"expected JSON at {path}: {exc}") from exc
    if not isinstance(document, dict):
        raise CommandFailed(f"expected a JSON object at {path}")
    return document


def _parse_json_text(text: str, label: str) -> dict:
    start = text.find("{")
    if start < 0:
        raise CommandFailed(f"{label} did not print a JSON object\n{text.strip()}")
    try:
        document, _ = json.JSONDecoder().raw_decode(text[start:])
    except json.JSONDecodeError as exc:
        raise CommandFailed(f"{label} printed invalid JSON: {exc}\n{text.strip()}") from exc
    if not isinstance(document, dict):
        raise CommandFailed(f"{label} JSON is not an object")
    return document


def composer_symbol_files(module_dir: Path) -> list[Path]:
    """PHP files composer-unused does not scan because they are outside src/."""
    files = [
        module_dir / name
        for name in ("config.php", "config.example.php", "bootstrap.php")
        if (module_dir / name).is_file()
    ]
    bin_dir = module_dir / "bin"
    if bin_dir.is_dir():
        files.extend(sorted(path for path in bin_dir.rglob("*.php") if path.is_file()))
    return files


def php_single_quoted(value: str) -> str:
    return "'" + value.replace("\\", "\\\\").replace("'", "\\'") + "'"


def write_composer_unused_config(path: Path, package: str, files: list[Path]) -> None:
    listed = ",\n".join(f"        {php_single_quoted(str(file))}" for file in files)
    path.write_text(
        "\n".join(
            [
                "<?php",
                "",
                "use ComposerUnused\\ComposerUnused\\Configuration\\Configuration;",
                "",
                "return static function (Configuration $config): Configuration {",
                "    return $config->setAdditionalFilesFor(",
                f"        {php_single_quoted(package)},",
                "        [",
                listed,
                "        ]",
                "    );",
                "};",
                "",
            ]
        ),
        encoding="utf-8",
    )


def scan_composer(repo: Path, module: str, ignored: set[str]) -> list[str]:
    module_dir = repo / module
    report = module_dir / ".composer-unused.json"
    config = module_dir / ".composer-unused.php"
    manifest = json.loads((module_dir / "composer.json").read_text(encoding="utf-8"))
    package = manifest.get("name")
    extra = composer_symbol_files(module_dir)
    cmd = [
        "composer-unused",
        "--output-format=json",
        "--no-progress",
        f"--output-file={report}",
        str(module_dir / "composer.json"),
    ]
    if package and extra:
        write_composer_unused_config(config, package, extra)
        cmd.append(f"--configuration={config}")
    cmd.extend(f"--excludePackage={package_name}" for package_name in sorted(ignored))
    proc = _run(cmd, module_dir)
    try:
        if proc.returncode not in (0, 1) or not report.is_file():
            _fail(cmd, proc)
        packages = parse_composer_unused(_read_json(report))
    finally:
        report.unlink(missing_ok=True)
        config.unlink(missing_ok=True)
    return [package_name for package_name in packages if package_name not in ignored]


def scan_npm(repo: Path, module: str, ignored: set[str]) -> list[str]:
    module_dir = repo / module
    lock = module_dir / "package-lock.json"
    if lock.is_file():
        install = _run(["npm", "ci", "--ignore-scripts"], module_dir)
        if install.returncode != 0:
            _fail(["npm", "ci", "--ignore-scripts"], install)

    cmd = ["npx", "--yes", DEPCHECK_SPEC, "--json"]
    if ignored:
        cmd.append("--ignores=" + ",".join(sorted(ignored)))
    proc = _run(cmd, module_dir)
    try:
        document = _parse_json_text(proc.stdout, f"depcheck {module}")
    except CommandFailed:
        if proc.returncode not in (0, 1, 255):
            _fail(cmd, proc)
        raise
    if proc.returncode not in (0, 1, 255):
        _fail(cmd, proc)
    return [package for package in parse_depcheck(document) if package not in ignored]


def scan_maven(repo: Path, ignored: set[str]) -> list[tuple[str, str]]:
    pom = repo / MAVEN_MODULE / "pom.xml"
    cmd = ["mvn", "-B", "-f", str(pom), "-Pataf", "dependency:analyze"]
    proc = _run(cmd, repo)
    if proc.returncode != 0:
        _fail(cmd, proc)
    ignored_coords = set()
    for entry in ignored:
        group, separator, artifact = entry.partition(":")
        if not separator or not group or not artifact:
            raise CommandFailed(
                f"maven ignore entry {entry!r} must be groupId:artifactId"
            )
        ignored_coords.add((group, artifact))
    return [
        coord
        for coord in parse_maven_unused(proc.stdout + "\n" + proc.stderr)
        if coord not in ignored_coords
    ]


def apply_composer(repo: Path, module: str, packages: list[str]) -> None:
    if not packages:
        return
    cmd = [
        "composer",
        "remove",
        "--no-interaction",
        "--no-scripts",
        "--working-dir",
        module,
        *packages,
    ]
    proc = _run(cmd, repo)
    if proc.returncode != 0:
        _fail(cmd, proc)


def apply_npm(repo: Path, module: str, packages: list[str]) -> None:
    if not packages:
        return
    module_dir = repo / module
    cmd = ["npm", "uninstall", "--ignore-scripts", *packages]
    if not (module_dir / "package-lock.json").is_file():
        cmd.append("--no-package-lock")
    proc = _run(cmd, module_dir)
    if proc.returncode != 0:
        _fail(cmd, proc)


def apply_maven(repo: Path, coordinates: list[tuple[str, str]]) -> None:
    if not coordinates:
        return
    pom = repo / MAVEN_MODULE / "pom.xml"
    original = pom.read_text(encoding="utf-8")
    updated = remove_maven_dependencies(original, set(coordinates))
    if updated == original:
        joined = ", ".join(f"{group}:{artifact}" for group, artifact in coordinates)
        raise CommandFailed(f"pom.xml still declares unused dependencies: {joined}")
    pom.write_text(updated, encoding="utf-8")


def git_status(repo: Path) -> list[tuple[str, str]]:
    proc = _run(["git", "status", "--porcelain"], repo)
    if proc.returncode != 0:
        _fail(["git", "status", "--porcelain"], proc)
    entries: list[tuple[str, str]] = []
    for line in proc.stdout.splitlines():
        if len(line) < 4:
            continue
        entries.append((line[:2], line[3:]))
    return entries


def lockfiles_from_status(entries: list[tuple[str, str]]) -> list[str]:
    paths = []
    for code, path in entries:
        if code == "??":
            continue
        if path.endswith("composer.lock") or path.endswith("package-lock.json"):
            paths.append(path)
    return sorted(paths)


def new_lockfiles(entries: list[tuple[str, str]]) -> list[str]:
    return sorted(
        path
        for code, path in entries
        if code == "??" and (path.endswith("composer.lock") or path.endswith("package-lock.json"))
    )


def finding(ecosystem: str, module: str, package: str, tool: str) -> dict[str, str]:
    return {
        "ecosystem": ecosystem,
        "module": module,
        "package": package,
        "tool": tool,
    }


def collect(repo: Path, ignores: dict[str, dict[str, set[str]]]) -> list[dict[str, str]]:
    findings: list[dict[str, str]] = []
    for module in COMPOSER_MODULES:
        ignored = ignores["composer"].get(module, set())
        for package in scan_composer(repo, module, ignored):
            findings.append(finding("composer", module, package, "composer-unused"))
    for module in NPM_MODULES:
        ignored = ignores["npm"].get(module, set())
        for package in scan_npm(repo, module, ignored):
            findings.append(finding("npm", module, package, "depcheck"))
    ignored_maven = ignores["maven"].get(MAVEN_MODULE, set())
    for group, artifact in scan_maven(repo, ignored_maven):
        findings.append(
            finding("maven", MAVEN_MODULE, f"{group}:{artifact}", "mvn dependency:analyze")
        )
    return findings


def apply_findings(repo: Path, findings: list[dict[str, str]]) -> None:
    by_composer: dict[str, list[str]] = {module: [] for module in COMPOSER_MODULES}
    by_npm: dict[str, list[str]] = {module: [] for module in NPM_MODULES}
    maven: list[tuple[str, str]] = []
    for item in findings:
        if item["ecosystem"] == "composer":
            by_composer[item["module"]].append(item["package"])
        elif item["ecosystem"] == "npm":
            by_npm[item["module"]].append(item["package"])
        else:
            group, artifact = item["package"].split(":", 1)
            maven.append((group, artifact))
    for module, packages in by_composer.items():
        apply_composer(repo, module, packages)
    for module, packages in by_npm.items():
        apply_npm(repo, module, packages)
    apply_maven(repo, maven)


def write_outputs(
    report_path: Path,
    body_path: Path,
    mode: str,
    findings: list[dict[str, str]],
    lockfiles: list[str],
) -> None:
    report_path.parent.mkdir(parents=True, exist_ok=True)
    body_path.parent.mkdir(parents=True, exist_ok=True)
    report_path.write_text(
        json.dumps(
            {"mode": mode, "findings": findings, "lockfiles": lockfiles},
            indent=2,
        )
        + "\n",
        encoding="utf-8",
    )
    body_path.write_text(
        render_pr_body(findings, lockfiles, mode),
        encoding="utf-8",
    )


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--mode", choices=("apply", "dry-run"), required=True)
    parser.add_argument("--repo-root", type=Path, default=Path("."))
    parser.add_argument("--report", type=Path, required=True)
    parser.add_argument("--pr-body", type=Path, required=True)
    parser.add_argument(
        "--ignore-file",
        type=Path,
        default=Path(".github/unused-dependencies.yml"),
    )
    parser.add_argument(
        "--also-ignore-file",
        type=Path,
        help="Ignore entries from the open removal pull request. Unioned with --ignore-file.",
    )
    args = parser.parse_args(argv)
    repo = args.repo_root.resolve()
    ignore_path = args.ignore_file
    if not ignore_path.is_absolute():
        ignore_path = repo / ignore_path

    try:
        current_text = ignore_path.read_text(encoding="utf-8")
        ignores = load_ignores(current_text)
        extra_path = args.also_ignore_file
        if extra_path is not None and extra_path.is_file():
            ignores = merge_ignores(ignores, load_ignores(extra_path.read_text(encoding="utf-8")))
        validate_ignores(ignores)
        findings = collect(repo, ignores)
        lockfiles: list[str] = []
        if args.mode == "apply" and findings:
            apply_findings(repo, findings)
            updated_ignores = render_ignores(current_text, ignores)
            if updated_ignores != current_text:
                ignore_path.write_text(updated_ignores, encoding="utf-8")
            status = git_status(repo)
            invented = new_lockfiles(status)
            if invented:
                joined = ", ".join(invented)
                raise CommandFailed(
                    f"refusing to add lockfiles that were not already in the tree: {joined}"
                )
            lockfiles = lockfiles_from_status(status)
        write_outputs(args.report, args.pr_body, args.mode, findings, lockfiles)
    except (CommandFailed, ValueError, OSError) as exc:
        print(exc, file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
