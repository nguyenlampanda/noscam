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
from urllib.parse import urlsplit, urljoin

BASE = "https://noscam.vn"
OUTPUT = Path("/var/lib/noscam-monitoring/website.json")

EXPECTED_REDIRECTS = {
    "/digital-services": "/social-services?platform=digital",
}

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
        try:
            return error.code, error.headers, ""
        finally:
            error.close()

    except Exception:
        return None, {}, ""

def verify_redirect(path, status, headers):
    target = EXPECTED_REDIRECTS[path]
    expected_url = BASE + target

    if status != 301:
        return False, "Expected HTTP 301; received " + str(status)

    location = headers.get("Location")

    if not location:
        return False, "Missing Location header"

    try:
        actual_url = urljoin(BASE + path, location)
    except (TypeError, ValueError):
        return False, "Invalid Location header"

    if actual_url != expected_url:
        return False, "Unexpected redirect destination"

    # Only fetch the explicitly approved same-origin target.
    # Automatic redirect following remains disabled.
    final_status, _, _ = fetch(target)

    if final_status != 200:
        return False, "301 -> target HTTP " + str(final_status)

    return True, "301 -> " + target + " -> 200"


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

        if path in EXPECTED_REDIRECTS:
            passed, detail = verify_redirect(path, status, headers)
            check(
                path + " - Expected redirect 301 -> 200",
                passed,
                "critical",
                detail,
            )
            continue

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
