"""Publish the GitHub release for a pushed v*-custom tag.

The tag must be annotated (its message becomes the release notes), match the
VERSION file of the tagged commit, and point to a commit that is on main.
"""

import os
import re
import subprocess
import sys
import tempfile
from pathlib import Path

TAG_PATTERN = re.compile(r"v(\d+(?:\.\d+)+(?:-(?:alpha|beta|rc)(?:\.?\d+)?)?)-custom")


def git(*args: str) -> str:
    result = subprocess.run(["git", *args], check=True, capture_output=True, text=True)
    return result.stdout


def fail(message: str) -> None:
    sys.exit(f"Release not published: {message}")


def main() -> None:
    tag = os.environ["GITHUB_REF_NAME"]
    repository = os.environ["GITHUB_REPOSITORY"]

    match = TAG_PATTERN.fullmatch(tag)
    if match is None:
        fail(f"tag {tag!r} does not look like v1.2.3-custom or v1.2.3-beta.1-custom")
    version = match.group(1)

    if git("cat-file", "-t", f"refs/tags/{tag}").strip() != "tag":
        fail("the tag must be annotated, because its message becomes the release notes")

    declared = git("show", f"{tag}:VERSION").strip()
    if declared != version:
        fail(f"tag says {version} but the VERSION file says {declared}")

    on_main = subprocess.run(["git", "merge-base", "--is-ancestor", f"{tag}^{{commit}}", "origin/main"])
    if on_main.returncode != 0:
        fail("the tagged commit is not on main")

    with tempfile.TemporaryDirectory() as directory:
        notes = Path(directory) / "notes.md"
        notes.write_text(git("for-each-ref", "--format=%(contents)", f"refs/tags/{tag}"), encoding="utf-8")
        # Pre-releases reach only sites on the beta channel.
        channel = "--prerelease" if "-" in version else "--latest"
        subprocess.run(
            ["gh", "release", "create", tag, "--repo", repository, "--verify-tag",
             "--title", tag, "--notes-file", str(notes), channel],
            check=True,
        )


if __name__ == "__main__":
    main()
