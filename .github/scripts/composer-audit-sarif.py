#!/usr/bin/env python3
"""Run `composer audit` for every module and write one SARIF file for GitHub code scanning.

Usage: composer-audit-sarif.py OUTPUT.sarif

Exits non-zero without writing the file if any module could not be audited completely:
uploading a partial result would close alerts that are still open.
Findings do not change the exit code; they are reported as `findings=true|false` in GITHUB_OUTPUT.
"""

from __future__ import annotations

import json
import os
import re
import subprocess
import sys
from pathlib import Path

AUDIT_COMMAND = [
    "composer",
    "audit",
    "--locked",
    "--abandoned=report",
    "--format=json",
    "--no-interaction",
    "--no-plugins",
    "--no-scripts",
]

# severity: (SARIF level, security-severity score used by GitHub for low/medium/high/critical)
SEVERITIES = {
    "critical": ("error", "9.5"),
    "high": ("error", "8.0"),
    "medium": ("warning", "5.5"),
    "low": ("note", "2.0"),
}
DEFAULT_SEVERITY = "medium"


class AuditError(Exception):
    """A module could not be audited completely."""


def has_no_packages(lockfile: Path) -> bool:
    lock = json.loads(lockfile.read_text(encoding="utf-8"))
    return lock.get("packages") == [] and lock.get("packages-dev") == []


def run_audit(module: Path) -> tuple[dict, bool]:
    """Return the audit report and whether Composer considers the audit failed."""
    process = subprocess.run(AUDIT_COMMAND, cwd=module, capture_output=True, text=True, check=False)
    if process.returncode == 0 and not process.stdout.strip() and has_no_packages(module / "composer.lock"):
        # Composer skips the audit and prints no JSON when nothing is locked.
        return {"advisories": []}, False
    try:
        report = json.loads(process.stdout)
    except json.JSONDecodeError:
        report = None
    # Composer exits with 1 both for findings and for some errors, so the report has to be complete too.
    if (
        process.returncode not in (0, 1)
        or not isinstance(report, dict)
        or "advisories" not in report
        or report.get("unreachable-repositories")
    ):
        raise AuditError(
            f"{module.name}: composer audit did not complete (exit code {process.returncode})\n"
            f"{process.stderr.strip()}\n{process.stdout.strip()}"
        )
    return report, process.returncode != 0


def locked_versions(lockfile: Path) -> dict[str, tuple[str, int]]:
    """Map package name to its locked version and the line number of that version."""
    versions = {}
    lines = lockfile.read_text(encoding="utf-8").splitlines()
    for number, (line, following) in enumerate(zip(lines, lines[1:]), start=2):
        name = re.fullmatch(r'\s*"name": "([^"]+)",', line)
        version = re.fullmatch(r'\s*"version": "([^"]+)",', following)
        if name and version:
            versions[name[1].lower()] = (version[1], number)
    return versions


def entries(section: dict | list) -> list[tuple[str, dict]]:
    """Flatten {package: [entry, ...]}; Composer writes an empty map as []."""
    if not section:
        return []
    return [
        (package, entry)
        for package, items in section.items()
        # PHP encodes a list with gaps as an object
        for entry in (items.values() if isinstance(items, dict) else items)
    ]


def findings(report: dict) -> list[dict]:
    result = []
    for package, advisory in entries(report["advisories"]):
        severity = (advisory.get("severity") or "").lower()
        result.append(
            {
                "id": advisory["advisoryId"],
                "package": package,
                "title": advisory.get("title") or advisory["advisoryId"],
                "severity": severity if severity in SEVERITIES else DEFAULT_SEVERITY,
                "cve": advisory.get("cve") or "none",
                "affected": advisory.get("affectedVersions") or "unknown",
                "link": advisory.get("link"),
            }
        )
    # Packages on a filter list, for example known malware
    for package, entry in entries(report.get("filter", [])):
        list_name = entry.get("listName") or "filter list"
        result.append(
            {
                "id": entry.get("id") or f"{list_name}:{package}",
                "package": package,
                "title": f"Package is on the {list_name} list: {entry.get('reason') or 'no reason given'}",
                "severity": "critical",
                "cve": "none",
                "affected": entry.get("constraint") or "unknown",
                "link": entry.get("url"),
            }
        )
    return result


