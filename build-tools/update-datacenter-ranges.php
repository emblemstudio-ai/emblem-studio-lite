<?php
/**
 * Rebuilds includes/data/datacenter-ranges.php from the address lists the
 * cloud providers publish themselves.
 *
 * Why a generated file. The old list was typed by hand and leaned on whole
 * /8 blocks (3.0.0.0/8, 20.0.0.0/8, 52.0.0.0/8), so it filed ordinary
 * visitors as cloud servers and missed every IPv6 address. The published
 * lists are exact, but they run to thousands of blocks, so they are packed
 * into sorted fixed-width records the recorder can binary-search.
 *
 * Usage:
 *   php build-tools/update-datacenter-ranges.php <output-path>
 *
 * Hetzner and OVH publish no list, so they stay hand-maintained in
 * Emblem_Studio_Event_Recorder::datacenter_ranges().
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
if ( $argc !== 2 ) {
	fwrite( STDERR, "Usage: php build-tools/update-datacenter-ranges.php <output-path>\n" );
	exit( 1 );
}

function fetch( string $url ): string {
	$ctx  = stream_context_create( [ 'http' => [ 'timeout' => 60, 'user_agent' => 'emblem-studio-range-builder' ] ] );
	$body = @file_get_contents( $url, false, $ctx );
	if ( $body === false || $body === '' ) {
		fwrite( STDERR, "Could not download $url\n" );
		exit( 1 );
	}
	return $body;
}

function json_of( string $url ): array {
	$data = json_decode( fetch( $url ), true );
	if ( ! is_array( $data ) ) {
		fwrite( STDERR, "Not JSON: $url\n" );
		exit( 1 );
	}
	return $data;
}

/** First CIDR column of a CSV feed, skipping comments. */
function csv_cidrs( string $url ): array {
	$out = [];
	foreach ( explode( "\n", fetch( $url ) ) as $line ) {
		$line = trim( $line );
		if ( $line === '' || $line[0] === '#' ) {
			continue;
		}
		$first = trim( explode( ',', $line )[0] );
		if ( strpos( $first, '/' ) !== false ) {
			$out[] = $first;
		}
	}
	return $out;
}

/** Microsoft moves the file every week; the download page names the current one. */
function azure_cidrs(): array {
	$page = fetch( 'https://www.microsoft.com/en-us/download/details.aspx?id=56519' );
	if ( ! preg_match( '#https://download\.microsoft\.com/download/[^"]*ServiceTags_Public_\d+\.json#', $page, $m ) ) {
		fwrite( STDERR, "Could not find the Azure service tags file\n" );
		exit( 1 );
	}
	foreach ( json_of( $m[0] )['values'] as $tag ) {
		if ( $tag['name'] === 'AzureCloud' ) {
			return $tag['properties']['addressPrefixes'];
		}
	}
	fwrite( STDERR, "No AzureCloud tag\n" );
	exit( 1 );
}

/** [start, end] as packed binary strings, or null for a malformed CIDR. */
function bounds( string $cidr ): ?array {
	$parts = explode( '/', trim( $cidr ), 2 );
	$net   = @inet_pton( $parts[0] );
	if ( $net === false ) {
		return null;
	}
	$len  = strlen( $net );
	$bits = isset( $parts[1] ) ? (int) $parts[1] : $len * 8;
	$lo   = '';
	$hi   = '';
	for ( $i = 0; $i < $len; $i++ ) {
		$keep = max( 0, min( 8, $bits - $i * 8 ) );
		$mask = $keep === 0 ? 0 : ( 0xFF << ( 8 - $keep ) ) & 0xFF;
		$lo  .= chr( ord( $net[ $i ] ) & $mask );
		$hi  .= chr( ( ord( $net[ $i ] ) & $mask ) | ( ~$mask & 0xFF ) );
	}
	return [ $lo, $hi ];
}

/** Binary string plus one, same width. */
function inc( string $b ): string {
	for ( $i = strlen( $b ) - 1; $i >= 0; $i-- ) {
		$o = ord( $b[ $i ] );
		if ( $o < 255 ) {
			$b[ $i ] = chr( $o + 1 );
			return $b;
		}
		$b[ $i ] = "\0";
	}
	return $b;
}

