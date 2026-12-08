"""Writes the badges of the READMEs (.github/badges/*.svg) from the repository itself.

GitHub shows README images through its image proxy, which often fails to fetch shields.io in time: the badges were
broken one page load out of two. These are plain SVG files served from this repository instead, and they say only
what the repository holds:
- the version of each package: php/src/Client.php (VERSION), python/pyproject.toml, node/package.json, the plugin
  header;
- the versions tested: the matrices of .github/workflows/ci.yml and wordpress.yml.

    python3 .github/badges.py           # writes the badges
    python3 .github/badges.py --check   # fails if one is out of date (the CI runs it)
"""
from __future__ import annotations

import html
import json
import re
import sys
import tomllib
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / ".github" / "badges"

# Width of the characters in Verdana 11px, as shields.io measures them (close enough for the others)
WIDTHS = {" ": 3.9, ".": 4.0, "-": 4.6, "/": 4.6, "(": 4.5, ")": 4.5, "+": 8.4, "1": 7.0, "I": 4.2, "i": 3.1,
          "l": 3.1, "j": 3.4, "f": 3.9, "t": 4.3, "r": 4.7, "m": 10.7, "w": 9.0, "M": 9.9, "W": 11.0}


def width(text: str) -> float:
    return sum(WIDTHS.get(c, 7.6 if c.isupper() else 7.0 if c.isdigit() else 6.4) for c in text)


def badge(label: str, value: str, color: str) -> str:
    """A flat badge, drawn like the ones of shields.io."""
    lw, vw = round(width(label) + 10), round(width(value) + 10)
    total = lw + vw
    label, value = html.escape(label), html.escape(value)
    return f"""<svg xmlns="http://www.w3.org/2000/svg" width="{total}" height="20" role="img" aria-label="{label}: {value}">
<title>{label}: {value}</title>
<linearGradient id="s" x2="0" y2="100%"><stop offset="0" stop-color="#bbb" stop-opacity=".1"/><stop offset="1" stop-opacity=".1"/></linearGradient>
<clipPath id="r"><rect width="{total}" height="20" rx="3" fill="#fff"/></clipPath>
<g clip-path="url(#r)"><rect width="{lw}" height="20" fill="#555"/><rect x="{lw}" width="{vw}" height="20" fill="{color}"/><rect width="{total}" height="20" fill="url(#s)"/></g>
<g fill="#fff" text-anchor="middle" font-family="Verdana,Geneva,DejaVu Sans,sans-serif" font-size="11">
<text x="{lw / 2}" y="15" fill="#010101" fill-opacity=".3">{label}</text><text x="{lw / 2}" y="14">{label}</text>
<text x="{lw + vw / 2}" y="15" fill="#010101" fill-opacity=".3">{value}</text><text x="{lw + vw / 2}" y="14">{value}</text>
</g>
</svg>
"""


def versions(values: list[str]) -> str:
    """The range of the versions tested: "7.4 to 8.6" (a moving "latest" is left out)."""
    pinned = sorted({v for v in values if v != "latest"}, key=lambda v: [int(p) for p in v.split(".")])
    return pinned[0] if len(pinned) == 1 else f"{pinned[0]} to {pinned[-1]}"


def matrix(workflow: str, key: str) -> list[str]:
    """Values of one key of a workflow matrix: a list (key: ["a", "b"]) or include rows ({ key: "a", … })."""
    text = (ROOT / ".github" / "workflows" / workflow).read_text()
    listed = re.search(rf"^\s*{key}: \[([^\]]*)\]", text, re.M)
    if listed:
        return re.findall(r'"([^"]+)"', listed.group(1))
    return re.findall(rf'\b{key}: "([^"]+)"', text)


def badges() -> dict[str, str]:
    php = re.search(r"VERSION = '([^']+)'", (ROOT / "php/src/Client.php").read_text()).group(1)
    python = tomllib.loads((ROOT / "python/pyproject.toml").read_text())["project"]["version"]
    node = json.loads((ROOT / "node/package.json").read_text())["version"]
    plugin = re.search(r"^ \* Version:\s+(\S+)", (ROOT / "wordpress/tyler-captcha/tyler-captcha.php").read_text(),
                       re.M).group(1)
    return {
        "php-version": badge("packagist", f"v{php}", "#f28d1a"),
        "php-tested": badge("PHP tested", versions(matrix("ci.yml", "php")), "#777bb4"),
        "python-version": badge("pypi", f"v{python}", "#f28d1a"),
        "python-tested": badge("Python tested", versions(matrix("ci.yml", "python")), "#3776ab"),
        "node-version": badge("npm", f"v{node}", "#cb3837"),
        "node-tested": badge("Node.js tested", versions(matrix("ci.yml", "node")), "#417e38"),
        "wordpress-version": badge("plugin", f"v{plugin}", "#f28d1a"),
        "wordpress-tested": badge("WordPress tested", versions(matrix("wordpress.yml", "wp")), "#21759b"),
        "wordpress-php-tested": badge("PHP tested", versions(matrix("wordpress.yml", "php")), "#777bb4"),
        "license-mit": badge("license", "MIT", "#007ec6"),
        "license-gpl": badge("license", "GPL-2.0-or-later", "#007ec6"),
    }


def main() -> int:
    check = "--check" in sys.argv[1:]
    stale = []
    OUT.mkdir(exist_ok=True)
    for name, svg in badges().items():
        path = OUT / f"{name}.svg"
        if not path.exists() or path.read_text() != svg:
            stale.append(path.relative_to(ROOT))
            if not check:
                path.write_text(svg)
    if check and stale:
        print("out of date:", *stale, "\nrun: python3 .github/badges.py", sep="\n  ")
        return 1
    print("written:" if stale else "badges up to date", *stale)
    return 0


if __name__ == "__main__":
    sys.exit(main())
