<?php
/**
 * User Guide page: USER.md renders to well-formed HTML whose table of contents
 * links all land on a heading, and hostile Markdown (raw HTML, script tags,
 * javascript:/data: links, attribute breakouts, oversized or malformed files,
 * symlinks) never produces anything but escaped text.
 *
 * Run from the plugin folder:  php tools/tests/guide-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';
require WPEL_DIR . 'includes/class-wpel-guide.php';

/** Tags the renderer may emit. Anything else in the output is a failure. */
function wpel_guide_tags_ok( $html ) {
	preg_match_all( '/<\/?([a-zA-Z0-9]+)/', $html, $m );
	$allowed = array_keys( WPEL_Guide::allowed_html() );
	return ! array_diff( array_unique( array_map( 'strtolower', $m[1] ) ), $allowed );
}

/** Every attribute the renderer emits, as name => values. */
function wpel_guide_attrs( $html ) {
	preg_match_all( '/\s([a-z-]+)="([^"]*)"/', $html, $m, PREG_SET_ORDER );
	$out = array();
	foreach ( $m as $a ) {
		$out[ $a[1] ][] = $a[2];
	}
	return $out;
}

/* ---------------------------------------------------------------------
 * The real USER.md.
 * ------------------------------------------------------------------ */

$md = WPEL_Guide::load( WPEL_DIR . WPEL_Guide::FILE );
wpel_check( '' !== $md, 'USER.md loads' );
$html = WPEL_Guide::render( $md );
wpel_check( 1 === substr_count( $html, '<h1 ' ), 'exactly one h1' );
wpel_check( substr_count( $html, '<h2 ' ) >= 20, 'every numbered section is an h2' );
wpel_check( wpel_guide_tags_ok( $html ), 'USER.md output uses only allowed tags' );
wpel_check( false === stripos( $html, '<script' ) && false === stripos( $html, 'javascript:' ), 'no script in USER.md output' );

// Balanced tags (a cheap well-formedness check).
foreach ( array( 'p', 'ul', 'ol', 'li', 'table', 'tr', 'td', 'th', 'blockquote', 'strong', 'em', 'code', 'a' ) as $tag ) {
	$open  = preg_match_all( '/<' . $tag . '[\s>]/', $html );
	$close = substr_count( $html, '</' . $tag . '>' );
	wpel_check( $open === $close, "balanced <$tag> ($open open, $close closed)" );
}

// Every in-page link lands on a heading id, and ids are unique.
preg_match_all( '/ id="([^"]+)"/', $html, $ids );
preg_match_all( '/href="#([^"]+)"/', $html, $anchors );
wpel_check( count( $ids[1] ) === count( array_unique( $ids[1] ) ), 'heading ids are unique' );
wpel_check( count( $anchors[1] ) >= 20, 'table of contents links are rendered (' . count( $anchors[1] ) . ')' );
foreach ( array_unique( $anchors[1] ) as $a ) {
	wpel_check( in_array( $a, $ids[1], true ), "anchor #$a has a heading" );
}
wpel_check( in_array( '4-quick-start-your-first-event-in-ten-minutes', $ids[1], true ), 'GitHub-style slug for a heading with a colon' );
wpel_check( in_array( '14-after-the-event-duplicate-archive-delete', $ids[1], true ), 'GitHub-style slug for a heading with commas' );

// Relative file links (README.md, SECURITY.md, LICENSE) are not served by the site, so they become text.
wpel_check( false === strpos( $html, 'href="README.md"' ) && false !== strpos( $html, 'README.md' ), 'relative file links shown as text' );

// Tables, nested lists, blockquotes, code.
wpel_check( false !== strpos( $html, '<table class="widefat striped"><thead><tr><th scope="col">Word</th>' ), 'tables render with WordPress table styling' );
wpel_check( false !== strpos( $html, '<th scope="col">Role</th><th scope="col" class="wpel-c">Manage campaigns and items</th>' ), 'roles table with :-: columns renders, centred' );
wpel_check( false === strpos( $html, '| --- |' ) && false === strpos( $html, ':-:' ), 'no table left as raw pipes' );
wpel_check( false === strpos( $html, '<p>|' ), 'no paragraph starts with a pipe' );
wpel_check( 1 === preg_match( '/<ol><li>[^<]*<strong>Signed up to attend<\/strong>|<li>Choose the campaign.*?<\/li><li>The sheet lists, sorted by name:<ul><li>/s', $html ), 'nested list under a numbered step' );
wpel_check( false !== strpos( $html, '<blockquote><p><strong>Disclaimer.</strong>' ), 'blockquote with bold' );
wpel_check( false !== strpos( $html, '<code>[event_list campaign=&quot;3&quot;]</code>' ), 'code span keeps its text, escaped' );
wpel_check( false !== strpos( $html, 'Event List &gt; User Guide' ), '">" in text is escaped' );