def to_rule(finding: dict) -> dict:
    title = f"{finding['package']}: {finding['title']}"
    details = [
        f"Package: {finding['package']}",
        f"Affected versions: {finding['affected']}",
        f"Severity: {finding['severity']}",
        f"CVE: {finding['cve']}",
    ]
    if finding["link"]:
        details.append(f"Advisory: {finding['link']}")
    rule = {
        "id": finding["id"],
        "shortDescription": {"text": title},
        "fullDescription": {"text": title},
        "help": {"text": "\n".join(details), "markdown": "\n".join(f"- {detail}" for detail in details)},
        "defaultConfiguration": {"level": SEVERITIES[finding["severity"]][0]},
        "properties": {
            "security-severity": SEVERITIES[finding["severity"]][1],
            "tags": ["security", "composer"],
        },
    }
    if finding["link"]:
        rule["helpUri"] = finding["link"]
    return rule


def to_result(module: str, finding: dict, version: str, line: int) -> dict:
    return {
        "ruleId": finding["id"],
        "level": SEVERITIES[finding["severity"]][0],
        "message": {
            "text": f"{finding['package']} {version} in {module}: {finding['title']} "
            f"(affected versions: {finding['affected']})"
        },
        "locations": [
            {
                "physicalLocation": {
                    "artifactLocation": {"uri": f"{module}/composer.lock"},
                    # The version line is the one a dependency update changes, so alerts match PR diffs.
                    "region": {"startLine": line},
                }
            }
        ],
    }


def write_summary(rows: list[str], module_count: int) -> None:
    lines = [f"### Composer audit: {len(rows)} finding(s) in {module_count} modules", ""]
    if rows:
        lines += ["| Module | Package | Version | Severity | Advisory |", "|---|---|---|---|---|", *rows]
    text = "\n".join(lines) + "\n"
    print(text)
    if path := os.environ.get("GITHUB_STEP_SUMMARY"):
        with open(path, "a", encoding="utf-8") as file:
            file.write(text)


def main() -> int:
    if len(sys.argv) != 2:
        print(__doc__, file=sys.stderr)
        return 2

    root = Path(__file__).resolve().parents[2]
    # Found by composer.json, so that Composer rejects a module whose composer.lock is missing.
    modules = sorted(manifest.parent for manifest in root.glob("*/composer.json"))
    if not modules:
        print("No composer.json found.", file=sys.stderr)
        return 1

    rules, results, rows, errors = {}, [], [], []
    failed = False
    for module in modules:
        try:
            report, module_failed = run_audit(module)
        except AuditError as error:
            errors.append(str(error))
            continue
        failed = failed or module_failed
        versions = locked_versions(module / "composer.lock")
        for finding in findings(report):
            version, line = versions.get(finding["package"].lower(), ("unknown version", 1))
            rules.setdefault(finding["id"], to_rule(finding))
            results.append(to_result(module.name, finding, version, line))
            title = finding["title"].replace("|", "\\|").replace("\n", " ")
            advisory = f"[{finding['id']}]({finding['link']})" if finding["link"] else finding["id"]
            rows.append(
                f"| {module.name} | {finding['package']} | {version} | {finding['severity']} | {advisory}: {title} |"
            )

    if errors:
        print("\n\n".join(errors), file=sys.stderr)
        return 1

    sarif = {
        "$schema": "https://json.schemastore.org/sarif-2.1.0.json",
        "version": "2.1.0",
        "runs": [
            {
                "tool": {
                    "driver": {
                        "name": "Composer Audit",
                        "informationUri": "https://getcomposer.org/doc/03-cli.md#audit",
                        "rules": list(rules.values()),
                    }
                },
                "results": results,
            }
        ],
    }
    Path(sys.argv[1]).write_text(json.dumps(sarif, indent=2), encoding="utf-8")
    write_summary(rows, len(modules))
    if path := os.environ.get("GITHUB_OUTPUT"):
        with open(path, "a", encoding="utf-8") as file:
            file.write(f"findings={'true' if failed else 'false'}\n")
    return 0


if __name__ == "__main__":
    sys.exit(main())
