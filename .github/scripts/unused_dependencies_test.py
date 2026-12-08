#!/usr/bin/env python3
"""Unit tests for the unused-dependency scanner. No network and no package installs."""

from __future__ import annotations

import json
import unittest
from pathlib import Path

import unused_dependencies as scanner

REPO = Path(__file__).resolve().parents[2]


class IgnoreFileTest(unittest.TestCase):
    def test_committed_ignore_file_matches_scanned_modules(self) -> None:
        text = (REPO / ".github/unused-dependencies.yml").read_text(encoding="utf-8")
        ignores = scanner.load_ignores(text)
        scanner.validate_ignores(ignores)
        self.assertEqual(set(ignores["composer"]), set(scanner.COMPOSER_MODULES))
        self.assertEqual(set(ignores["npm"]), set(scanner.NPM_MODULES))
        self.assertEqual(set(ignores["maven"]), {scanner.MAVEN_MODULE})

    def test_comments_and_package_entries(self) -> None:
        text = """
# header
composer:
  zmsadmin: []  # none yet
  zmsbackend:
    - roave/security-advisories # intentional
npm:
  zmsadmin:
    - eslint
maven:
  zmsautomation:
    - org.projectlombok:lombok
"""
        ignores = scanner.load_ignores(text)
        self.assertEqual(ignores["composer"]["zmsbackend"], {"roave/security-advisories"})
        self.assertEqual(ignores["composer"]["zmsadmin"], set())
        self.assertEqual(ignores["npm"]["zmsadmin"], {"eslint"})
        self.assertEqual(ignores["maven"]["zmsautomation"], {"org.projectlombok:lombok"})

    def test_open_pull_request_exclusions_are_kept(self) -> None:
        base = scanner.load_ignores("composer:\n  zmsadmin: []\n")
        reviewed = scanner.load_ignores(
            "composer:\n  zmsadmin:\n    - roave/security-advisories\n"
        )
        merged = scanner.merge_ignores(base, reviewed)
        rendered = scanner.render_ignores("# keep\n\ncomposer:\n  zmsadmin: []\n", merged)
        self.assertIn("# keep", rendered)
        self.assertIn("roave/security-advisories", rendered)
        self.assertEqual(
            scanner.load_ignores(rendered)["composer"]["zmsadmin"],
            {"roave/security-advisories"},
        )

    def test_unknown_module_is_rejected(self) -> None:
        ignores = scanner.load_ignores("composer:\n  not-a-module: []\n")
        with self.assertRaises(ValueError):
            scanner.validate_ignores(ignores)


class ParserTest(unittest.TestCase):
    def test_composer_unused_json(self) -> None:
        packages = scanner.parse_composer_unused(
            {"unused-packages": ["b/b", "a/a", "a/a"], "used-packages": []}
        )
        self.assertEqual(packages, ["a/a", "b/b"])

    def test_depcheck_uses_both_dependency_lists(self) -> None:
        packages = scanner.parse_depcheck(
            {"dependencies": ["leftpad"], "devDependencies": ["eslint"], "missing": {"express": []}}
        )
        self.assertEqual(packages, ["eslint", "leftpad"])

    def test_maven_section_stops_before_the_next_warning(self) -> None:
        log = """
[WARNING] Used undeclared dependencies found:
[WARNING]    org.example:used:jar:1.0:compile
[WARNING] Unused declared dependencies found:
[WARNING]    org.projectlombok:lombok:jar:1.18.48:test
[WARNING]    io.rest-assured:rest-assured:jar:7.0.0:test
[WARNING] Non-test scoped test only dependencies found:
[WARNING]    org.example:foo:jar:1:compile
[INFO] BUILD SUCCESS
"""
        self.assertEqual(
            scanner.parse_maven_unused(log),
            [("io.rest-assured", "rest-assured"), ("org.projectlombok", "lombok")],
        )


class PomEditTest(unittest.TestCase):
    POM = """
<project>
  <dependencies>
    <dependency>
      <groupId>org.projectlombok</groupId>
      <artifactId>lombok</artifactId>
      <version>1</version>
    </dependency>
    <dependency>
      <groupId>org.junit</groupId>
      <artifactId>junit</artifactId>
    </dependency>
  </dependencies>
  <build>
    <plugins>
      <plugin>
        <artifactId>flyway-maven-plugin</artifactId>
        <dependencies>
          <dependency>
            <groupId>org.projectlombok</groupId>
            <artifactId>lombok</artifactId>
            <version>1</version>
          </dependency>
        </dependencies>
      </plugin>
    </plugins>
  </build>
</project>
"""

    def test_project_dependency_is_removed_and_plugin_dependency_stays(self) -> None:
        updated = scanner.remove_maven_dependencies(self.POM, {("org.projectlombok", "lombok")})
        project_deps = updated.split("<build>", 1)[0]
        self.assertNotIn("<artifactId>lombok</artifactId>", project_deps)
        self.assertIn("<artifactId>junit</artifactId>", project_deps)
        plugin = updated.split("<plugin>", 1)[1]
        self.assertIn("<artifactId>lombok</artifactId>", plugin)
        self.assertEqual(updated.count("<artifactId>lombok</artifactId>"), 1)


class ReportTest(unittest.TestCase):
    def test_pull_request_body_lists_findings_and_lockfiles(self) -> None:
        body = scanner.render_pr_body(
            [
                {
                    "ecosystem": "composer",
                    "module": "zmsadmin",
                    "package": "foo/bar",
                    "tool": "composer-unused",
                }
            ],
            ["zmsadmin/composer.lock"],
            "apply",
        )
        self.assertIn("`foo/bar`", body)
        self.assertIn("`zmsadmin/composer.lock`", body)
        self.assertIn("composer-unused", body)

    def test_workflow_scans_the_same_composer_modules(self) -> None:
        workflow = (REPO / ".github/workflows/unused-dependencies.yaml").read_text(encoding="utf-8")
        for module in scanner.COMPOSER_MODULES:
            self.assertIn(f"working-directory: {module}\n", workflow)
        self.assertIn("UNUSED_DEPS_PR_TOKEN", workflow)
        self.assertIn("chore/unused-dependencies", workflow)
        self.assertIn("contents: read", workflow)
        self.assertIn("pull-requests: read", workflow)
        self.assertNotIn("pull-requests: write", workflow)
        self.assertIn("state=open", workflow)
        self.assertIn("--also-ignore-file", workflow)
        self.assertIn("composer-unused:0.9.9", workflow)
        self.assertIn("depcheck@1.4.7", scanner.DEPCHECK_SPEC)


class OutputTest(unittest.TestCase):
    def test_report_json_shape(self) -> None:
        report = REPO / ".github/scripts/.tmp-report.json"
        body = REPO / ".github/scripts/.tmp-body.md"
        self.addCleanup(report.unlink, missing_ok=True)
        self.addCleanup(body.unlink, missing_ok=True)
        scanner.write_outputs(report, body, "dry-run", [], [])
        document = json.loads(report.read_text(encoding="utf-8"))
        self.assertEqual(document["mode"], "dry-run")
        self.assertEqual(document["findings"], [])
        self.assertIn("No unused Composer", body.read_text(encoding="utf-8"))


if __name__ == "__main__":
    unittest.main()
