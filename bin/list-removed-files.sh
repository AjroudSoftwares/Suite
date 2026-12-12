#!/usr/bin/env bash
# Every file ever deleted from git that the current release doesn't have (see App\Deploy\RemovedFiles).
# Needs the full git history. Compared without case, so a renamed-case file is never listed.
set -euo pipefail
git log --no-renames --diff-filter=D --name-only --format= -- src modules templates translations migrations config/packages config/routes \
    | sort -u \
    | awk 'NR == FNR { kept[tolower($0)]; next } NF && !(tolower($0) in kept)' <(git ls-files) - \
    > config/removed-files.txt
echo "$(wc -l < config/removed-files.txt) removed file(s) listed"
