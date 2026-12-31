#!/usr/bin/env bash
# Unpacks a Forenkern distribution (folder or ZIP) into .cache/forenkern for the local checks.
set -euo pipefail

source=${1:?Usage: bin/prepare-forenkern.sh <distribution folder or ZIP>}
target="$(cd "$(dirname "$0")/.." && pwd)/.cache/forenkern"

rm -rf "$target"
mkdir -p "$target/upload"
if [ -d "$source" ]; then
    cp -r "$source/werkzeuge" "$target/"
    unzip -q "$source/upload/forenkern.zip" -d "$target/upload"
else
    unzip -q "$source" 'werkzeuge/*' 'upload/forenkern.zip' -d "$target"
    unzip -q "$target/upload/forenkern.zip" -d "$target/upload"
fi
grep -o '"version": *"[^"]*"' "$target/upload/core/release.json"
