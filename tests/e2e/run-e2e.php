<?php
/**
 * End-to-end release gate, run inside a live WordPress via:
 *   wp eval-file tests/e2e/run-e2e.php
 *
 * Builds its own throwaway content (two generated images, one block page,
 * one AI-marked post), renders the real pages over loopback HTTP, asserts
 * the badge/schema/notice output in the DOM, verifies the in-file XMP with
 * the plugin's own parsers, exercises the upload auto-detection path, and
 * cleans everything up again. Exits non-zero on the first failure.
 *
 * @package TransparAI
 */

// phpcs:disable Generic.PHP.RequireStrictTypes -- wp eval-file evaluates the
// body after stripping the opening tag; a strict_types declare would then no
// longer be the first statement and fatal. Dev-only script, not shipped.

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

// wp eval-file runs this body inside a function scope: top-level variables
// are NOT globals there, so the counter lives in $GLOBALS explicitly.
$GLOBALS['trai_e2e_failures'] = 0;

$trai_e2e_cleanup = array(
	'posts'   => array(),
	'options' => array(),
);

/**
 * Assertion helper.
 *
 * @param bool   $ok    Condition.
 * @param string $label What was checked.
 */
function trai_e2e_check( bool $ok, string $label ): void {
	if ( $ok ) {
		echo '  ok    ' . esc_html( $label ) . "\n";
		return;
	}
	++$GLOBALS['trai_e2e_failures'];
	echo '  FAIL  ' . esc_html( $label ) . "\n";
}

/**
 * Fetch a page over loopback HTTP and return its HTML.
 *
 * The site URL carries the host-mapped port (e.g. localhost:8094) which does
 * not exist inside the container, so the request goes to the local Apache on
 * port 80 with the original host preserved as a Host header. The target stays
 * the host name "localhost": a stack that defines WP_HTTP_BLOCK_EXTERNAL
 * blocks a request to 127.0.0.1, while localhost and the site's own host are
 * always let through.
 */
function trai_e2e_fetch( string $url ): string {
	$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	$port     = wp_parse_url( home_url(), PHP_URL_PORT );
	$loopback = (string) preg_replace( '#^https?://[^/]+#', 'http://localhost', $url );
	$response = wp_remote_get(
		$loopback,
		array(
			'timeout'     => 30,
			'sslverify'   => false,
			'redirection' => 0,
			'headers'     => array( 'Host' => $host . ( $port ? ':' . $port : '' ) ),
		)
	);
	if ( is_wp_error( $response ) ) {
		return '';
	}
	return (string) wp_remote_retrieve_body( $response );
}

/**
 * Create an attachment from a GD-generated JPEG.
 */
function trai_e2e_make_image( string $title, int $seed ): int {
	$img = imagecreatetruecolor( 480, 360 );
	imagefilledrectangle( $img, 0, 0, 480, 360, imagecolorallocate( $img, 40 * $seed % 255, 120, 200 ) );
	imagefilledellipse( $img, 240, 180, 200, 140, imagecolorallocate( $img, 250, 250, 250 ) );
	$tmp = wp_tempnam( 'trai-e2e-' . $seed . '.jpg' );
	imagejpeg( $img, $tmp, 85 );

	$id = media_handle_sideload(
		array(
			'name'     => 'trai-e2e-' . $title . '.jpg',
			'tmp_name' => $tmp,
		),
		0
	);
	return is_wp_error( $id ) ? 0 : (int) $id;
}

echo "TransparAI e2e gate\n";

require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

/* ---------------------------------------------------------------------------
 * Stage: settings snapshot + deterministic options
 * ------------------------------------------------------------------------- */

$trai_e2e_cleanup['options']['transparai_settings'] = get_option( 'transparai_settings' );
update_option(
	'transparai_settings',
	TransparAI_Options::sanitize(
		array(
			'badge_enabled' => '1',
			'badge_mode'    => 'overlay',
			'write_xmp'     => '1',
			'schema_output' => '1',
			'page_notice'   => '1',
			'autodetect'    => '1',
			'auto_repair'   => '1',
			'mode_certain'  => 'flag',
		)
	)
);

/* ---------------------------------------------------------------------------
 * Stage: media (flagged + negative) and the writer chain
 * ------------------------------------------------------------------------- */

$flagged  = trai_e2e_make_image( 'flagged', 3 );
$negative = trai_e2e_make_image( 'negative', 5 );
$trai_e2e_cleanup['posts'][] = $flagged;
$trai_e2e_cleanup['posts'][] = $negative;
trai_e2e_check( $flagged > 0 && $negative > 0, 'test images uploaded' );

