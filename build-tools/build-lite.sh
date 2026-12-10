#!/usr/bin/env bash
# ============================================================================
#  Build the Emblem Studio LITE plugin from the full plugin source.
#
#  "One source, auto-strip": this is the cookie-cutter. It copies the shipped
#  plugin from the working tree, removes the account-gated (Free/Paid) modules,
#  flips the edition to 'lite', and folds in the SaaS connector — producing a
#  slim, standalone Lite plugin. The full plugin source is never modified.
#
#  Output:
#    build/lite/emblem-studio-lite/            (the unpacked Lite plugin)
#    build/lite/emblem-studio-lite-<ver>.zip   (ready to install)
#
#  Usage:  bin/build-lite.sh
#
#  Re-run any time; it rebuilds from scratch. build/ is gitignored.
# ============================================================================
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"
SRC="$(pwd)"
TOOLS="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

OUTROOT="build/lite"
SLUG="emblem-studio-lite"
DEST="$OUTROOT/$SLUG"
# The connector lives in THIS repo (connector/, export-ignored from the full
# plugin's release archive) and is folded into Lite below. No cross-repo path.
CONNECTOR="$SRC/connector/emblem-studio-saas-connector.php"

echo "== Clean output =="
rm -rf "$DEST"
mkdir -p "$DEST"

echo "== Copy shipped plugin files (working tree) =="
# The shipped runtime is exactly these items (everything else in the repo is
# dev tooling — see .gitattributes export-ignore). Copying the working tree
# (not git archive) so uncommitted/untracked source like class-es-caps.php is
# included.
cp emblem-studio.php uninstall.php LICENSE.txt THIRD-PARTY-NOTICES.txt "$DEST/"
cp -r includes admin assets templates "$DEST/"

echo "== Strip account-gated modules (Free/Paid — not in Lite) =="
# Whole-file removals. The main file's Emblem_Studio_Caps guards skip their require, and
# the class_exists() guards at call sites keep the core safe without them.
rm -f "$DEST/includes/class-es-ab.php"            # A/B testing (Paid)
rm -f "$DEST/includes/class-es-webhooks.php"      # Webhooks (Free)
rm -f "$DEST/includes/class-es-connections.php"   # Linked forms (Paid)
rm -f "$DEST/includes/class-es-auto-shells.php"   # Auto popup / ribbon / slide-in (Free and up)
rm -f "$DEST/includes/class-es-design-system.php"            # Design System (Paid)
rm -f "$DEST/includes/class-es-design-system-revisions.php"  # Design System revisions (Paid)
rm -f "$DEST/includes/class-es-form-schedule.php"            # Schedule periods (Free and up)
rm -f "$DEST/includes/class-es-form-scheduled-revisions.php" # Scheduled content changes (Free and up)
rm -f "$DEST/includes/class-es-form-revisions.php" # WordPress history is Full-only

# Paid admin view (the global A/B Tests page). Its menu is cap-gated off.
rm -f "$DEST/admin/views/tests-list.php"

# The full Reports view. Lite shows admin/views/reports-lite.php instead (a
# free-account invitation), and a connected Lite site embeds the web app's page.
rm -f "$DEST/admin/views/reports.php"

# Design System editor view (Paid). In connected Lite the menu shows and the page
# embeds the account's (SaaS) Design System, so the local editor is never used.
rm -f "$DEST/admin/views/design-system.php"

# Auto-shell editor markup partials (Free and up). Only ever included when the
# auto_shells capability is on, so Lite never references them.
rm -f "$DEST/admin/views/_partials/shells-auto-selector.php"
rm -f "$DEST/admin/views/_partials/shell-trigger-and-rules.php"

# Schedule editor markup, both halves (Free and up). Only included when the
# schedule_window capability is on, so Lite never references either.
rm -f "$DEST/admin/views/_partials/schedule-window.php"
rm -f "$DEST/admin/views/_partials/schedule-periods.php"

# Industry template packs — tiered (some L/F/P) and slated for a remake; keep
# Lite slim and ship only the built-in default starter for now.
rm -rf "$DEST/templates/coach" "$DEST/templates/dtc-brand" \
       "$DEST/templates/indie-saas" "$DEST/templates/wedding-photographer"

echo "== Fold in the SaaS connector (built in) =="
if [ -f "$CONNECTOR" ]; then
  cp "$CONNECTOR" "$DEST/includes/connector.php"
  echo "   bundled $(basename "$CONNECTOR") -> includes/connector.php"