/* ---------------------------------------------------------------------
 * Hostile Markdown.
 * ------------------------------------------------------------------ */

$cases = array(
	'raw script'           => '<script>alert(1)</script>',
	'img onerror'          => 'Hello <img src=x onerror=alert(1)>',
	'bold html'            => '**<svg onload=alert(1)>**',
	'javascript link'      => '[click](javascript:alert(1))',
	'JaVaScRiPt link'      => '[click](JaVaScRiPt:alert(1))',
	'data link'            => '[click](data:text/html;base64,PHNjcmlwdD4=)',
	'vbscript link'        => '[click](vbscript:msgbox)',
	'http link'            => '[click](http://example.com/)',
	'protocol-relative'    => '[click](//evil.example/)',
	'credentials in url'   => '[click](https://user:pass@evil.example/)',
	'quote breakout'       => '[click](https://evil.example/"onmouseover="alert(1))',
	'entity breakout'      => '[click](https://evil.example/&quot;onmouseover=&quot;alert(1))',
	'encoded js'           => '[click](&#106;avascript:alert(1))',
	'anchor breakout'      => '[x](#a"onclick="alert(1))',
	'heading html'         => '## <script>alert(1)</script>',
	'heading id breakout'  => '## a" onclick="alert(1)',
	'table html'           => "| a | b |\n| --- | --- |\n| <script>x</script> | <b onclick=1>y</b> |",
	'list html'            => "- <iframe src=https://evil.example></iframe>\n- ok",
	'quote html'           => '> <style>body{display:none}</style>',
	'fenced html'          => "```\n<script>alert(1)</script>\n```",
	'code span html'       => '`<script>alert(1)</script>`',
	'mailto'               => '[mail](mailto:a@b.example)',
	'nested link label'    => '[[x](javascript:1)](https://ok.example/)',
	'newline in url'       => "[x](https://ok.example/\njavascript:alert(1))",
	'unicode lookalike'    => '[x](ｊavascript:alert(1))',
	'style attribute'      => '<p style="background:url(javascript:alert(1))">x</p>',
);
foreach ( $cases as $name => $input ) {
	$out = WPEL_Guide::render( $input );
	wpel_check( wpel_guide_tags_ok( $out ), "$name: only allowed tags" );
	wpel_check( ! preg_match( '/<(script|img|svg|iframe|style|b)\b/i', $out ), "$name: no live HTML from input" );
	wpel_check( ! preg_match( '/<[a-z][^>]*\son[a-z]+=/i', $out ), "$name: no event handler attribute in any tag" );
	$attrs = wpel_guide_attrs( $out );
	foreach ( isset( $attrs['href'] ) ? $attrs['href'] : array() as $href ) {
		wpel_check( 1 === preg_match( '/^(#[a-z0-9-]+|https:\/\/[A-Za-z0-9.-]+(\/[A-Za-z0-9._~%\/+-]*)?)$/', $href ), "$name: href is an anchor or plain https ($href)" );
	}
	foreach ( array_keys( $attrs ) as $attr ) {
		wpel_check( in_array( $attr, array( 'id', 'href', 'target', 'rel', 'class', 'scope', 'start' ), true ), "$name: attribute $attr is expected" );
	}
	foreach ( isset( $attrs['id'] ) ? $attrs['id'] : array() as $id ) {
		wpel_check( 1 === preg_match( '/^[a-z0-9_-]+$/', $id ), "$name: id is a plain slug ($id)" );
	}
}

// Allowed links do render, external ones safely.
$out = WPEL_Guide::render( 'See [the docs](https://wordpress.org/documentation/) and [setup](#setup).' );
wpel_check( false !== strpos( $out, '<a href="https://wordpress.org/documentation/" target="_blank" rel="noopener noreferrer">the docs</a>' ), 'https link opens in a new tab with noopener noreferrer' );
wpel_check( false !== strpos( $out, '<a href="#setup">setup</a>' ), 'anchor link renders' );
wpel_check( '' === WPEL_Guide::safe_href( 'https://ok.example/' . str_repeat( 'a', 2100 ) ), 'over-long URL refused' );
wpel_check( '' === WPEL_Guide::safe_href( '#UPPER' ), 'anchor must be a lowercase slug' );