// Provider order is the tie-break when two lists claim the same addresses.
// Names match the old hand list, so bot rows already stored keep their label.
$aws = json_of( 'https://ip-ranges.amazonaws.com/ip-ranges.json' );
$gcp = json_of( 'https://www.gstatic.com/ipranges/cloud.json' );
$oci = json_of( 'https://docs.oracle.com/iaas/tools/public_ip_ranges.json' );

// EC2 only: that is where rented machines live. The full AMAZON set also
// holds CloudFront and Amazon's own offices, which real visitors pass through.
$sources = [
	'DigitalOcean' => csv_cidrs( 'https://digitalocean.com/geo/google.csv' ),
	'GCP'          => array_map( static fn( $p ) => $p['ipv4Prefix'] ?? $p['ipv6Prefix'], $gcp['prefixes'] ),
	'Azure'        => azure_cidrs(),
	'AWS'          => array_merge(
		array_column( array_filter( $aws['prefixes'], static fn( $p ) => $p['service'] === 'EC2' ), 'ip_prefix' ),
		array_column( array_filter( $aws['ipv6_prefixes'], static fn( $p ) => $p['service'] === 'EC2' ), 'ipv6_prefix' )
	),
	'Linode'       => csv_cidrs( 'https://geoip.linode.com/' ),
	'Oracle Cloud' => array_merge( ...array_map( static fn( $r ) => array_column( $r['cidrs'], 'cidr' ), $oci['regions'] ) ),
];

$providers = array_keys( $sources );
$packed    = [];
$stats     = [];
foreach ( [ 4, 16 ] as $width ) {
	$all = [];
	foreach ( $providers as $pi => $name ) {
		foreach ( $sources[ $name ] as $cidr ) {
			$b = bounds( (string) $cidr );
			if ( $b !== null && strlen( $b[0] ) === $width ) {
				$all[] = [ $b[0], $b[1], $pi ];
			}
		}
	}
	// Sort by start, then provider priority, then sweep into non-overlapping
	// runs: same provider merges, a different one is clipped to what is left.
	usort( $all, static fn( $a, $b ) => strcmp( $a[0], $b[0] ) ?: $a[2] <=> $b[2] );
	$out = [];
	foreach ( $all as [ $lo, $hi, $pi ] ) {
		$n = count( $out );
		if ( $n > 0 && strcmp( $lo, $out[ $n - 1 ][1] ) <= 0 ) {
			if ( strcmp( $hi, $out[ $n - 1 ][1] ) <= 0 ) {
				continue;
			}
			if ( $out[ $n - 1 ][2] === $pi ) {
				$out[ $n - 1 ][1] = $hi;
				continue;
			}
			$lo = inc( $out[ $n - 1 ][1] );
		} elseif ( $n > 0 && $out[ $n - 1 ][2] === $pi && inc( $out[ $n - 1 ][1] ) === $lo ) {
			$out[ $n - 1 ][1] = $hi;
			continue;
		}
		$out[] = [ $lo, $hi, $pi ];
	}
	$bin = '';
	foreach ( $out as [ $lo, $hi, $pi ] ) {
		$bin .= $lo . $hi . chr( $pi );
	}
	$packed[ $width === 4 ? 'v4' : 'v6' ] = base64_encode( $bin );
	$stats[] = ( $width === 4 ? 'IPv4' : 'IPv6' ) . ': ' . count( $out ) . ' ranges';
}

$file = "<?php\n"
	. "// GENERATED by build-tools/update-datacenter-ranges.php on " . gmdate( 'Y-m-d' ) . ". Do not edit by hand.\n"
	. "// Records: start, end (4 bytes each for IPv4, 16 for IPv6), then one byte\n"
	. "// indexing `providers`. Sorted by start, never overlapping.\n"
	. "return " . var_export(
		[
			'generated' => gmdate( 'Y-m-d' ),
			'providers' => $providers,
			'v4'        => $packed['v4'],
			'v6'        => $packed['v6'],
		],
		true
	) . ";\n";

$path = $argv[1];
$guard = "if ( ! defined( 'ABSPATH' ) ) {\n\texit;\n}\n";
if ( file_put_contents( $path, "<?php\n" . $guard . substr( $file, 6 ) ) === false ) {
	exit( 1 );
}
echo "Wrote $path\n";
echo implode( ', ', $stats ), "\n";