else
  echo "   WARN: connector not found at $CONNECTOR — Lite will build without it" >&2
fi

echo "== Rewrite the main file for the Lite edition =="
MAIN="$DEST/emblem-studio.php"
# Plugin Name shown in wp-admin.
sed -i.bak 's/^ \* Plugin Name:.*/ * Plugin Name:       Emblem Studio Lite/' "$MAIN"
# Flip the default edition full -> lite.
sed -i.bak "s/define( 'EMBLEM_STUDIO_EDITION', 'full' );/define( 'EMBLEM_STUDIO_EDITION', 'lite' );/" "$MAIN"
rm -f "$MAIN.bak"

# Mark the build itself as Lite, so an EMBLEM_STUDIO_EDITION set elsewhere
# (wp-config) cannot switch it to 'full' and require files Lite does not ship
#. Emblem_Studio_Caps::edition() reads this first.
sed -i.bak "s#^require_once EMBLEM_STUDIO_PATH . 'includes/class-es-caps.php';#define( 'EMBLEM_STUDIO_LITE_BUILD', true ); require_once EMBLEM_STUDIO_PATH . 'includes/class-es-caps.php';#" "$MAIN"
rm -f "$MAIN.bak"

# WordPress.org loads translations for its own plugins by itself, and Plugin Check
# flags load_plugin_textdomain() as discouraged there. The full plugin is not on
# WordPress.org, so it keeps the call; Lite drops the whole block.
sed -i.bak "/^\/\/ Translations from this plugin's languages folder/,/^} );/d" "$MAIN"
rm -f "$MAIN.bak"
if grep -q "load_plugin_textdomain" "$MAIN"; then
  echo "ERROR: load_plugin_textdomain() is still in the Lite main file." >&2
  exit 1
fi

# WordPress.org rejects the Update URI header (Plugin Check: plugin_updater_detected).
# The full plugin keeps it, so WordPress.org never offers to "update" a full install
# with a plugin of a similar name. Lite IS the WordPress.org plugin, so it goes.
sed -i.bak '/^ \* Update URI:/d' "$MAIN"
# WordPress.org also wants "Tested up to" in readme.txt only, never in the header
# (Plugin Check: plugin_header_tested_up_to_not_allowed). readme.txt carries it.
sed -i.bak '/^ \* Tested up to:/d' "$MAIN"
rm -f "$MAIN.bak"
if grep -q "Update URI:" "$MAIN"; then
  echo "ERROR: failed to remove the Update URI header from $MAIN" >&2
  exit 1
fi

echo "== readme.txt (WordPress.org) =="
# The source lives in connector/ (export-ignored from the full plugin, like the
# connector itself). Stable tag and the changelog heading follow the version.
LITE_VERSION="$(sed -n 's/^ \* Version:[[:space:]]*//p' "$MAIN" | head -1)"
sed "s/STABLE-TAG-PLACEHOLDER/$LITE_VERSION/g" "$SRC/connector/readme.txt" > "$DEST/readme.txt"
if grep -q "CONTRIBUTORS-PLACEHOLDER" "$DEST/readme.txt"; then
  echo "   WARN: readme.txt has no WordPress.org usernames under Contributors yet." >&2
  echo "         Fill in connector/readme.txt before submitting." >&2
fi

# Sanity: the edition flip must have taken.
if ! grep -q "define( 'EMBLEM_STUDIO_EDITION', 'lite' );" "$MAIN"; then
  echo "ERROR: failed to set lite edition in $MAIN" >&2
  exit 1
fi
if ! grep -q "define( 'EMBLEM_STUDIO_LITE_BUILD', true );" "$MAIN"; then
  echo "ERROR: failed to mark the Lite build in $MAIN" >&2
  exit 1
fi

echo "== Cut full-edition code from shared files =="
# Before the comment strip: the markers are comments. Fails the build on an
# unbalanced marker, or when Lite names removed features more often than
# build-tools/lite-leftovers.txt allows.
php "$TOOLS/lite-strip-full-only.php" "$DEST"

echo "== Strip explanatory comments (Lite only) =="
# The full plugin keeps its comments; Lite ships lean. Only comments that do a
# job survive (plugin header, translators, phpcs, @var). Verified below.
php "$TOOLS/lite-strip-comments.php" "$DEST"

