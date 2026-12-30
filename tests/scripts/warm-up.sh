#!/bin/bash
# Warms a fresh site up before the suite: the first requests build its caches,
# and can outlast the suite's waits. Opens the front page and the log-in page
# as a visitor, then signs in once as each account given and opens the pages
# the suite uses, with their scripts and styles.
#
# Usage: warm-up.sh <dr command> <base url> <seconds per request> <account...>
set -euo pipefail
dr=$1; base=$2; seconds=$3; shift 3
get() { curl -sS -o "${2:-/dev/null}" --max-time "$seconds" -L "${@:3}" "$1"; }
get "$base/"
get "$base/user/login"
for account in "$@"; do
  jar=$(mktemp)
  get "$($dr user:login --name="$account" --url="$base")" /dev/null -c "$jar" -b "$jar"
  for path in / /user /admin/content; do
    page=$(mktemp)
    get "$base$path" "$page" -b "$jar"
    # The page's aggregated scripts and styles are built on their first request.
    grep -oE '(src|href)="/[^"]+\.(js|css)[^"]*"' "$page" | sed -E 's/^(src|href)="//; s/"$//' | sort -u | while read -r asset; do
      get "$base$asset"
    done
    echo "Warmed $path for $account"
    rm -f "$page"
  done
  rm -f "$jar"
done
