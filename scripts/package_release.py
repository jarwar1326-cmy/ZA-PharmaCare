#!/usr/bin/env python3
import hashlib
import os
import re
import sys
import zipfile


VERSION_FILE = "VERSION.txt"
PACKAGE_NAME = "za-pharmacare-update.zip"


def main():
    if len(sys.argv) != 2:
        raise SystemExit("Usage: package_release.py <release-tag>")

    with open(VERSION_FILE, "r", encoding="utf-8") as version_file:
        version = version_file.read().strip()
    tag = sys.argv[1]
    normalized_tag = tag[1:] if tag.startswith("v") else tag
    if not re.fullmatch(r"\d+\.\d+\.\d+", version) or normalized_tag != version:
        raise SystemExit("Release tag must match the stable semantic version in VERSION.txt.")

    paths = []
    for root, directories, filenames in os.walk("."):
        directories[:] = sorted(
            name for name in directories
            if name not in {".git", ".github", ".agents", "database", "data", "uploads", "scripts"}
        )
        for filename in filenames:
            path = os.path.join(root, filename).replace(os.sep, "/")
            if path.startswith("./"):
                path = path[2:]
            if os.path.basename(path).startswith(".env") or path.endswith(".log"):
                continue
            if path == VERSION_FILE or ("/" not in path and path.endswith(".php")):
                if os.path.islink(path):
                    raise SystemExit("Release package files must not be symbolic links: {}".format(path))
                paths.append(path)
            elif path.startswith("assets/") or path.startswith("includes/"):
                if os.path.islink(path):
                    raise SystemExit("Release package files must not be symbolic links: {}".format(path))
                paths.append(path)

    if VERSION_FILE not in paths:
        raise SystemExit("VERSION.txt was not included in the update package.")

    paths = sorted(set(paths))
    with zipfile.ZipFile(PACKAGE_NAME, "w", compression=zipfile.ZIP_DEFLATED) as package:
        for path in paths:
            package.write(path, path)

    digest = hashlib.sha256()
    with open(PACKAGE_NAME, "rb") as package_file:
        for chunk in iter(lambda: package_file.read(1024 * 1024), b""):
            digest.update(chunk)
    with open(PACKAGE_NAME + ".sha256", "w", encoding="ascii", newline="\n") as checksum_file:
        checksum_file.write("{}  {}\n".format(digest.hexdigest(), PACKAGE_NAME))


if __name__ == "__main__":
    main()
