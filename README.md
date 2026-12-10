# Emblem Studio Lite 1.4.25 source

The `emblem-studio-lite/` directory contains the readable PHP, JavaScript,
CSS and assets shipped in this version. `MANIFEST.sha256` records each of its
files. See `emblem-studio-lite/readme.txt` for features and installation.
The GPL license and third-party notices are in the plugin directory.

## Rebuild the installable ZIP

From the root of this tag, run the following with Bash, PHP 8.1 or later,
GNU coreutils and findutils, diffutils, `zip` and `unzip`:

```bash
bash build-tools/package-lite.sh
```

The output is `emblem-studio-lite-rebuild.zip`. Its files are checked against
the release manifest before packaging. ZIP timestamps and compression metadata
may vary. Compare the extracted files with `MANIFEST.sha256` to verify the
contents.

The Lite distribution is built from the Full edition using a generator that
selects the Lite runtime, removes Full-only code and sets the Lite text domain.
`build-tools/` includes the redistributable generator, its transformations and
its load test. Running that generator requires a Full input tree. The published
Lite source already contains the result of those transformations, so building
the ZIP from this tag uses the packaging script above.

## Cloud IP range snapshot

`emblem-studio-lite/includes/data/datacenter-ranges.php` is the snapshot used for
this version. The packaging script uses it directly. To generate a fresh copy
for development, run the command below. It reads the live providers' feeds over
HTTPS, and the result can change as those feeds change. The provider URLs are
listed in the generator and the plugin's third-party notices.

```bash
php build-tools/update-datacenter-ranges.php /path/to/wordpress/datacenter-ranges.php
```
