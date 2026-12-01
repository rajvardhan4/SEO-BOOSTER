<?php
/**
 * Self-contained unit & integration test harness for Content & Image Updater (v2.5.0).
 * Runs under PHP 8.2 CLI using lightweight in-memory WordPress stubs.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'SEOB_DIR', dirname( __DIR__ ) . '/02-SOURCE-CODE/seo-boster/' );
define( 'SEOB_URL', 'https://example.com/wp-content/plugins/seo-boster/' );
define( 'SEOB_VERSION', '2.5.0' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );

// In-memory WordPress storage simulation.
$GLOBALS['_posts']     = array();
$GLOBALS['_postmeta']  = array();
$GLOBALS['_options']   = array( 'blogname' => 'Apex Pavers & Hardscapes', 'home' => 'https://example.com', 'date_format' => 'Y-m-d', 'time_format' => 'H:i' );
$GLOBALS['_tax_terms'] = array();
$GLOBALS['_next_id']   = 100;
$GLOBALS['_filters']   = array();

class WP_Error {
	private $code;
	private $msg;
	private $data;
	public function __construct( $c, $m, $d = array() ) { $this->code = $c; $this->msg = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->msg; }
	public function get_error_data() { return $this->data; }
}
class WP_Post {
	public $ID;
	public $post_title = '';
	public $post_content = '';
	public $post_excerpt = '';
	public $post_status = 'publish';
	public $post_type = 'areas-we-serve';
	public $post_name = '';
	public $post_mime_type = '';
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $t, $d = '' ) { return $t; }
function esc_html__( $t, $d = '' ) { return $t; }
function esc_attr__( $t, $d = '' ) { return $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8' ); }
function esc_url_raw( $u, $p = null ) { return filter_var( (string) $u, FILTER_SANITIZE_URL ); }
function wp_strip_all_tags( $s, $r = false ) { return strip_tags( (string) $s ); }
function wp_kses_post( $s ) { return (string) $s; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_title( $s ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $s ) ), '-' ); }
function sanitize_file_name( $s ) { return sanitize_title( $s ); }
function wp_specialchars_decode( $s, $q = ENT_QUOTES ) { return htmlspecialchars_decode( (string) $s, $q ); }
function wp_slash( $v ) { return is_string( $v ) ? addslashes( $v ) : $v; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function wp_json_encode( $d, $o = 0 ) { return json_encode( $d, $o ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( (string) $u, $c ); }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, is_array( $a ) ? $a : array() ); }
if ( ! function_exists( 'mb_strpos' ) ) {
	function mb_strpos( $h, $n, $o = 0 ) { return strpos( (string) $h, (string) $n, $o ); }
}
if ( ! function_exists( 'mb_strrpos' ) ) {
	function mb_strrpos( $h, $n, $o = 0 ) { return strrpos( (string) $h, (string) $n, $o ); }
}
if ( ! function_exists( 'mb_strlen' ) ) {
	function mb_strlen( $s ) { return strlen( (string) $s ); }
}
if ( ! function_exists( 'mb_substr' ) ) {
	function mb_substr( $s, $start, $len = null ) { return null === $len ? substr( (string) $s, $start ) : substr( (string) $s, $start, $len ); }
}
if ( ! function_exists( 'mb_substr_count' ) ) {
	function mb_substr_count( $h, $n ) { return substr_count( (string) $h, (string) $n ); }
}
function wp_list_pluck( $l, $f ) { $o = array(); foreach ( (array) $l as $x ) { $x = (array) $x; if ( isset( $x[ $f ] ) ) { $o[] = $x[ $f ]; } } return $o; }
function absint( $n ) { return abs( (int) $n ); }
function apply_filters( $tag, $val ) { return $val; }
function do_action( $tag ) {}
function add_action( $t, $c, $p = 10, $a = 1 ) {}
function add_filter( $t, $c, $p = 10, $a = 1 ) {}
function did_action( $t ) { return 0; }
function is_admin() { return true; }
function current_user_can( $c, $id = 0 ) { return true; }
function get_current_user_id() { return 1; }
function current_time( $t ) { return 'timestamp' === $t ? time() : gmdate( 'Y-m-d H:i:s' ); }
function date_i18n( $f, $ts ) { return gmdate( $f, $ts ); }
function get_bloginfo( $k = '' ) { return 'Apex Pavers & Hardscapes'; }
function home_url( $p = '' ) { return 'https://example.com' . $p; }
function untrailingslashit( $s ) { return rtrim( $s, '/\\' ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['_options'] ) ? $GLOBALS['_options'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['_options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['_options'][ $k ] ); return true; }
function get_transient( $k ) { return get_option( '_tr_' . $k, false ); }
function set_transient( $k, $v, $e = 0 ) { return update_option( '_tr_' . $k, $v ); }
function wp_salt( $s = 'auth' ) { return 'test-salt-key-12345'; }
function get_post( $id ) { return isset( $GLOBALS['_posts'][ (int) $id ] ) ? $GLOBALS['_posts'][ (int) $id ] : null; }
function get_the_title( $id ) { $p = get_post( $id ); return $p ? $p->post_title : ''; }
function get_permalink( $id ) { $p = get_post( $id ); return $p ? 'https://example.com/' . $p->post_name . '/' : ''; }
function get_edit_post_link( $id ) { return 'https://example.com/wp-admin/post.php?post=' . (int) $id . '&action=edit'; }
function wp_update_post( $args, $wp_error = false ) {
	$id = (int) $args['ID'];
	if ( ! isset( $GLOBALS['_posts'][ $id ] ) ) { return 0; }
	foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_status' ) as $f ) {
		if ( isset( $args[ $f ] ) ) {
			// Match WP core: wp_update_post runs wp_unslash internally.
			$GLOBALS['_posts'][ $id ]->$f = stripslashes( (string) $args[ $f ] );
		}
	}
	return $id;
}
function get_posts( $args ) {
	$pt = isset( $args['post_type'] ) ? $args['post_type'] : 'post';
	$out = array();
	foreach ( $GLOBALS['_posts'] as $p ) {
		if ( $p->post_type === $pt ) {
			if ( ! empty( $args['fields'] ) && 'ids' === $args['fields'] ) {
				$out[] = $p->ID;
			} else {
				$out[] = $p;
			}
		}
	}
	return $out;
}
function get_post_types( $a = array(), $o = 'names' ) {
	$o1 = (object) array( 'labels' => (object) array( 'name' => 'Areas We Serve' ) );
	$o2 = (object) array( 'labels' => (object) array( 'name' => 'Pages' ) );
	return array( 'areas-we-serve' => $o1, 'page' => $o2 );
}
function wp_count_posts( $pt ) {
	$pub = 0;
	foreach ( $GLOBALS['_posts'] as $p ) {
		if ( $p->post_type === $pt && 'publish' === $p->post_status ) { ++$pub; }
	}
	return (object) array( 'publish' => $pub, 'draft' => 0 );
}
function post_type_exists( $pt ) { return in_array( $pt, array( 'areas-we-serve', 'page', 'post' ), true ); }
function taxonomy_exists( $t ) { return 'location' === $t; }
function get_the_terms( $id, $t ) { return isset( $GLOBALS['_tax_terms'][ (int) $id ] ) ? $GLOBALS['_tax_terms'][ (int) $id ] : false; }
function get_post_meta( $id, $key = '', $single = false ) {
	$id = (int) $id;
	if ( '' === $key ) {
		$all = array();
		foreach ( ( isset( $GLOBALS['_postmeta'][ $id ] ) ? $GLOBALS['_postmeta'][ $id ] : array() ) as $k => $v ) {
			$all[ $k ] = array( $v );
		}
		return $all;
	}
	if ( isset( $GLOBALS['_postmeta'][ $id ][ $key ] ) ) {
		return $GLOBALS['_postmeta'][ $id ][ $key ];
	}
	return $single ? '' : array();
}
function update_post_meta( $id, $key, $val ) {
	$id = (int) $id;
	// WordPress core runs wp_unslash on metadata values before storing!
	if ( is_string( $val ) ) {
		$val = stripslashes( $val );
	}
	$GLOBALS['_postmeta'][ $id ][ $key ] = $val;
	return true;
}
function delete_post_meta( $id, $key ) { unset( $GLOBALS['_postmeta'][ (int) $id ][ $key ] ); return true; }
function clean_post_cache( $id ) {}
function get_post_thumbnail_id( $id ) { return (int) get_post_meta( $id, '_thumbnail_id', true ); }
function set_post_thumbnail( $id, $tid ) { return update_post_meta( $id, '_thumbnail_id', (int) $tid ); }
function wp_get_attachment_image_url( $id, $size = 'full' ) { return 'https://example.com/wp-content/uploads/img-' . (int) $id . '.jpg'; }
function wp_get_attachment_image_src( $id, $size = 'full' ) { return array( wp_get_attachment_image_url( $id ), 1200, 800 ); }
function wp_get_attachment_metadata( $id ) { return array( 'width' => 1200, 'height' => 800 ); }
function get_attached_file( $id ) { return '/tmp/img-' . (int) $id . '.jpg'; }
function wp_get_attachment_caption( $id ) { return ''; }
function attachment_url_to_postid( $u ) { if ( preg_match( '/img-(\d+)\.jpg/', (string) $u, $m ) ) { return (int) $m[1]; } return 0; }
function get_page_by_path( $p ) { return null; }
function get_theme_mod( $k ) { return 0; }
function has_blocks( $c ) { return false !== strpos( (string) $c, '<!-- wp:' ); }
function sanitize_hex_color( $c ) { $c = trim( (string) $c ); return preg_match( '/^#([a-fA-F0-9]{3}|[a-fA-F0-9]{6})$/', $c ) ? $c : ''; }
function admin_url( $p = '' ) { return 'https://example.com/wp-admin/' . ltrim( (string) $p, '/' ); }
function add_shortcode( $t, $c ) {}
function wp_get_theme() { return new class { public function get( $k ) { return 'Divi'; } }; }
function get_template() { return 'Divi'; }
function get_post_field( $f, $id ) { $p = get_post( $id ); return ( $p && isset( $p->$f ) ) ? $p->$f : ''; }
function get_post_type( $id ) { $p = get_post( $id ); return $p ? $p->post_type : ''; }
function is_singular( $pt = '' ) { return false; }
function get_queried_object_id() { return 0; }
function wp_is_block_theme() { return false; }
function wp_remote_post( $url, $args ) {
	// Mock AI response returning rewritten keys matching whatever payload keys were requested!
	$body = json_decode( $args['body'], true );
	$user_msg = '';
	if ( isset( $body['messages'] ) ) {
		foreach ( $body['messages'] as $m ) {
			if ( 'user' === $m['role'] ) { $user_msg = $m['content']; }
		}
	}
	$reply = array(
		'seo_title' => 'Custom Paver Installation in Dallas | Apex Pavers',
		'meta_desc' => 'Need premier custom paver installation in Dallas, TX? Apex Pavers builds long-lasting patios, walkways & driveways. Call today for a free estimate!',
	);
	$j_start = strpos( $user_msg, '{' );
	$j_end   = strrpos( $user_msg, '}' );
	$parsed  = ( false !== $j_start && false !== $j_end ) ? json_decode( substr( $user_msg, $j_start, $j_end - $j_start + 1 ), true ) : null;
	if ( is_array( $parsed ) && ! empty( $parsed['fields_to_rewrite'] ) ) {
		foreach ( $parsed['fields_to_rewrite'] as $k => $v ) {
			if ( false !== strpos( $k, 'heading' ) ) {
				$reply[ $k ] = 'Unique Dallas Craftsmen For ' . ucwords( str_replace( '_', ' ', $k ) );
			} else {
				$reply[ $k ] = 'Completely fresh unique copy written specifically for Dallas homeowners about custom paver installation and local craftsmanship.';
			}
		}
	}
	if ( is_array( $parsed ) && ! empty( $parsed['slots'] ) ) {
		foreach ( $parsed['slots'] as $k => $info ) {
			if ( isset( $info['type'] ) && 'html_block' === $info['type'] ) {
				$reply[ $k ] = '<h2>Unique Divi Heading For Dallas</h2><p>Freshly rewritten Divi paragraph mentioning Dallas paver installation quality.</p>';
			} elseif ( isset( $info['field'] ) && 'editor' === $info['field'] ) {
				$reply[ $k ] = '<p>Freshly rewritten Elementor paragraph for Tampa Bay customers looking for custom paver installation.</p>';
			} else {
				$reply[ $k ] = 'Unique Rewritten Heading In Local City';
			}
		}
	}
	return array(
		'response' => array( 'code' => 200 ),
		'body'     => json_encode( array( 'choices' => array( array( 'message' => array( 'content' => json_encode( $reply ) ), 'finish_reason' => 'stop' ) ) ) ),
	);
}
function wp_safe_remote_post( $u, $a ) { return wp_remote_post( $u, $a ); }
function wp_remote_get( $u, $a ) { return array( 'response' => array( 'code' => 404 ), 'body' => '' ); }
function wp_remote_retrieve_response_code( $r ) { return (int) $r['response']['code']; }
function wp_remote_retrieve_body( $r ) { return (string) $r['body']; }

// Load plugin classes.
require_once SEOB_DIR . 'includes/class-seob-module.php';
require_once SEOB_DIR . 'includes/class-seob-security.php';
require_once SEOB_DIR . 'includes/class-seob-backup-manager.php';
require_once SEOB_DIR . 'includes/class-seob-image-optimizer.php';
require_once SEOB_DIR . 'includes/class-seob-rankmath-bridge.php';
require_once SEOB_DIR . 'modules/area-pages/class-seob-ap-schema.php';
require_once SEOB_DIR . 'modules/area-pages/class-seob-ap-ai.php';
require_once SEOB_DIR . 'modules/area-pages/class-seob-ap-design.php';
require_once SEOB_DIR . 'modules/area-pages/class-seob-ap-nav.php';
require_once SEOB_DIR . 'modules/area-pages/class-seob-ap-images.php';
require_once SEOB_DIR . 'modules/area-pages/class-seob-ap-writer.php';
require_once SEOB_DIR . 'modules/content-updater/class-seob-cu-analyzer.php';
require_once SEOB_DIR . 'modules/content-updater/class-seob-cu-transformer.php';
require_once SEOB_DIR . 'modules/content-updater/class-seob-cu-designer.php';
require_once SEOB_DIR . 'modules/content-updater/class-seob-cu-jobs.php';
require_once SEOB_DIR . 'modules/content-updater/class-seob-content-updater.php';

// Configure mock AI key & mock media attachments.
SEOB_AP_AI::save( 'openai', 'gpt-4.1-mini', 'sk-test-1234567890' );
for ( $i = 501; $i <= 510; $i++ ) {
	$a = new WP_Post();
	$a->ID = $i;
	$a->post_type = 'attachment';
	$a->post_status = 'inherit';
	$a->post_title = 'Custom Paver Photo ' . $i;
	$a->post_mime_type = 'image/jpeg';
	$GLOBALS['_posts'][ $i ] = $a;
}

// Seed 2 cloned ACF Area Pages (to test duplicate detection, ACF rewrite + photo swap + rollback).
foreach ( array( 101 => 'Dallas, TX', 102 => 'Plano, TX' ) as $pid => $city ) {
	$p = new WP_Post();
	$p->ID = $pid;
	$p->post_type = 'areas-we-serve';
	$p->post_title = "Paver Installation in {$city}";
	$p->post_name = sanitize_title( $p->post_title );
	$GLOBALS['_posts'][ $pid ] = $p;
	update_post_meta( $pid, 'location', $city );
	update_post_meta( $pid, 'page_heading', "Best Paver Installation in {$city}" );
	update_post_meta( $pid, 'section_2_heading', "Top Quality Paver Installation in {$city}" );
	update_post_meta( $pid, 'section_2_description', "We build durable brick patios, walkways, and custom driveways for homeowners across {$city} with strict attention to drainage and long-term structural stability." );
	update_post_meta( $pid, 'section_3_heading', "Why Choose Our Paver Team in {$city}" );
	update_post_meta( $pid, 'section_3_description', "<p>Our skilled installers handle excavation, base compaction, and precision screeding for every {$city} residential outdoor living project.</p>" );
	update_post_meta( $pid, 'section_2_left_image', 501 );
	update_post_meta( $pid, 'section_3_right_image', 502 );
	set_post_thumbnail( $pid, 501 );
}

// Seed a standalone Divi visual builder page (no ACF).
$divi_post = new WP_Post();
$divi_post->ID = 201;
$divi_post->post_type = 'page';
$divi_post->post_title = 'Paver Installation in Orlando, FL';
$divi_post->post_name = 'paver-installation-orlando-fl';
$divi_post->post_content = '[et_pb_section][et_pb_row][et_pb_column][et_pb_image src="https://example.com/wp-content/uploads/img-501.jpg" alt="" _builder_version="4.27"][/et_pb_image][et_pb_text _builder_version="4.27"]<h2>Old Orlando Pavers</h2><p>Old boring copied text for Orlando homeowners.</p>[/et_pb_text][et_pb_blurb title="Best Pavers" image="https://example.com/wp-content/uploads/img-502.jpg"]Great team in Orlando.[/et_pb_blurb][/et_pb_column][/et_pb_row][/et_pb_section]';
$GLOBALS['_posts'][201] = $divi_post;

// Seed an Elementor page (no ACF).
$el_post = new WP_Post();
$el_post->ID = 301;
$el_post->post_type = 'page';
$el_post->post_title = 'Paver Installation in Tampa, FL';
$el_post->post_name = 'paver-installation-tampa-fl';
$GLOBALS['_posts'][301] = $el_post;
update_post_meta( 301, '_elementor_edit_mode', 'builder' );
$el_tree = array(
	array(
		'id' => 'sec1',
		'elType' => 'section',
		'elements' => array(
			array(
				'id' => 'w1',
				'elType' => 'widget',
				'widgetType' => 'heading',
				'settings' => array( 'title' => 'Old Tampa Heading' ),
				'elements' => array(),
			),
			array(
				'id' => 'w2',
				'elType' => 'widget',
				'widgetType' => 'text-editor',
				'settings' => array( 'editor' => '<p>Old Tampa paragraph content with phone 555-000-1111.</p>' ),
				'elements' => array(),
			),
			array(
				'id' => 'w3',
				'elType' => 'widget',
				'widgetType' => 'image',
				'settings' => array( 'image' => array( 'id' => 501, 'url' => 'https://example.com/wp-content/uploads/img-501.jpg' ) ),
				'elements' => array(),
			),
		),
	),
);
update_post_meta( 301, '_elementor_data', wp_slash( json_encode( $el_tree ) ) );

echo "=== Test 1: Analyzer Scan & Duplicate Detection ===\n";
$scan = SEOB_CU_Analyzer::scan_posts( array( 'post_type' => 'areas-we-serve' ) );
echo "Scanned count: " . count( $scan['items'] ) . "\n";
foreach ( $scan['items'] as $it ) {
	echo " - Post #{$it['id']} ({$it['title']}): storage={$it['storage']['primary']}, words={$it['word_count']}, similarity={$it['similarity']}%, shared_imgs={$it['shared_image_cnt']}\n";
}
assert( $scan['items'][0]['similarity'] >= 80, 'Expected city-normalized duplicate pages to be flagged >=80% similar!' );

echo "\n=== Test 2: Storage Detection Divi & Elementor ===\n";
$st_divi = SEOB_CU_Analyzer::detect_storage( 201 );
$st_el   = SEOB_CU_Analyzer::detect_storage( 301 );
echo "Post 201 storage: {$st_divi['primary']}\n";
echo "Post 301 storage: {$st_el['primary']}\n";
assert( 'divi' === $st_divi['primary'] );
assert( 'elementor' === $st_el['primary'] );

echo "\n=== Test 3: ACF Unique Rewrite + Custom Image Pool Swap + Rollback ===\n";
$used = array();
$res1 = SEOB_CU_Transformer::process_post( 101, array(
	'content_mode' => 'unique_full',
	'image_mode'   => 'custom_pool',
	'image_pool_ids' => array( 503, 504, 505, 506, 507, 508 ),
	'image_copies' => 0,
	'optimize_meta' => 1,
), 0, 2, $used );
assert( ! is_wp_error( $res1 ), 'Process 101 failed: ' . ( is_wp_error( $res1 ) ? $res1->get_error_message() : '' ) );
echo "Post 101 Result: {$res1['before']} => {$res1['after']}\n";
$new_sec2 = get_post_meta( 101, 'section_2_description', true );
$new_img2 = get_post_meta( 101, 'section_2_left_image', true );
echo "Post 101 new section_2_description: $new_sec2\n";
echo "Post 101 new section_2_left_image: $new_img2\n";
assert( false !== strpos( $new_sec2, 'Completely fresh unique copy' ) );
assert( (int) $new_img2 >= 503 );

// Rollback test!
$rb1 = SEOB_Backup_Manager::rollback( 101 );
assert( true === $rb1 );
echo "Post 101 rolled back section_2_left_image: " . get_post_meta( 101, 'section_2_left_image', true ) . "\n";
assert( 501 === (int) get_post_meta( 101, 'section_2_left_image', true ) );

echo "\n=== Test 4: Divi Builder Text & Image Update (Preserving Attributes!) ===\n";
$res2 = SEOB_CU_Transformer::process_post( 201, array(
	'content_mode' => 'differentiate',
	'image_mode'   => 'custom_pool',
	'image_pool_ids' => array( 506, 507, 508, 509 ),
	'image_copies' => 0,
	'optimize_meta' => 1,
), 1, 2, $used );
assert( ! is_wp_error( $res2 ) );
$divi_after = get_post( 201 )->post_content;
echo "Divi after: $divi_after\n";
assert( false !== strpos( $divi_after, '_builder_version="4.27"' ), 'Divi attribute corrupted!' );
assert( false !== strpos( $divi_after, 'Unique Divi Heading For Dallas' ), 'Divi text not updated!' );
assert( false === strpos( $divi_after, 'Orlando in Orlando' ), 'Duplicate city phrasing leaked into alt!' );
assert( false !== strpos( $divi_after, 'img-506.jpg' ) || false !== strpos( $divi_after, 'img-507.jpg' ), 'Divi image not swapped!' );

echo "\n=== Test 5: Elementor JSON Update + Find & Replace + Rollback ===\n";
$fr_dry = SEOB_CU_Transformer::find_and_replace( array( 301 ), '555-000-1111', '888-999-2222', array( 'content' ), false, true );
echo "Find & Replace Dry Run hits on Post 301: " . $fr_dry[0]['hits'] . "\n";
assert( 1 === $fr_dry[0]['hits'] );

$fr_apply = SEOB_CU_Transformer::find_and_replace( array( 301 ), '555-000-1111', '888-999-2222', array( 'content' ), false, false );
$el_json_after = json_decode( get_post_meta( 301, '_elementor_data', true ), true );
assert( is_array( $el_json_after ), 'Elementor JSON became invalid!' );
assert( false !== strpos( $el_json_after[0]['elements'][1]['settings']['editor'], '888-999-2222' ), 'Find & Replace failed on Elementor JSON!' );

$res3 = SEOB_CU_Transformer::process_post( 301, array(
	'content_mode' => 'unique_full',
	'image_mode'   => 'custom_pool',
	'image_pool_ids' => array( 509, 510, 505, 504 ),
	'image_copies' => 0,
	'optimize_meta' => 1,
), 0, 1, $used );
assert( ! is_wp_error( $res3 ) );
$el_ai_after = json_decode( get_post_meta( 301, '_elementor_data', true ), true );
assert( is_array( $el_ai_after ) );
echo "Elementor heading after AI: " . $el_ai_after[0]['elements'][0]['settings']['title'] . "\n";
echo "Elementor image ID after swap: " . $el_ai_after[0]['elements'][2]['settings']['image']['id'] . "\n";
assert( 'Unique Rewritten Heading In Local City' === $el_ai_after[0]['elements'][0]['settings']['title'] );
assert( (int) $el_ai_after[0]['elements'][2]['settings']['image']['id'] !== 501 );

// Test Rollback on Elementor restores JSON and original text cleanly!
assert( true === SEOB_Backup_Manager::rollback( 301 ) );
$el_rolled = json_decode( get_post_meta( 301, '_elementor_data', true ), true );
assert( is_array( $el_rolled ), 'Rolled back Elementor JSON is invalid!' );
assert( false !== strpos( $el_rolled[0]['elements'][1]['settings']['editor'], '888-999-2222' ) ); // Snapshot was taken before process_post (after F&R)!

echo "\n=== Test 6: Edge Cases (Location Parsing, URL Meta, Dynamic Divi Binding, Expand Mode) ===\n";
$p401 = new WP_Post();
$p401->ID = 401;
$p401->post_type = 'page';
$p401->post_title = 'Paver Installation - Orlando';
$p401->post_content = '[et_pb_blurb title="Static" image="https://example.com/wp-content/uploads/img-501.jpg" image_alt="@ET-DC@eyJkeW5hbWljIjp0cnVlfQ==@"]Body text here[/et_pb_blurb]';
$GLOBALS['_posts'][401] = $p401;
update_post_meta( 401, 'custom_hero_photo', 'https://example.com/wp-content/uploads/img-502.jpg' );

$p402 = new WP_Post();
$p402->ID = 402;
$p402->post_type = 'page';
$p402->post_title = 'Tampa, FL | Patio Pavers';
$GLOBALS['_posts'][402] = $p402;

assert( 'Orlando' === SEOB_CU_Analyzer::infer_location( 401 ), 'Failed Service - City location detection!' );
assert( 'Tampa, FL' === SEOB_CU_Analyzer::infer_location( 402 ), 'Failed City, ST | Service location detection!' );

$res401 = SEOB_CU_Transformer::process_post( 401, array(
	'content_mode' => 'none',
	'image_mode'   => 'custom_pool',
	'image_pool_ids' => array( 508, 509, 510 ),
	'image_copies' => 0,
	'optimize_meta' => 0,
), 0, 1, $used );
assert( ! is_wp_error( $res401 ) );
$custom_url_after = get_post_meta( 401, 'custom_hero_photo', true );
$divi_401_after   = get_post( 401 )->post_content;
echo "Custom URL meta after swap: $custom_url_after\n";
assert( is_string( $custom_url_after ) && 0 === strpos( $custom_url_after, 'https://' ), 'Non-ACF URL meta should stay a URL!' );
assert( false !== strpos( $divi_401_after, 'image_alt="@ET-DC@eyJkeW5hbWljIjp0cnVlfQ==@"' ), 'Dynamic @ET-DC@ image_alt must not be overwritten!' );

// Verify unique_full on Post 101 leaves unused faq_4 empty, while expand_seo populates it!
assert( '' === get_post_meta( 101, 'faq_4_heading', true ) );
$res_exp = SEOB_CU_Transformer::process_post( 101, array(
	'content_mode' => 'expand_seo',
	'image_mode'   => 'none',
	'optimize_meta' => 1,
), 0, 1, $used );
assert( ! is_wp_error( $res_exp ) );
assert( '' !== get_post_meta( 101, 'faq_4_heading', true ), 'expand_seo mode should populate empty FAQ slots!' );
assert( true === SEOB_Backup_Manager::rollback( 101 ) );

echo "\n=== Test 7: Existing Design Protection, Style Tweaks, Color Swapper & Layout Attributes ===\n";
assert( 'existing' === SEOB_AP_Design::settings()['mode'], 'Fresh install must default to existing design (never force builtin)!' );
assert( 0 === SEOB_AP_Nav::settings()['auto'], 'Fresh install must NOT auto-modify site nav menu!' );

$det_clean = SEOB_CU_Designer::detect_active_design( 'areas-we-serve' );
assert( false === $det_clean['plugin_override'], 'No plugin override should be active on install!' );

// Simulate an older site that had builtin override active, then restore existing design in 1 click!
SEOB_AP_Design::save( array( 'mode' => 'builtin' ) );
$det_over = SEOB_CU_Designer::detect_active_design( 'areas-we-serve' );
assert( true === $det_over['plugin_override'] );
SEOB_AP_Design::keep_existing( true );
assert( 'existing' === SEOB_AP_Design::settings()['mode'] );

// Tweaks disabled by default => empty CSS; enabled => clean sanitized scoped CSS!
$tw_off = SEOB_CU_Designer::tweaks();
assert( '' === SEOB_CU_Designer::build_tweaks_css( $tw_off ) );
$tw_saved = SEOB_CU_Designer::save_tweaks( array(
	'on'            => 1,
	'post_types'    => array( 'areas-we-serve' ),
	'heading_color' => '#1b6d87',
	'btn_bg'        => '#ff5500',
	'btn_radius'    => '12',
	'custom_css'    => "@import url('bad.css'); .custom-box { padding: 10px; } <script>alert(1)</script>",
) );
$tw_css = SEOB_CU_Designer::build_tweaks_css( $tw_saved );
assert( false !== strpos( $tw_css, 'color:#1b6d87 !important' ) );
assert( false !== strpos( $tw_css, 'border-radius:12px !important' ) );
assert( false === strpos( $tw_css, '@import' ) && false === strpos( $tw_css, '<script>' ) );
SEOB_CU_Designer::reset_tweaks();
assert( '' === SEOB_CU_Designer::build_tweaks_css( SEOB_CU_Designer::tweaks() ) );

// Color Swapper + Layout Attributes + Rollback test on Divi & Elementor pages!
$GLOBALS['_posts'][201]->post_content .= '[et_pb_section background_color="#1b6d87"][/et_pb_section]';
$el_cur = json_decode( get_post_meta( 301, '_elementor_data', true ), true );
$el_cur[0]['settings'] = array( 'background_color' => '#1b6d87' );
update_post_meta( 301, '_elementor_data', wp_slash( json_encode( $el_cur ) ) );

$swapped_n = SEOB_CU_Designer::swap_colors( array( 201, 301 ), array( '#1b6d87' => '#0f4c81' ) );
assert( 2 === $swapped_n, 'Expected both Divi and Elementor pages to swap colors!' );
assert( false !== strpos( get_post( 201 )->post_content, '#0f4c81' ) );
$el_swapped = json_decode( get_post_meta( 301, '_elementor_data', true ), true );
assert( is_array( $el_swapped ) && '#0f4c81' === $el_swapped[0]['settings']['background_color'] );

// Layout attributes + rollback verification!
update_post_meta( 201, '_et_pb_page_layout', 'et_right_sidebar' );
$lay_n = SEOB_CU_Designer::apply_layout_attributes( array( 201 ), '', 'et_full_width_page', 'off' );
assert( 1 === $lay_n );
assert( 'et_full_width_page' === get_post_meta( 201, '_et_pb_page_layout', true ) );
assert( true === SEOB_Backup_Manager::rollback( 201 ) );
assert( 'et_right_sidebar' === get_post_meta( 201, '_et_pb_page_layout', true ), 'Rollback must restore Divi page layout!' );

echo "\n=== Test 8: Multi-Step Edits + 1-Click Top Master Restore Everything Back to Original ===\n";
// Reset prior original snapshot markers cleanly first to start a fresh multi-step session on Post 102 & 201.
SEOB_Content_Updater::restore_all_to_original();
assert( 0 === count( SEOB_Backup_Manager::original_snapshot_post_ids() ) );

// Re-seed Divi color marker on Post 201 after restoring pre-test baseline.
$GLOBALS['_posts'][201]->post_content .= '[et_pb_section background_color="#1b6d87"][/et_pb_section]';

$orig_102_desc  = get_post_meta( 102, 'section_2_description', true );
$orig_102_img   = (int) get_post_meta( 102, 'section_2_left_image', true );
$orig_102_thumb = (int) get_post_thumbnail_id( 102 );
$orig_201_body  = get_post( 201 )->post_content;

// Step 1: Content Rewrite + Image Swap on Post 102.
$step1 = SEOB_CU_Transformer::process_post( 102, array(
	'content_mode'   => 'unique_full',
	'image_mode'     => 'custom_pool',
	'image_pool_ids' => array( 506, 507, 508, 509 ),
	'image_copies'   => 0,
	'optimize_meta'  => 1,
), 0, 1, $used );
assert( ! is_wp_error( $step1 ) );

// Step 2: Run Find & Replace on Post 102 (modifies it a SECOND time in the same second!).
$step2 = SEOB_CU_Transformer::find_and_replace( array( 102 ), 'Completely fresh unique copy', 'Second pass modified text', array( 'acf' ), false, false );
assert( ! empty( $step2 ) );
assert( false !== strpos( get_post_meta( 102, 'section_2_description', true ), 'Second pass modified text' ) );

// Step 3: Swap colors on Post 201 + Enable Style Tweaks.
SEOB_CU_Designer::swap_colors( array( 201 ), array( '#1b6d87' => '#990000' ) );
SEOB_CU_Designer::save_tweaks( array( 'on' => 1, 'btn_bg' => '#990000', 'post_types' => array( 'areas-we-serve' ) ) );
assert( 2 === count( SEOB_Backup_Manager::original_snapshot_post_ids() ) );
assert( 1 === (int) SEOB_CU_Designer::tweaks()['on'] );

// Click Top Master Restore Button!
$restored_count = SEOB_Content_Updater::restore_all_to_original();
echo "Master Restore reverted posts/templates: $restored_count\n";
assert( 2 === $restored_count );
assert( $orig_102_desc === get_post_meta( 102, 'section_2_description', true ), 'Post 102 text must revert past Step 2 & Step 1 back to TRUE original!' );
assert( $orig_102_img === (int) get_post_meta( 102, 'section_2_left_image', true ), 'Post 102 ACF image must revert to original!' );
assert( $orig_102_thumb === (int) get_post_thumbnail_id( 102 ), 'Post 102 featured thumbnail must revert to original!' );
assert( $orig_201_body === get_post( 201 )->post_content, 'Post 201 Divi body/colors must revert to original!' );
assert( 0 === (int) SEOB_CU_Designer::tweaks()['on'], 'Style tweaks must be cleared!' );
assert( 0 === count( SEOB_Backup_Manager::original_snapshot_post_ids() ), 'All original markers should be cleared after full restore!' );

echo "\nALL 8 INTEGRATION TESTS PASSED SUCCESSFULLY!\n";
