<?php

declare( strict_types=1 );

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WC_BUNNY_SECRET_KEY', 'unit-test-secret-key-material-32-chars-minimum' );

require_once dirname( __DIR__ ) . '/includes/Security/Encryption.php';
require_once dirname( __DIR__ ) . '/includes/Security/PathSanitizer.php';
require_once dirname( __DIR__ ) . '/includes/Bunny/SignedUrlGenerator.php';

use WCBunnySecureDownloads\Bunny\SignedUrlGenerator;
use WCBunnySecureDownloads\Security\Encryption;
use WCBunnySecureDownloads\Security\PathSanitizer;

$failures = array();
$tests    = 0;

$assert_same = static function ( $expected, $actual, string $label ) use ( &$failures, &$tests ): void {
	++$tests;
	if ( $expected !== $actual ) {
		$failures[] = sprintf( '%s: expected %s, got %s', $label, var_export( $expected, true ), var_export( $actual, true ) );
	}
};

$assert_throws = static function ( callable $callback, string $label ) use ( &$failures, &$tests ): void {
	++$tests;
	try {
		$callback();
		$failures[] = $label . ': expected an exception';
	} catch ( InvalidArgumentException $exception ) {
		// Expected.
	}
};

$assert_same( 'test.pdf', PathSanitizer::from_bunny_uri( 'bunny://test.pdf' ), 'root file' );
$assert_same( 'folder/test.pdf', PathSanitizer::from_bunny_uri( 'bunny://folder/test.pdf' ), 'nested file' );
$assert_same( 'étrendek/hétfői étrend.pdf', PathSanitizer::from_bunny_uri( 'bunny://étrendek/hétfői étrend.pdf' ), 'unicode and spaces' );
$assert_same( 'archive/file', PathSanitizer::from_bunny_uri( 'bunny://archive/file' ), 'extensionless file' );
$assert_same( 'archive/file.zip', PathSanitizer::from_bunny_uri( 'bunny://archive/file.zip' ), 'zip file' );
$assert_same( 'base/folder/file.pdf', PathSanitizer::join( '/base/', '/folder/file.pdf' ), 'path join' );

foreach ( array( 'bunny://', 'bunny://../test.pdf', 'bunny://folder/../test.pdf', 'bunny://%2e%2e/test.pdf', 'bunny://%252e%252e/test.pdf', "bunny://bad\0file", 'bunny://%00file', 'bunny://file%3Fdownload', 'bunny://folder%5Cfile.pdf', 'bunny://folder\\file.pdf' ) as $invalid_path ) {
	$assert_throws(
		static fn() => PathSanitizer::from_bunny_uri( $invalid_path ),
		'reject ' . str_replace( "\0", '\\0', $invalid_path )
	);
}

$generator = new SignedUrlGenerator( 'files.example.com', 'test-secret-key', 'downloads' );
$url       = $generator->generate_signed_url( 'étrend file.pdf', 2000000000 );
$assert_same(
	'https://files.example.com/downloads/%C3%A9trend%20file.pdf?token=HS256-Yd9htoSew9zIzSWKm6Xy5BQIrdwLS6vMqDXCXe5RjpI&expires=2000000000',
	$url,
	'official HMAC-SHA256 format'
);
$assert_throws(
	static fn() => $generator->generate_signed_url( '../secret.pdf', 2000000000 ),
	'signer rejects traversal'
);
$assert_throws(
	static fn() => $generator->generate_signed_url( 'file.pdf', 1 ),
	'signer rejects expired timestamp'
);

$plaintext  = 'storage-access-key-value';
$encrypted  = Encryption::encrypt( $plaintext );
$decrypted  = Encryption::decrypt( $encrypted );
$assert_same( $plaintext, $decrypted, 'encryption round trip' );
$assert_same( false, str_contains( $encrypted, $plaintext ), 'ciphertext does not contain plaintext' );
$assert_same( true, Encryption::is_encrypted_value( $encrypted ), 'encrypted value detection' );
$assert_same( false, Encryption::is_encrypted_value( $plaintext ), 'plaintext detection' );

$tampered = substr( $encrypted, 0, -1 ) . ( str_ends_with( $encrypted, 'A' ) ? 'B' : 'A' );
++ $tests;
try {
	Encryption::decrypt( $tampered );
	$failures[] = 'tampered ciphertext must fail authentication';
} catch ( RuntimeException $exception ) {
	// Expected.
}

if ( $failures ) {
	fwrite( STDERR, implode( PHP_EOL, $failures ) . PHP_EOL );
	exit( 1 );
}

echo sprintf( "OK (%d assertions)\n", $tests );