TransparAI_Meta::flag( $flagged, 'manual' );
TransparAI_Meta::store_result( $flagged, array( 'generator' => 'E2E Generator', 'type' => 'generated' ) );
TransparAI_Writer::sync_attachment( $flagged );

$marked = true;
foreach ( TransparAI_Writer::attachment_files( $flagged ) as $trai_e2e_path ) {
	$marked = $marked && TransparAI_Writer::file_is_marked( $trai_e2e_path );
}
trai_e2e_check( $marked && array() !== TransparAI_Writer::attachment_files( $flagged ), 'XMP written into every size variant' );
trai_e2e_check( '' === (string) get_post_meta( $flagged, TransparAI_Meta::KEY_WRITE_ERROR, true ), 'no write errors recorded' );

TransparAI_Meta::unflag( $flagged );
TransparAI_Writer::sync_attachment( $flagged );
$unmarked = true;
foreach ( TransparAI_Writer::attachment_files( $flagged ) as $trai_e2e_path ) {
	$unmarked = $unmarked && ! TransparAI_Writer::file_is_marked( $trai_e2e_path );
}
trai_e2e_check( $unmarked, 'unlabeling removes the XMP again' );

TransparAI_Meta::flag( $flagged, 'manual' );
TransparAI_Writer::sync_attachment( $flagged );

/* ---------------------------------------------------------------------------
 * Stage: upload auto-detection (declared dST fixture must auto-flag)
 * ------------------------------------------------------------------------- */

$fixture = WP_PLUGIN_DIR . '/transparai/tests/fixtures/generated/xmp-dst.png';
if ( file_exists( $fixture ) ) {
	$tmp = wp_tempnam( 'trai-e2e-dst.png' );
	copy( $fixture, $tmp );
	$detected = media_handle_sideload(
		array(
			'name'     => 'trai-e2e-dst.png',
			'tmp_name' => $tmp,
		),
		0
	);
	$detected = is_wp_error( $detected ) ? 0 : (int) $detected;
	$trai_e2e_cleanup['posts'][] = $detected;
	trai_e2e_check( $detected > 0 && TransparAI_Meta::is_flagged( $detected ), 'declared-dST upload is auto-flagged on upload' );
	trai_e2e_check( 'auto' === get_post_meta( $detected, TransparAI_Meta::KEY_MARKED_BY, true ), 'auto flag is attributed to the scanner' );
} else {
	trai_e2e_check( false, 'detection fixture present (run `php tests/fixtures/make-fixtures.php`)' );
}

/* ---------------------------------------------------------------------------
 * Stage: browser-side processing (WordPress 7.1+). The original goes to
 * POST /media, every size to /sideload, and /finalize stores the metadata
 * after our filters ran, so the sizes are not in the database yet.
 * ------------------------------------------------------------------------- */

/**
 * Send one file body to a media route, as the browser pipeline does.
 *
 * @param array<string, mixed> $params Request parameters.
 * @return array<string, mixed> Response data, empty on an error.
 */
function trai_e2e_send_file( string $route, string $path, string $name, array $params ): array {
	$request = new WP_REST_Request( 'POST', $route );
	$request->set_query_params( $params );
	$request->set_header( 'Content-Type', (string) wp_get_image_mime( $path ) );
	$request->set_header( 'Content-Disposition', 'attachment; filename="' . $name . '"' );
	$request->set_body( (string) file_get_contents( $path ) );
	$response = rest_do_request( $request );
	if ( $response->is_error() ) {
		echo '        ' . esc_html( $response->as_error()->get_error_message() ) . "\n";
		return array();
	}
	return (array) $response->get_data();
}

