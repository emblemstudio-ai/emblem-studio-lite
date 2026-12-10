<?php
/**
 * Strip explanatory comments from the generated Lite build, in place.
 *
 * Usage: php build-tools/lite-strip-comments.php <lite-plugin-dir>
 *
 * The full plugin keeps its comments; Lite ships without them.
 * Only comments that do a job survive:
 *
 *   PHP  the main file's plugin header (WordPress reads it), `translators:` (i18n tooling
 *        reads it), `phpcs:` directives, and one-line `@var` type hints.
 *   JS   `/*!` and `@license` blocks.
 *   CSS  `/*!` blocks.
 *   HTML comments in PHP views go too: they are shipped to the browser.
 *
 * Code inside strings is never touched: PHP is cut with token_get_all(), JS
 * and CSS with a small lexer that tracks strings, template literals and regex
 * literals. bin/build-lite.sh runs `php -l` and the load test afterwards.
 */

/**
 * Remove the given [start, end) ranges from $src. A comment alone on its line
 * takes the line with it; a trailing comment takes the spaces before it.
 * Blank lines left behind are collapsed, but only right at a removal site,
 * so whitespace inside strings and templates is never changed.
 *
 * @param array<int, array{0:int,1:int}> $ranges sorted, non-overlapping
 */
function es_remove_ranges( string $src, array $ranges ): string {
	$out    = '';
	$cursor = 0;
	$len    = strlen( $src );
	foreach ( $ranges as [ $s, $e ] ) {
		$out .= substr( $src, $cursor, $s - $cursor );
		$cursor = $e;

		$starts_line = (bool) preg_match( '/(^|\n)[ \t]*$/', substr( $out, -256 ) );
		$rest        = substr( $src, $e, 256 );
		$ends_line   = (bool) preg_match( '/^[ \t]*(\r?\n|$)/', $rest, $m );

		if ( $starts_line && $ends_line ) {
			$out    = (string) preg_replace( '/[ \t]*$/', '', $out );
			$cursor = $e + strlen( $m[0] );
			// A blank line is left on one side or the other: drop it when the
			// other side is also blank, or is the start or end of a block.
			$next = substr( $src, $cursor, 256 );
			$out_blank_end  = str_ends_with( $out, "\n\n" ) || str_ends_with( $out, "\n\r\n" ) || $out === '';
			$out_opens      = (bool) preg_match( '/[\{\[\(]\r?\n$/', $out );
			$next_blank     = (bool) preg_match( '/^[ \t]*\r?\n/', $next, $nb );
			$next_closes    = (bool) preg_match( '/^[ \t]*[\}\]\)]/', $next );
			if ( ( $out_blank_end || $out_opens ) && $next_blank ) {
				$cursor += strlen( $nb[0] );
			} elseif ( $out_blank_end && $out !== '' && $next_closes ) {
				$out = (string) preg_replace( '/\r?\n$/', '', $out );
			}
		} elseif ( $ends_line ) {
			$out = (string) preg_replace( '/[ \t]+$/', '', $out );
		} elseif ( $starts_line ) {
			preg_match( '/^[ \t]*/', $rest, $sp );
			$cursor = $e + strlen( $sp[0] );
		} else {
			$prev = substr( $out, -1 );
			$next = $e < $len ? $src[ $e ] : '';
			// `new/**/Foo` must not become `newFoo`, nor `a +/**/+b` become `a ++b`.
			$word = static fn( string $ch ): bool => $ch !== '' && ( ctype_alnum( $ch ) || $ch === '_' || $ch === '$' || ord( $ch ) > 127 );
			if ( ( $word( $prev ) && $word( $next ) ) || ( $prev === $next && strpbrk( $prev, '+-/' ) !== false ) ) {
				$out .= ' ';
			} elseif ( ( $prev === ' ' || $prev === "	" ) && preg_match( '/^[ 	]+/', $rest, $sp ) ) {
				$cursor = $e + strlen( $sp[0] );
			}
		}
	}
	return $out . substr( $src, $cursor );
}

function es_keep_php_comment( string $text, bool $is_header ): bool {
	if ( $is_header ) {
		return true;
	}
	if ( preg_match( '/translators:|phpcs:|@codingStandardsIgnore/i', $text ) ) {
		return true;
	}
	// A one-line `/** @var ... */` type hint.
	return (bool) preg_match( '#^/\*\*\s*@var\s[^\n]*\*/$#', $text );
}

