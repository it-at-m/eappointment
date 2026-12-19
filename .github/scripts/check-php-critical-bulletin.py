#!/usr/bin/env python3
"""Find critical php.net bulletins published on one UTC date.

The Bluesky CVE bot reads the same Atom feed. This check keeps only entries
whose published date is the requested day, then keeps the critical notices
and critical or security releases among those entries.

Usage:
  check-php-critical-bulletin.py
  check-php-critical-bulletin.py --date 2026-12-17
  check-php-critical-bulletin.py --feed-file feed.atom --date 2026-12-16
"""

from __future__ import annotations

import argparse
import json
import re
import sys
import urllib.request
import xml.etree.ElementTree as ET
from datetime import date, datetime, timezone
from html import unescape

FEED_URL = "https://www.php.net/feed.atom"
USER_AGENT = "eappointment-php-bulletin-check (https://github.com/it-at-m/eappointment)"
ATOM = {"atom": "http://www.w3.org/2005/Atom"}


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--date", help="UTC date to keep, YYYY-MM-DD. Defaults to today.")
    parser.add_argument("--feed-file", help="Read this Atom file instead of php.net.")
    parser.add_argument("--feed-url", default=FEED_URL)
    args = parser.parse_args()

    day = date.fromisoformat(args.date) if args.date else datetime.now(timezone.utc).date()
    xml = read_feed(args.feed_file, args.feed_url)
    bulletins = critical_bulletins_on(xml, day)
    json.dump({"date": day.isoformat(), "bulletins": bulletins}, sys.stdout, indent=2)
    sys.stdout.write("\n")
    return 0


def read_feed(feed_file: str | None, feed_url: str) -> str:
    if feed_file:
        with open(feed_file, encoding="utf-8") as handle:
            return handle.read()
    request = urllib.request.Request(
        feed_url,
        headers={"User-Agent": USER_AGENT, "Accept": "application/atom+xml, application/xml, text/xml"},
    )
    with urllib.request.urlopen(request, timeout=30) as response:
        return response.read().decode("utf-8")


def critical_bulletins_on(xml: str, day: date) -> list[dict[str, str]]:
    root = ET.fromstring(xml)
    found: list[dict[str, str]] = []
    for entry in root.findall("atom:entry", ATOM):
        published = text_of(entry, "atom:published") or text_of(entry, "atom:updated")
        published_at = parse_stamp(published)
        if published_at is None or published_at.date() != day:
            continue
        title = plain(text_of(entry, "atom:title"))
        body = plain(content_of(entry))
        if not is_critical(title, body):
            continue
        found.append(
            {
                "title": title,
                "published": published_at.strftime("%Y-%m-%dT%H:%M:%SZ"),
                "url": entry_url(entry),
                "summary": summary_of(body),
            }
        )
    return found


def is_critical(title: str, body: str) -> bool:
    text = f"{title}\n{body}"
    if re.search(r"critical", title, re.I):
        return True
    if re.search(r"highest severity is critical", body, re.I):
        return True
    if re.search(r"critical vulnerabilit", body, re.I):
        return True
    if re.search(r"Released!?$", title) and re.search(r"security release", body, re.I):
        return True
    return False


def summary_of(body: str) -> str:
    sentence = re.split(r"(?<=[.!?])\s+", body, maxsplit=1)[0].strip()
    if len(sentence) > 280:
        return sentence[:277].rstrip() + "..."
    return sentence


def entry_url(entry: ET.Element) -> str:
    for link in entry.findall("atom:link", ATOM):
        if link.get("rel") == "alternate" and link.get("href"):
            return link.get("href", "")
    return text_of(entry, "atom:id")


def content_of(entry: ET.Element) -> str:
    content = entry.find("atom:content", ATOM)
    if content is None:
        return ""
    return "".join(content.itertext())


def text_of(entry: ET.Element, path: str) -> str:
    node = entry.find(path, ATOM)
    if node is None or node.text is None:
        return ""
    return node.text.strip()


def parse_stamp(value: str) -> datetime | None:
    if not value:
        return None
    try:
        stamp = datetime.fromisoformat(value.replace("Z", "+00:00"))
    except ValueError:
        return None
    if stamp.tzinfo is None:
        stamp = stamp.replace(tzinfo=timezone.utc)
    return stamp.astimezone(timezone.utc)


def plain(value: str) -> str:
    return re.sub(r"\s+", " ", unescape(value)).strip()


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except Exception as error:
        print(error, file=sys.stderr)
        raise SystemExit(1)