if ( function_exists( 'wp_is_client_side_media_processing_enabled' ) ) {
	/* Core switches the routes on per secure host; WP-CLI has no host. */
	add_filter( 'wp_client_side_media_processing_enabled', '__return_true' );
	$trai_e2e_user = get_current_user_id();
	wp_set_current_user( (int) get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) )[0] );
	$trai_e2e_write = new ReflectionMethod( 'TransparAI_Writer', 'write_file' );

	foreach ( array( 'jpeg' => 'jpg', 'png' => 'png', 'webp' => 'webp', 'avif' => 'avif' ) as $trai_e2e_format => $trai_e2e_ext ) {
		$trai_e2e_encode = 'image' . $trai_e2e_format;
		if ( ! function_exists( $trai_e2e_encode ) || ! wp_image_editor_supports( array( 'mime_type' => 'image/' . $trai_e2e_format ) ) ) {
			trai_e2e_check( false, 'browser pipeline ' . $trai_e2e_format . ': the server can create test images' );
			continue;
		}
		$trai_e2e_files = array();
		foreach ( array( 'full' => array( 1200, 900 ), 'scaled' => array( 1100, 825 ), 'medium' => array( 300, 225 ), 'thumbnail' => array( 150, 150 ) ) as $trai_e2e_size => $trai_e2e_dim ) {
			$trai_e2e_img = imagecreatetruecolor( $trai_e2e_dim[0], $trai_e2e_dim[1] );
			imagefilledellipse( $trai_e2e_img, 90, 90, 80, 60, (int) imagecolorallocate( $trai_e2e_img, 250, 120, 40 ) );
			$trai_e2e_files[ $trai_e2e_size ] = wp_tempnam( 'trai-e2e-' . $trai_e2e_size );
			$trai_e2e_encode( $trai_e2e_img, $trai_e2e_files[ $trai_e2e_size ] );
		}
		$trai_e2e_write->invoke( null, $trai_e2e_files['full'], $trai_e2e_format, 'generated' );

		$trai_e2e_base = 'trai-e2e-browser-' . $trai_e2e_format;
		$trai_e2e_made = trai_e2e_send_file( '/wp/v2/media', $trai_e2e_files['full'], $trai_e2e_base . '.' . $trai_e2e_ext, array( 'generate_sub_sizes' => false, 'convert_format' => false ) );
		$trai_e2e_id   = (int) ( $trai_e2e_made['id'] ?? 0 );
		$trai_e2e_cleanup['posts'][] = $trai_e2e_id;
		trai_e2e_check( $trai_e2e_id > 0 && TransparAI_Meta::is_flagged( $trai_e2e_id ), 'browser pipeline ' . $trai_e2e_format . ': the original is detected and labeled' );

		$trai_e2e_sizes = array();
		foreach ( array( 'scaled' => '-scaled', 'medium' => '-300x225', 'thumbnail' => '-150x150' ) as $trai_e2e_size => $trai_e2e_suffix ) {
			$trai_e2e_sizes[] = trai_e2e_send_file( '/wp/v2/media/' . $trai_e2e_id . '/sideload', $trai_e2e_files[ $trai_e2e_size ], $trai_e2e_base . $trai_e2e_suffix . '.' . $trai_e2e_ext, array( 'image_size' => $trai_e2e_size, 'convert_format' => false ) );
		}
		$trai_e2e_request = new WP_REST_Request( 'POST', '/wp/v2/media/' . $trai_e2e_id . '/finalize' );
		$trai_e2e_request->set_body_params( array( 'sub_sizes' => array_values( array_filter( $trai_e2e_sizes ) ) ) );
		$trai_e2e_done = rest_do_request( $trai_e2e_request );

		$trai_e2e_paths    = TransparAI_Writer::attachment_files( $trai_e2e_id );
		$trai_e2e_unmarked = array_filter( $trai_e2e_paths, static fn( string $path ): bool => ! TransparAI_Writer::file_is_marked( $path ) );
		trai_e2e_check( ! $trai_e2e_done->is_error() && 4 === count( $trai_e2e_paths ), 'browser pipeline ' . $trai_e2e_format . ': finalized with original, scaled and two sizes, got ' . count( $trai_e2e_paths ) );
		trai_e2e_check( array() === $trai_e2e_unmarked, 'browser pipeline ' . $trai_e2e_format . ': every file is marked after finalize, unmarked: ' . implode( ' ', array_map( 'basename', $trai_e2e_unmarked ) ) );
		trai_e2e_check( ! TransparAI_Repair::files_changed( $trai_e2e_id ) && '' === (string) get_post_meta( $trai_e2e_id, TransparAI_Meta::KEY_WRITE_ERROR, true ), 'browser pipeline ' . $trai_e2e_format . ': fingerprint is current, no write error' );
		array_map( 'wp_delete_file', $trai_e2e_files );
	}
	wp_set_current_user( $trai_e2e_user );
} else {
	echo "  skip  browser pipeline (WordPress before 7.1)\n";
}

/* ---------------------------------------------------------------------------
 * Stage: block page rendering (badges, schema, notices, negatives)
 * ------------------------------------------------------------------------- */

