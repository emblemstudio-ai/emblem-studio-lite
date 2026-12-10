<?php
/**
 * Cut full-edition code out of the generated Lite build, in place.
 *
 * Usage: php build-tools/lite-strip-full-only.php <lite-plugin-dir>
 *
 * Lite should show a developer Lite and nothing else. Deleting the feature
 * files took the features out, but the shared files kept their calls into them,
 * guarded so they never run. Those guarded blocks are marked in the source and
 * removed here:
 *
 *   PHP code   // @full-only:start          ...   // @full-only:end
 *   PHP views  <?php // @full-only:start ?>  ...   <?php // @full-only:end ?>
 *   JS, CSS    /* @full-only:start *\/       ...   /* @full-only:end *\/
 *
 * Each marker sits on a line of its own, and the whole lines from start to end
 * go, markers included. A block must make sense when absent: the code around it
 * has to work in Lite without it. The build's syntax check and load test run
 * afterwards, and fail it if not.
 *
 * Then a check: the classes the build deletes may not be named in what is
 * left more often than build-tools/lite-leftovers.txt allows. That number only goes
 * down. A new Full-only feature lives in its own file or a marked block.
 */

if ( $argc < 2 || ! is_dir( $argv[1] ) ) {
	fwrite( STDERR, "Usage: php build-tools/lite-strip-full-only.php <lite-plugin-dir>\n" );
	exit( 1 );
}
$root = rtrim( $argv[1], '/\\' );

$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
$cut   = 0;
foreach ( $files as $f ) {
	$path = $f->getPathname();
	if ( ! preg_match( '/\.(php|js|css)$/', $path ) ) {
		continue;
	}
	$src = (string) file_get_contents( $path );
	if ( strpos( $src, '@full-only:' ) === false ) {
		continue;
	}
	$nl    = strpos( $src, "\r\n" ) !== false ? "\r\n" : "\n";
	$lines = explode( "\n", str_replace( "\r\n", "\n", $src ) );
	$out   = [];
	$open  = null;
	foreach ( $lines as $i => $line ) {
		if ( strpos( $line, '@full-only:start' ) !== false ) {
			if ( $open !== null ) {
				fwrite( STDERR, "ERROR: nested @full-only:start in $path at line " . ( $i + 1 ) . "\n" );
				exit( 1 );
			}
			$open = $i;
			continue;
		}
		if ( strpos( $line, '@full-only:end' ) !== false ) {
			if ( $open === null ) {
				fwrite( STDERR, "ERROR: @full-only:end without a start in $path at line " . ( $i + 1 ) . "\n" );
				exit( 1 );
			}
			$cut += $i - $open + 1;
			$open = null;
			continue;
		}
		if ( $open === null ) {
			$out[] = $line;
		}
	}
	if ( $open !== null ) {
		fwrite( STDERR, "ERROR: @full-only:start never closed in $path from line " . ( $open + 1 ) . "\n" );
		exit( 1 );
	}
	file_put_contents( $path, implode( $nl, $out ) );
}
echo "   cut $cut line(s) of full-edition code\n";

// The ratchet. Names of the classes bin/build-lite.sh deletes.
$gone = [ 'Emblem_Studio_AB', 'Emblem_Studio_Auto_Shells', 'Emblem_Studio_Connections', 'Emblem_Studio_Design_System', 'Emblem_Studio_Design_System_Revisions', 'Emblem_Studio_Form_Revisions', 'Emblem_Studio_Form_Schedule', 'Emblem_Studio_Form_Scheduled_Revisions', 'Emblem_Studio_Webhooks' ];
$re   = '/\b(' . implode( '|', $gone ) . ')\b/';
$left = 0;
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
	if ( preg_match( '/\.(php|js)$/', $f->getPathname() ) ) {
		$left += preg_match_all( $re, (string) file_get_contents( $f->getPathname() ) );
	}
}
$limit = (int) trim( (string) @file_get_contents( __DIR__ . '/lite-leftovers.txt' ) );
echo "   $left mention(s) of removed features left (limit $limit)\n";
if ( $left > $limit ) {
	fwrite( STDERR, "ERROR: Lite names removed features $left times, more than the $limit allowed in build-tools/lite-leftovers.txt.\n" );
	fwrite( STDERR, "       Put new Full-only code in its own file or between @full-only markers.\n" );
	exit( 1 );
}
if ( $left < $limit ) {
	echo "   Lower build-tools/lite-leftovers.txt to $left to lock the progress in.\n";
}
