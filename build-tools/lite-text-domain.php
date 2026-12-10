<?php
/**
 * Give the Lite build its own text domain.
 *
 * WordPress.org requires a plugin's text domain to match its directory slug.
 * Lite ships as "emblem-studio-lite", the full plugin keeps "emblem-studio".
 * The source is shared, so the build rewrites the domain here instead.
 *
 * A plain search and replace would be wrong: 'emblem-studio' is also the admin
 * page slug, the shortcode tag, the FunnelKit source name and more. So this only
 * touches the text-domain argument of translation calls (always their last
 * argument), the load_plugin_textdomain() call and the plugin header. Everything
 * else stays as it is.
 *
 * Usage: php build-tools/lite-text-domain.php <lite-dir> [from] [to]
 */

$dir  = $argv[1] ?? '';
$from = $argv[2] ?? 'emblem-studio';
$to   = $argv[3] ?? 'emblem-studio-lite';

if ( '' === $dir || ! is_dir( $dir ) ) {
	fwrite( STDERR, "usage: php lite-text-domain.php <lite-dir> [from] [to]\n" );
	exit( 1 );
}

// Functions whose LAST argument is the text domain.
$i18n = array_flip(
	[
		'__', '_e', '_x', '_ex', '_n', '_nx', '_n_noop', '_nx_noop',
		'esc_html__', 'esc_html_e', 'esc_html_x',
		'esc_attr__', 'esc_attr_e', 'esc_attr_x',
		'translate', 'translate_with_gettext_context', 'translate_nooped_plural',
		'load_plugin_textdomain', 'unload_textdomain', 'is_textdomain_loaded',
	]
);
// load_plugin_textdomain() takes the domain FIRST, not last.
$first_arg = [ 'load_plugin_textdomain' => true, 'unload_textdomain' => true, 'is_textdomain_loaded' => true ];

$quoted = [ "'" . $from . "'", '"' . $from . '"' ];
$total  = 0;

$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	if ( 'php' !== strtolower( $file->getExtension() ) ) {
		continue;
	}
	$path   = $file->getPathname();
	$src    = file_get_contents( $path );
	$tokens = token_get_all( $src );
	$n      = count( $tokens );

	// Stack of open calls: [ 'fn' => name|null, 'args' => [ [token indexes of arg 0], ... ] ].
	$stack   = [];
	$replace = []; // token index => true.

	for ( $i = 0; $i < $n; $i++ ) {
		$t = $tokens[ $i ];

		if ( '(' === $t ) {
			// Is this the paren of a translation call? Look back past whitespace.
			$fn = null;
			for ( $j = $i - 1; $j >= 0; $j-- ) {
				if ( is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
					continue;
				}
				if ( is_array( $tokens[ $j ] ) && T_STRING === $tokens[ $j ][0] && isset( $i18n[ $tokens[ $j ][1] ] ) ) {
					// Not a method call or a declaration.
					$k = $j - 1;
					while ( $k >= 0 && is_array( $tokens[ $k ] ) && T_WHITESPACE === $tokens[ $k ][0] ) {
						$k--;
					}
					$prev = $k >= 0 ? $tokens[ $k ] : null;
					$skip = is_array( $prev ) && in_array( $prev[0], [ T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NULLSAFE_OBJECT_OPERATOR ], true );
					if ( ! $skip ) {
						$fn = $tokens[ $j ][1];
					}
				}
				break;
			}
			$stack[] = [ 'fn' => $fn, 'args' => [ [] ] ];
			continue;
		}

		if ( ')' === $t ) {
			$frame = array_pop( $stack );
			if ( $frame && null !== $frame['fn'] ) {
				$args = $frame['args'];
				$arg  = isset( $first_arg[ $frame['fn'] ] ) ? $args[0] : end( $args );
				// The argument must be nothing but the quoted domain.
				$meaningful = array_values(
					array_filter(
						$arg,
						static fn( $idx ) => ! ( is_array( $tokens[ $idx ] ) && in_array( $tokens[ $idx ][0], [ T_WHITESPACE, T_COMMENT ], true ) )
					)
				);
				if ( 1 === count( $meaningful ) ) {
					$idx = $meaningful[0];
					if ( is_array( $tokens[ $idx ] ) && T_CONSTANT_ENCAPSED_STRING === $tokens[ $idx ][0] && in_array( $tokens[ $idx ][1], $quoted, true ) ) {
						$replace[ $idx ] = true;
					}
				}
			}
			if ( $stack ) {
				$top                                         = count( $stack ) - 1;
				$last                                        = count( $stack[ $top ]['args'] ) - 1;
				$stack[ $top ]['args'][ $last ][]            = $i;
			}
			continue;
		}

		if ( ! $stack ) {
			continue;
		}
		$top = count( $stack ) - 1;
		if ( ',' === $t ) {
			$stack[ $top ]['args'][] = [];
			continue;
		}
		// Brackets inside an argument: track them so their commas don't split args.
		if ( '[' === $t || '{' === $t || ( is_array( $t ) && in_array( $t[0], [ T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES ], true ) ) ) {
			$stack[] = [ 'fn' => null, 'args' => [ [] ], 'bracket' => true ];
			continue;
		}
		if ( ']' === $t || '}' === $t ) {
			if ( ! empty( $stack[ $top ]['bracket'] ) ) {
				array_pop( $stack );
			}
			continue;
		}
		$last                              = count( $stack[ $top ]['args'] ) - 1;
		$stack[ $top ]['args'][ $last ][] = $i;
	}

	// Header line in the main file.
	$out   = '';
	$count = 0;
	foreach ( $tokens as $i => $t ) {
		if ( isset( $replace[ $i ] ) ) {
			$q    = $t[1][0];
			$out .= $q . $to . $q;
			++$count;
		} else {
			$out .= is_array( $t ) ? $t[1] : $t;
		}
	}
	$out = preg_replace( '/^(\s*\*\s*Text Domain:\s*)' . preg_quote( $from, '/' ) . '\s*$/m', '${1}' . $to, $out, -1, $hdr );
	$count += $hdr;

	if ( $count > 0 ) {
		file_put_contents( $path, $out );
		$total += $count;
	}
}

echo "   text domain {$from} -> {$to}: {$total} replacements\n";