$flagged_url  = wp_get_attachment_image_url( $flagged, 'large' );
$negative_url = wp_get_attachment_image_url( $negative, 'large' );
$content      =
	'<!-- wp:image {"id":' . $flagged . ',"sizeSlug":"large","linkDestination":"none"} -->'
	. '<figure class="wp-block-image size-large"><img src="' . $flagged_url . '" alt="" class="wp-image-' . $flagged . '"/></figure><!-- /wp:image -->'
	. '<!-- wp:image {"id":' . $negative . ',"sizeSlug":"large","linkDestination":"none"} -->'
	. '<figure class="wp-block-image size-large"><img src="' . $negative_url . '" alt="" class="wp-image-' . $negative . '"/></figure><!-- /wp:image -->'
	. '<!-- wp:paragraph --><p>Inline <img class="wp-image-' . $flagged . '" style="width:48px" src="' . wp_get_attachment_image_url( $flagged, 'thumbnail' ) . '" alt=""/> flow.</p><!-- /wp:paragraph -->'
	. '<!-- wp:cover {"url":"' . $flagged_url . '","id":' . $flagged . ',"dimRatio":50} -->'
	. '<div class="wp-block-cover"><span aria-hidden="true" class="wp-block-cover__background has-background-dim"></span>'
	. '<img class="wp-block-cover__image-background wp-image-' . $flagged . '" alt="" src="' . $flagged_url . '" data-object-fit="cover"/>'
	. '<div class="wp-block-cover__inner-container"><!-- wp:paragraph --><p>Cover</p><!-- /wp:paragraph --></div></div><!-- /wp:cover -->';

$page_id = wp_insert_post(
	array(
		'post_title'   => 'TransparAI e2e page',
		'post_name'    => 'trai-e2e-page-' . time(),
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_content' => $content,
	)
);
$trai_e2e_cleanup['posts'][] = (int) $page_id;

$post_id = wp_insert_post(
	array(
		'post_title'   => 'TransparAI e2e AI text',
		'post_name'    => 'trai-e2e-post-' . time(),
		'post_type'    => 'post',
		'post_status'  => 'publish',
		'post_content' => '<!-- wp:paragraph --><p>Machine written words.</p><!-- /wp:paragraph -->',
	)
);
$trai_e2e_cleanup['posts'][] = (int) $post_id;
update_post_meta( (int) $post_id, TransparAI_Meta::KEY_CONTENT_AI, '1' );

delete_transient( 'transparai_url_map' );

$html = trai_e2e_fetch( get_permalink( (int) $page_id ) );
trai_e2e_check( '' !== $html, 'block page renders over loopback HTTP' );
trai_e2e_check( 3 === substr_count( $html, 'class="trai-badge' ), 'exactly one badge per flagged render (standard, inline, cover), negative stays clean, got ' . substr_count( $html, 'class="trai-badge' ) );
trai_e2e_check( ! str_contains( $html, 'wp-image-' . $negative . '"' ) || ! preg_match( '/<span class="trai-wrap[^>]*>\s*<img[^>]*wp-image-' . $negative . '/', $html ), 'negative image is not wrapped' );
trai_e2e_check( str_contains( $html, 'trai-wrap--fill' ), 'cover background wrap takes the full-bleed role' );
trai_e2e_check( str_contains( $html, 'trai-page-notice' ), 'site-wide page notice appears' );

$schema_ok = false;
if ( preg_match( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $m ) ) {
	$data      = json_decode( $m[1], true );
	$graph     = is_array( $data ) ? ( $data['@graph'] ?? array() ) : array();
	$schema_ok = array() !== $graph
		&& str_contains( (string) wp_json_encode( $graph ), 'trainedAlgorithmicMedia' )
		&& str_contains( (string) wp_json_encode( $graph ), 'E2E Generator' );
}
trai_e2e_check( $schema_ok, 'schema JSON-LD parses and carries dST + generator' );

$post_html = trai_e2e_fetch( get_permalink( (int) $post_id ) );
trai_e2e_check( str_contains( $post_html, 'class="trai-notice trai-notice--block' ), 'AI-written post shows the content note' );
trai_e2e_check( str_contains( $post_html, '"@type":"Article"' ) && str_contains( $post_html, 'IPTC:DigitalSourceType' ), 'AI-written post carries its own JSON-LD node with both vocabularies' );

