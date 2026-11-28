#!/usr/bin/env bash
# Prints the GitHub release notes of a version from CHANGELOG.md: the body of
# its "## [X.Y.Z] - YYYY-MM-DD" section, then a "Full Changelog" link taken
# from its "[X.Y.Z]: <url>" link reference.
#
# Usage: release-notes.sh <tag, e.g. v1.0.0> [CHANGELOG.md]
# Fails when the tag is not a version or the section is missing or empty.
set -euo pipefail

tag="${1:?Usage: release-notes.sh <tag> [changelog]}"
changelog="${2:-CHANGELOG.md}"

if [[ ! "$tag" =~ ^v([0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?)$ ]]; then
    echo "\"$tag\" is not a version tag like v1.2.3 or v1.2.3-rc.1." >&2
    exit 1
fi
version="${BASH_REMATCH[1]}"
escaped="${version//./\\.}"

if ! grep -Eq "^## \[$escaped\] - [0-9]{4}-[0-9]{2}-[0-9]{2}$" "$changelog"; then
    echo "$changelog has no \"## [$version] - YYYY-MM-DD\" section: move the Unreleased changes to it before tagging." >&2
    exit 1
fi

# Section body: the lines between its heading and the next "## " heading (or
# the link references closing the file), without leading and trailing blank lines.
body="$(awk -v heading="## [$version] - " '
    index($0, heading) == 1 { in_section = 1; next }
    in_section && (/^## / || /^\[[^]]+\]: /) { exit }
    in_section { lines[++n] = $0 }
    END {
        first = 1; while (first <= n && lines[first] ~ /^[[:space:]]*$/) first++
        last = n; while (last >= first && lines[last] ~ /^[[:space:]]*$/) last--
        for (i = first; i <= last; i++) print lines[i]
    }
' "$changelog")"

if [[ -z "${body//[[:space:]]/}" ]]; then
    echo "The [$version] section of $changelog is empty." >&2
    exit 1
fi

printf '%s\n' "$body"

link="$(grep -E "^\[$escaped\]: " "$changelog" | head -n 1 | sed -E 's/^\[[^]]+\]: //')"
if [[ -n "$link" ]]; then
    printf '\n**Full Changelog**: %s\n' "$link"
fi
