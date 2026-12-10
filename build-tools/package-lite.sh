#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
plugin=emblem-studio-lite
archive=emblem-studio-lite-rebuild.zip

if [[ -e "$archive" ]]; then
    printf 'Move or remove %s before rebuilding.\n' "$archive" >&2
    exit 1
fi

diff -u MANIFEST.sha256 <(find "$plugin" -type f -print0 | LC_ALL=C sort -z | xargs -0 sha256sum)
while IFS= read -r -d '' file; do
    php -l "$file" >/dev/null
done < <(find "$plugin" -name '*.php' -type f -print0)
php build-tools/lite-loadtest.php "$plugin/emblem-studio.php"
zip -qr "$archive" "$plugin"
unzip -tq "$archive"
printf 'Created %s\n' "$archive"