$clean_html = trai_e2e_fetch( home_url( '/?p=999999&nonexist=1' ) );
trai_e2e_check( ! str_contains( $clean_html, 'trai-page-notice' ), 'pages without labeled media get no page notice' );

/* ---------------------------------------------------------------- compliance module */
$trai_e2e_cleanup['options']['transparai_compliance'] = get_option( 'transparai_compliance' );
$trai_e2e_cleanup['options']['transparai_systems']    = get_option( 'transparai_systems' );

trai_e2e_check( is_int( TransparAI_Compliance::score() ), 'readiness score is an integer' );
TransparAI_Compliance::save_assessment( array_fill_keys( array_keys( TransparAI_Compliance::questions() ), 'yes' ) );
trai_e2e_check( 6 === count( TransparAI_Compliance::applicable() ), 'assessment with six yes answers lists six obligations' );
$trai_e2e_report = TransparAI_Meta::report( 'all' );
trai_e2e_check( isset( $trai_e2e_report['compliance']['score'], $trai_e2e_report['log'] ), 'report carries compliance summary and site log' );
trai_e2e_check( $trai_e2e_report['document_hash'] === TransparAI_Meta::report( 'all' )['document_hash'], 'report hash stays stable across two calls' );

$trai_e2e_system = TransparAI_Systems::declare( 'E2E Recommender', 'personalisation' );
TransparAI_Systems::set_visible( array( $trai_e2e_system ) );
update_option( 'transparai_settings', array_merge( TransparAI_Options::all(), array( 'systems_notice' => '1', 'systems_notice_style' => 'footer' ) ) );
$trai_e2e_home = trai_e2e_fetch( home_url( '/' ) );
trai_e2e_check( str_contains( $trai_e2e_home, 'trai-page-notice__systems' ) && str_contains( $trai_e2e_home, 'E2E Recommender' ), 'AI systems notice names the visible system in the shared footer line' );
TransparAI_Systems::undeclare( $trai_e2e_system );
trai_e2e_check( ! str_contains( trai_e2e_fetch( home_url( '/' ) ), 'trai-page-notice__systems' ), 'notice disappears with the declaration' );

/* Notice styles, title badge and feed prefix on the AI-written post. */
update_option(
	'transparai_settings',
	array_merge(
		TransparAI_Options::all(),
		array(
			'content_notice_style'    => 'banner',
			'content_notice_position' => 'both',
			'content_title_badge'     => '1',
			'feed_title_prefix'       => '1',
			'feed_notice'             => '1',
		)
	)
);
$trai_e2e_post_html = trai_e2e_fetch( get_permalink( $post_id ) );
trai_e2e_check( 2 === substr_count( $trai_e2e_post_html, 'trai-notice--banner' ) && str_contains( $trai_e2e_post_html, 'trai-notice-dismiss' ), 'banner note on both sides with a dismiss button' );
trai_e2e_check( str_contains( $trai_e2e_post_html, 'trai-title-badge' ), 'title badge appears on the AI-written post' );
$trai_e2e_feed = trai_e2e_fetch( get_feed_link() );
trai_e2e_check( str_contains( $trai_e2e_feed, '[AI] ' ), 'feed item title carries the [AI] prefix' );

/* Public labelling filter for theme markup. */
$trai_e2e_fragment = apply_filters( 'transparai_label_media', '<div><img class="wp-image-' . $flagged . '" src="' . esc_url( wp_get_attachment_url( $flagged ) ) . '"></div>' );
trai_e2e_check( str_contains( (string) $trai_e2e_fragment, 'trai-badge' ), 'transparai_label_media filter badges theme-rendered markup' );

/* ---------------------------------------------------------------------------
 * Cleanup
 * ------------------------------------------------------------------------- */

foreach ( array_filter( $trai_e2e_cleanup['posts'] ) as $trai_e2e_id ) {
	wp_delete_post( (int) $trai_e2e_id, true );
}
foreach ( $trai_e2e_cleanup['options'] as $trai_e2e_name => $trai_e2e_value ) {
	if ( false === $trai_e2e_value ) {
		delete_option( $trai_e2e_name );
	} else {
		update_option( $trai_e2e_name, $trai_e2e_value );
	}
}
delete_transient( 'transparai_url_map' );
delete_transient( 'transparai_stats' );

if ( $GLOBALS['trai_e2e_failures'] > 0 ) {
	echo 'e2e gate: ' . (int) $GLOBALS['trai_e2e_failures'] . " failure(s)\n";
	exit( 1 );
}
echo "e2e gate: all checks passed\n";
