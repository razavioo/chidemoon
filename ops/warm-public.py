"""Warm only anonymous, public landing pages linked from the current home page."""
import re
import time
from html.parser import HTMLParser
from urllib.parse import urlsplit
from urllib.request import build_opener, HTTPRedirectHandler, Request
from urllib.error import URLError
from http.client import HTTPException

BASE = "https://chidemoon.com"
FIXED = ["/", "/shop/", "/shop-the-look/", "/shop-the-look/room/", "/shop-the-look/styles/"]
LIMITS = {"product": 4, "product-category": 2, "looks": 2, "shopthelook": 2}


class DirectOnly(HTTPRedirectHandler):
    def redirect_request(self, *args):
        return None


class Featured(HTMLParser):
    def __init__(self):
        super().__init__()
        self.links = {name: [] for name in LIMITS}
        self.main = False

    def handle_endtag(self, tag):
        if tag == "main":
            self.main = False

    def handle_starttag(self, tag, attrs):
        if tag == "main":
            self.main = True
        if tag != "a" or not self.main:
            return
        try:
            url = urlsplit(dict(attrs).get("href") or "")
        except ValueError:
            return
        if url.scheme not in ("", "https") or url.netloc not in ("", "chidemoon.com") or url.query:
            return
        path = url.path
        if len(path) > 1024 or not re.fullmatch(r"/(?:product|product-category|looks|shopthelook/(?:room|style))/(?:(?:[a-zA-Z0-9_-]|%[89a-fA-F][a-fA-F0-9])+/)+", path):
            return
        key = path.split("/")[1]
        if len(self.links[key]) < LIMITS[key] and path not in self.links[key]:
            self.links[key].append(path)


def warm():
    opener = build_opener(DirectOnly)
    parser = Featured()
    queue = list(FIXED)
    end = time.monotonic() + 48
    for path in queue:
        if time.monotonic() >= end:
            break
        try:
            request = Request(BASE + path, headers={"User-Agent": "Chidemoon-Warm/1.0"})
            with opener.open(request, timeout=9) as response:
                if path == "/" and response.status == 200:
                    parser.feed(response.read(3000000).decode("utf-8", "replace"))
                    for links in parser.links.values():
                        queue.extend(links)
                else:
                    response.read(3000000)
                print(path.split("/")[1] or "home", response.status, response.headers.get("X-Chidemoon-Cache"))
        except (URLError, HTTPException, OSError):
            continue


if __name__ == "__main__":
    warm()