// Ampersands and quotes in ordinary text are escaped exactly once.
$out = WPEL_Guide::render( 'Fish & chips "quoted" it\'s' );
wpel_check( '<p>Fish &amp; chips &quot;quoted&quot; it&apos;s</p>' === trim( $out ), 'text escaped exactly once' );

// Duplicate headings get distinct ids.
$out = WPEL_Guide::render( "## Same\n\n## Same" );
wpel_check( false !== strpos( $out, 'id="same"' ) && false !== strpos( $out, 'id="same-1"' ), 'duplicate headings get distinct ids' );

// Deep nesting is capped and still produces output.
$deep = '';
for ( $k = 0; $k < 30; $k++ ) {
	$deep .= str_repeat( '  ', $k ) . "- level $k\n";
}
$out = WPEL_Guide::render( $deep );
wpel_check( false !== strpos( $out, 'level 29' ) && wpel_guide_tags_ok( $out ), 'deeply nested list is capped, not lost' );

/* ---------------------------------------------------------------------
 * Loading the file.
 * ------------------------------------------------------------------ */

$tmp = sys_get_temp_dir() . '/wpel-guide-' . getmypid();
mkdir( $tmp, 0700 );

file_put_contents( "$tmp/ok.md", "\xEF\xBB\xBF# Title\r\nText\r\n" );
wpel_check( "# Title\nText\n" === WPEL_Guide::load( "$tmp/ok.md" ), 'BOM removed and line endings normalised' );

file_put_contents( "$tmp/big.md", str_repeat( "a\n", ( WPEL_Guide::MAX_BYTES / 2 ) + 1 ) );
wpel_check( '' === WPEL_Guide::load( "$tmp/big.md" ), 'file over the size limit refused' );

file_put_contents( "$tmp/bad.md", "# Bad \xC3\x28 UTF-8\n" );
wpel_check( '' === WPEL_Guide::load( "$tmp/bad.md" ), 'invalid UTF-8 refused' );

file_put_contents( "$tmp/empty.md", '' );
wpel_check( '' === WPEL_Guide::load( "$tmp/empty.md" ), 'empty file refused' );

file_put_contents( "$tmp/longline.md", str_repeat( 'x', WPEL_Guide::MAX_LINE + 1 ) );
wpel_check( '' === WPEL_Guide::load( "$tmp/longline.md" ), 'over-long line refused' );

file_put_contents( "$tmp/ctrl.md", "a\x00b\x1Bc\td\n" );
wpel_check( "abc\td\n" === WPEL_Guide::load( "$tmp/ctrl.md" ), 'control characters removed, tab kept' );

wpel_check( '' === WPEL_Guide::load( "$tmp/missing.md" ), 'missing file gives empty' );
wpel_check( '' === WPEL_Guide::load( $tmp ), 'directory refused' );
wpel_check( '' === WPEL_Guide::load( "$tmp/ok.md\0.php" ), 'NUL byte in path refused' );

if ( function_exists( 'symlink' ) && @symlink( "$tmp/ok.md", "$tmp/link.md" ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
	wpel_check( '' === WPEL_Guide::load( "$tmp/link.md" ), 'symlink refused' );
	unlink( "$tmp/link.md" );
}

foreach ( glob( "$tmp/*" ) as $f ) {
	unlink( $f );
}
rmdir( $tmp );

/* ---------------------------------------------------------------------
 * Wiring.
 * ------------------------------------------------------------------ */

$admin = (string) file_get_contents( WPEL_DIR . 'admin/class-wpel-admin.php' );
wpel_check( 1 === preg_match( "/'wpel-guide'\s*=>\s*array\(\s*__\(\s*'User Guide'[^)]*\),\s*WPEL_DB::CAP,\s*'guide\.php'\s*\)/", $admin ), 'User Guide page registered with the wpel_manage capability' );
$view = (string) file_get_contents( WPEL_DIR . 'admin/views/guide.php' );
wpel_check( false !== strpos( $view, "wp_kses( \$wpel_guide, WPEL_Guide::allowed_html(), array( 'https' ) )" ), 'view filters the guide through wp_kses with https only' );
wpel_check( false !== strpos( (string) file_get_contents( WPEL_DIR . 'wp-event-list.php' ), "includes/class-wpel-guide.php" ), 'guide class is loaded' );

wpel_done();