function es_strip_php( string $src, bool $is_main ): string {
	$ranges = [];
	$pos    = 0;
	$header_done = false;
	foreach ( token_get_all( $src ) as $t ) {
		$text = is_array( $t ) ? $t[1] : $t;
		$id   = is_array( $t ) ? $t[0] : null;
		$tlen = strlen( $text );
		if ( $id === T_COMMENT || $id === T_DOC_COMMENT ) {
			$is_header = $is_main && ! $header_done && $id === T_DOC_COMMENT && str_contains( $text, 'Plugin Name:' );
			$header_done = true;
			if ( ! es_keep_php_comment( $text, $is_header ) ) {
				// A `//` or `#` comment token includes its newline. Keep it.
				$end = $pos + strlen( rtrim( $text, "\r\n" ) );
				$ranges[] = [ $pos, $end ];
			}
		} elseif ( $id === T_INLINE_HTML ) {
			if ( preg_match_all( '/<!--(?!\[if)[\s\S]*?-->/', $text, $mm, PREG_OFFSET_CAPTURE ) ) {
				foreach ( $mm[0] as [ $html, $off ] ) {
					$ranges[] = [ $pos + $off, $pos + $off + strlen( $html ) ];
				}
			}
		} elseif ( $id !== T_WHITESPACE && $id !== T_OPEN_TAG ) {
			$header_done = true;
		}
		$pos += $tlen;
	}
	return es_drop_empty_php_blocks( es_remove_ranges( $src, $ranges ) );
}

/**
 * A view's `<?php // note ?>` is an empty `<?php ?>` once the note is gone.
 * Drop it. Its newline stays, since `?>` would have eaten it anyway and the
 * only thing that changes is whitespace between HTML tags.
 */