echo "== Text domain: emblem-studio -> emblem-studio-lite (WordPress.org) =="
# WordPress.org requires the text domain to match the slug. Only translation
# calls and the header change; page slugs, the shortcode tag etc. stay put.
php "$TOOLS/lite-text-domain.php" "$DEST" emblem-studio "$SLUG"
TD_RE="(__|_e|_x|_n|_nx|esc_html__|esc_html_e|esc_attr__|esc_attr_e|esc_html_x|esc_attr_x)\(.*'emblem-studio'[[:space:]]*\)"
LEFT="$( { grep -rnE "$TD_RE" "$DEST" --include=*.php || true; } | wc -l)"
if [ "$LEFT" -ne 0 ]; then
  echo "ERROR: $LEFT translation call(s) still use the 'emblem-studio' text domain:" >&2
  grep -rnE "$TD_RE" "$DEST" --include=*.php | head >&2
  exit 1
fi
if ! grep -q "Text Domain:[[:space:]]*$SLUG\$" "$MAIN"; then
  echo "ERROR: the Lite header's Text Domain is not $SLUG" >&2
  exit 1
fi

echo "== Verify: PHP syntax + real load test =="
FAIL=0
while IFS= read -r -d '' f; do
  if ! php -l "$f" >/dev/null 2>&1; then
    echo "  SYNTAX ERROR: $f" >&2
    php -l "$f" 2>&1 | sed 's/^/    /' >&2
    FAIL=1
  fi
done < <(find "$DEST" -name '*.php' -print0)

# Actually include the Lite main file (with WP stubs) and assert the edition is
# 'lite', the core classes load, and the stripped modules are absent. This is
# the true test that the cap-gated requires skip the removed files.
if ! php "$TOOLS/lite-loadtest.php" "$MAIN"; then
  FAIL=1
fi
[ "$FAIL" -eq 0 ] || { echo "Build verification FAILED." >&2; exit 1; }
echo "   OK"

echo "== Zip =="
VERSION="$(sed -n 's/^ \* Version:[[:space:]]*//p' "$MAIN" | head -1)"
ZIPNAME="${SLUG}-${VERSION}.zip"
ZIP="$OUTROOT/$ZIPNAME"
rm -f "$ZIP"
# Only a real zip will do: WordPress rejects anything else as an
# "Incompatible Archive". GNU tar accepts -a but writes a TAR from a .zip
# name, so test for bsdtar (libarchive) by name, never by flag support.
BSDTAR=""
if tar --version 2>&1 | grep -qi 'bsdtar'; then
  BSDTAR="tar"
elif [ -x "/c/Windows/System32/tar.exe" ] && "/c/Windows/System32/tar.exe" --version 2>&1 | grep -qi 'bsdtar'; then
  BSDTAR="/c/Windows/System32/tar.exe"
fi

if command -v zip >/dev/null 2>&1; then
  ( cd "$OUTROOT" && zip -qr "$ZIPNAME" "$SLUG" )
elif [ -n "$BSDTAR" ]; then
  # bsdtar (libarchive) writes a real .zip from the extension.
  ( cd "$OUTROOT" && "$BSDTAR" -a -cf "$ZIPNAME" "$SLUG" )
elif command -v powershell.exe >/dev/null 2>&1; then
  # Compress-Archive needs a Windows path, not the MSYS one.
  WIN_OUT="$(cd "$OUTROOT" && { pwd -W 2>/dev/null || pwd; })"
  powershell.exe -NoProfile -Command "Compress-Archive -Force -Path '${WIN_OUT}/${SLUG}' -DestinationPath '${WIN_OUT}/${ZIPNAME}'"
else
  echo "ERROR: no zip, bsdtar or powershell available to build the archive" >&2
  exit 1
fi
[ -f "$ZIP" ] || { echo "ERROR: zip not produced ($ZIP)" >&2; exit 1; }

# Verify it really is a zip (PK header), not a tar wearing a .zip name.
if [ "$(head -c 2 "$ZIP")" != "PK" ]; then
  echo "ERROR: $ZIP is not a real zip archive (missing PK header)." >&2
  echo "       WordPress would reject it as 'Incompatible Archive'." >&2
  exit 1
fi

echo ""
echo "== DONE =="
echo "  Plugin: $DEST"
echo "  Zip:    $ZIP  (version $VERSION)"
echo "  Files:  $(find "$DEST" -type f | wc -l)   Size: $(du -sh "$DEST" | cut -f1)"
