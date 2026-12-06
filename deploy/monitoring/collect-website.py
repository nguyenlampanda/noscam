#!/usr/bin/env python3

import argparse
import json
import os
import tempfile
import urllib.request
import urllib.error
import xml.etree.ElementTree as ET

from pathlib import Path
from html.parser import HTMLParser
from datetime import datetime, timezone
from urllib.parse import urlsplit

BASE = "https://noscam.vn"
OUTPUT = Path("/var/lib/noscam-monitoring/website.json")

PAGES = [
    "/",
    "/social-services",
    "/digital-services",
    "/blog",
    "/tang-follow-facebook",
]

HEADERS = [
    "Strict-Transport-Security",
    "Content-Security-Policy",
    "X-Content-Type-Options",
    "Referrer-Policy",
    "X-Frame-Options",
    "Permissions-Policy",
]

class Metadata(HTMLParser):
    def __init__(self):
        super().__init__()
        self.title = ""
        self.in_title = False
        self.description = None
        self.canonical = None
        self.robots = None
        self.h1 = 0

    def handle_starttag(self, tag, attrs):
        attrs = dict(attrs)

        if tag == "title":
            self.in_title = True

        if tag == "h1":
            self.h1 += 1

        if tag == "meta":
            name = attrs.get("name", "").lower()

            if name == "description":
                self.description = attrs.get("content")

            if name == "robots":
                self.robots = attrs.get("content")

        if tag == "link":
            if "canonical" in attrs.get("rel", "").lower().split():
                self.canonical = attrs.get("href")

    def handle_endtag(self, tag):
        if tag == "title":
            self.in_title = False

    def handle_data(self, data):
        if self.in_title:
            self.title += data

class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None

OPENER = urllib.request.build_opener(NoRedirect())

def fetch(path):
    try:
        request = urllib.request.Request(
            BASE + path,
            headers={
                "User-Agent":
                    "NoScam-ControlCenter-Audit/1.0"
            },
        )

        with OPENER.open(request, timeout=8) as response:
            body = response.read(2097153)

            if len(body) > 2097152:
                return None, {}, ""

            return (
                response.status,
                response.headers,
                body.decode("utf-8", errors="replace"),
            )

    except urllib.error.HTTPError as error:
        return error.code, {}, ""

    except Exception:
        return None, {}, ""

def collect():
    checks = []

    def check(label, passed, severity, detail=""):
        checks.append({
            "label": label,
            "passed": passed,
            "severity": severity,
            "detail": detail,
        })

    for path in PAGES:
        status, headers, body = fetch(path)

        check(
            path + " - HTTP 200",
            status == 200,
            "critical",
            str(status) if status is not None
            else "Connection unavailable",
        )

        if status != 200:
            continue

        parser = Metadata()
        parser.feed(body)

        check(
            path + " - Title",
            bool(parser.title.strip()),
            "warning",
        )

        check(
            path + " - Description",
            bool((parser.description or "").strip()),
            "warning",
        )

        check(
            path + " - Canonical",
            parser.canonical == BASE + path,
            "warning",
        )

        check(
            path + " - Indexability",
            "noindex" not in (parser.robots or "").lower()
            and "noindex" not in
                headers.get("X-Robots-Tag", "").lower(),
            "warning",
        )

        # Some public React routes have client-rendered H1.
        if path in [
            "/", "/blog", "/tang-follow-facebook"
        ]:
            check(
                path + " - Single H1",
                parser.h1 == 1,
                "warning",
                str(parser.h1),
            )

        if path == "/":
            for name in HEADERS:
                check(
                    name,
                    bool(headers.get(name)),
                    "warning",
                )

    status, headers, body = fetch("/robots.txt")

    check(
        "Robots.txt HTTP 200",
        status == 200,
        "critical",
    )

    if status == 200:
        check(
            "Robots.txt sitemap declaration",
            any(
                line.strip().lower() ==
                "sitemap: https://noscam.vn/sitemap.xml"
                for line in body.splitlines()
            ),
            "warning",
        )

    status, headers, body = fetch("/sitemap.xml")

    check(
        "Sitemap HTTP 200",
        status == 200,
        "critical",
    )

    if status == 200:
        try:
            root = ET.fromstring(body)

            urls = [
                (item.text or "").strip()
                for item in root.findall(".//{*}loc")
            ]

            check(
                "Sitemap XML valid",
                root.tag.split("}")[-1] == "urlset"
                and bool(urls),
                "critical",
            )

            check(
                "Sitemap unique URLs",
                len(urls) == len(set(urls)),
                "warning",
                str(len(urls)) + " URLs",
            )

            check(
                "Sitemap canonical host",
                all(
                    urlsplit(url).scheme == "https"
                    and urlsplit(url).netloc == "noscam.vn"
                    for url in urls
                ),
                "warning",
            )

        except ET.ParseError:
            check(
                "Sitemap XML valid",
                False,
                "critical",
            )

    return {
        "checked_at": datetime.now(timezone.utc).isoformat(),
        "checks": checks,
        "passed": sum(
            item["passed"] for item in checks
        ),
        "critical": sum(
            not item["passed"]
            and item["severity"] == "critical"
            for item in checks
        ),
        "warnings": sum(
            not item["passed"]
            and item["severity"] == "warning"
            for item in checks
        ),
    }

def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--dry-run", action="store_true")
    args = parser.parse_args()

    data = collect()

    if args.dry_run:
        print(json.dumps(data, indent=2))
        return

    if os.geteuid() != 0:
        raise SystemExit("Collector requires root")

    fd, temporary = tempfile.mkstemp(
        prefix=".website-",
        dir=OUTPUT.parent,
    )

    try:
        with os.fdopen(fd, "w") as stream:
            json.dump(data, stream)
            stream.flush()
            os.fsync(stream.fileno())

        os.chmod(temporary, 0o644)
        os.replace(temporary, OUTPUT)

    finally:
        if os.path.exists(temporary):
            os.unlink(temporary)

if __name__ == "__main__":
    main()