function es_drop_empty_php_blocks( string $src ): string {
	$tokens = token_get_all( $src );
	$ranges = [];
	$pos    = 0;
	$count  = count( $tokens );
	for ( $k = 0; $k < $count; $k++ ) {
		$t    = $tokens[ $k ];
		$text = is_array( $t ) ? $t[1] : $t;
		if ( is_array( $t ) && $t[0] === T_OPEN_TAG && $k > 0 ) {
			$j   = $k + 1;
			$end = $pos + strlen( $text );
			while ( $j < $count && is_array( $tokens[ $j ] ) && $tokens[ $j ][0] === T_WHITESPACE ) {
				$end += strlen( $tokens[ $j ][1] );
				$j++;
			}
			if ( $j < $count && is_array( $tokens[ $j ] ) && $tokens[ $j ][0] === T_CLOSE_TAG ) {
				$ranges[] = [ $pos, $end + strlen( rtrim( $tokens[ $j ][1], "
" ) ) ];
			}
		}
		$pos += strlen( $text );
	}
	return $ranges ? es_remove_ranges( $src, $ranges ) : $src;
}

/**
 * Comment ranges in JavaScript (or CSS, with $css = true: no line comments,
 * no regex or template literals).
 *
 * @return array<int, array{0:int,1:int}>
 */
function es_js_comment_ranges( string $src, bool $css = false ): array {
	$ranges = [];
	$len    = strlen( $src );
	$i      = 0;
	$last   = '';      // last significant character outside comments
	$word   = '';      // last identifier/keyword, to tell a regex from a division
	$braces = [];      // template-literal nesting: one entry per open `${`
	$regex_after_word = [ 'return', 'typeof', 'instanceof', 'in', 'of', 'new', 'delete', 'void', 'throw', 'case', 'do', 'else', 'yield', 'await' ];

	while ( $i < $len ) {
		$c = $src[ $i ];
		$n = $i + 1 < $len ? $src[ $i + 1 ] : '';

		if ( $c === '/' && $n === '*' ) {
			$end = strpos( $src, '*/', $i + 2 );
			$end = $end === false ? $len : $end + 2;
			$ranges[] = [ $i, $end ];
			$i = $end;
			continue;
		}
		if ( ! $css && $c === '/' && $n === '/' ) {
			$end = strpos( $src, "\n", $i );
			$end = $end === false ? $len : $end;
			if ( $end > $i && $src[ $end - 1 ] === "\r" ) {
				$end--;
			}
			$ranges[] = [ $i, $end ];
			$i = $end;
			continue;
		}
		if ( $c === '"' || $c === "'" ) {
			$i++;
			while ( $i < $len && $src[ $i ] !== $c ) {
				$i += $src[ $i ] === '\\' ? 2 : 1;
			}
			$i++;
			$last = $c;
			$word = '';
			continue;
		}
		if ( ! $css && ( $c === '`' || ( $c === '}' && $braces && end( $braces ) === 0 ) ) ) {
			if ( $c === '}' ) {
				array_pop( $braces );
			}
			$i++;
			while ( $i < $len ) {
				if ( $src[ $i ] === '\\' ) {
					$i += 2;
					continue;
				}
				if ( $src[ $i ] === '`' ) {
					$i++;
					break;
				}
				if ( $src[ $i ] === '$' && $i + 1 < $len && $src[ $i + 1 ] === '{' ) {
					$braces[] = 0;
					$i += 2;
					continue 2;
				}
				$i++;
			}
			$last = '`';
			$word = '';
			continue;
		}
		if ( ! $css && $c === '/' ) {
			$is_regex = $last === '' || strpbrk( $last, '(,=:[!&|?{};+-*%<>~^' ) !== false || in_array( $word, $regex_after_word, true );
			if ( $is_regex ) {
				$i++;
				$in_class = false;
				while ( $i < $len ) {
					$ch = $src[ $i ];
					if ( $ch === '\\' ) {
						$i += 2;
						continue;
					}
					if ( $ch === '[' ) {
						$in_class = true;
					} elseif ( $ch === ']' ) {
						$in_class = false;
					} elseif ( $ch === '/' && ! $in_class ) {
						$i++;
						break;
					} elseif ( $ch === "\n" ) {
						break;
					}
					$i++;
				}
				while ( $i < $len && ctype_alpha( $src[ $i ] ) ) {
					$i++;
				}
				$last = ')';
				$word = '';
				continue;
			}
		}
		if ( ! $css && $braces ) {
			if ( $c === '{' ) {
				$braces[ count( $braces ) - 1 ]++;
			} elseif ( $c === '}' ) {
				$braces[ count( $braces ) - 1 ]--;
			}
		}
		if ( ctype_alnum( $c ) || $c === '_' || $c === '$' ) {
			$start = $i;
			while ( $i < $len && ( ctype_alnum( $src[ $i ] ) || $src[ $i ] === '_' || $src[ $i ] === '$' ) ) {
				$i++;
			}
			$word = substr( $src, $start, $i - $start );
			$last = 'a';
			continue;
		}
		if ( ! ctype_space( $c ) ) {
			$last = $c;
			$word = '';
		}
		$i++;
	}
	return $ranges;
}

function es_strip_js( string $src, bool $css = false ): string {
	$ranges = array_values( array_filter(
		es_js_comment_ranges( $src, $css ),
		static function ( array $r ) use ( $src ): bool {
			$text = substr( $src, $r[0], $r[1] - $r[0] );
			return ! str_starts_with( $text, '/*!' ) && stripos( $text, '@license' ) === false && ! str_starts_with( $text, '//# sourceMappingURL' );
		}
	) );
	return es_remove_ranges( $src, $ranges );
}

// Run only from the command line; the unit tests include this file for its functions.
if ( PHP_SAPI === 'cli' && isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	$dir = $argv[1] ?? '';
	if ( $dir === '' || ! is_dir( $dir ) ) {
		fwrite( STDERR, "Usage: php build-tools/lite-strip-comments.php <lite-plugin-dir>\n" );
		exit( 1 );
	}

	$before = 0;
	$after  = 0;
	$files  = 0;
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
	foreach ( $it as $file ) {
		$path = $file->getPathname();
		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, [ 'php', 'js', 'css' ], true ) ) {
			continue;
		}
		$src = (string) file_get_contents( $path );
		$is_main = realpath( $path ) === realpath( $dir . '/emblem-studio.php' );
		$new = $ext === 'php' ? es_strip_php( $src, $is_main ) : es_strip_js( $src, $ext === 'css' );
		if ( $new !== $src ) {
			file_put_contents( $path, $new );
		}
		$before += strlen( $src );
		$after  += strlen( $new );
		$files++;
	}
	printf( "   stripped comments from %d files: %d KB -> %d KB\n", $files, (int) round( $before / 1024 ), (int) round( $after / 1024 ) );
}
