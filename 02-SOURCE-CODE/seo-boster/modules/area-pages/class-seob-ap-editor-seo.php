<?php
/**
 * Area Pages: give Yoast SEO and Rank Math the page's ACF text on the edit screen.
 *
 * Areas We Serve pages keep everything in ACF fields; both SEO plugins only read the editor
 * content, so they reported "0 words", no links and no keyphrase. The script adds the same
 * headings, text, button links and image alt text the page shows to their analysis.
 *
 * @package SEO_Boster
 */

defined( 'ABSPATH' ) || exit;

class SEOB_AP_Editor_SEO {

	public function hooks() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 99 );
		add_action( 'admin_init', array( __CLASS__, 'fix_existing' ) );
	}

	/**
	 * One time, no AI: pages made before 2.5.3 get a short focus keyphrase (no city,
	 * 4 words at most) and the keyphrase in the opening line. Title, meta description
	 * and slug are never changed. Old values are kept in _seob_pre253.
	 */
	public static function fix_existing() {
		if ( get_option( 'seob_ap_kw_fix_253' ) || wp_doing_ajax() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		update_option( 'seob_ap_kw_fix_253', 1, false );
		$ids = get_posts(
			array(
				'post_type'      => SEOB_AP_Schema::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private' ),
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'meta_key'       => '_seob_ap_keyword',
			)
		);
		foreach ( $ids as $id ) {
			self::fix_page( (int) $id );
		}
	}

	/**
	 * Fix one page.
	 *
	 * @param int $id Post ID.
	 */
	public static function fix_page( $id ) {
		$title = get_the_title( $id );
		$pos   = strripos( $title, ' in ' );
		$loc   = false !== $pos ? trim( substr( $title, $pos + 4 ) ) : '';
		$city  = SEOB_AP_Writer::city( $loc );
		$old   = (string) get_post_meta( $id, '_seob_ap_keyword', true );
		$kw    = SEOB_AP_Writer::short_keyword( $old, $city );
		if ( '' === $kw ) {
			return;
		}
		// Backup of what this fix changes, once.
		if ( ! get_post_meta( $id, '_seob_pre253', true ) ) {
			update_post_meta(
				$id,
				'_seob_pre253',
				array(
					'keyword' => $old,
					'intro'   => (string) get_post_meta( $id, 'section_2_description', true ),
				)
			);
		}

		$intro = (string) get_post_meta( $id, 'section_2_description', true );
		if ( '' !== $intro && false === stripos( wp_strip_all_tags( $intro ), $kw ) ) {
			$lead  = sprintf( 'Looking for %s? ', SEOB_RankMath_Bridge::in_city( strtolower( $kw ), '' !== $loc ? $loc : $city ) );
			$intro = preg_match( '/^\s*<p>/i', $intro )
				? preg_replace( '/^\s*<p>/i', '<p>' . esc_html( $lead ), $intro, 1 )
				: $lead . $intro;
			SEOB_AP_Schema::save_field( $id, 'section_2_description', $intro );
		}

		// Only the focus keyphrase changes. SEO title, meta description and slug stay exactly as they are.
		update_post_meta( $id, '_seob_ap_keyword', $kw );
		update_post_meta( $id, '_yoast_wpseo_focuskw', $kw );
		update_post_meta( $id, 'rank_math_focus_keyword', $kw );
	}

	/**
	 * Field order and kind, the way the page shows them.
	 *
	 * @return array[] name, type (heading|sub|text|link|image), label, alt.
	 */
	public static function layout() {
		$f   = array();
		$add = static function ( $name, $type, $label = '', $alt = '' ) use ( &$f ) {
			$f[] = array( 'name' => $name, 'type' => $type, 'label' => $label, 'alt' => $alt );
		};
		// Section 2 text first: Yoast's "keyphrase in introduction" reads the first paragraph.
		$add( 'section_2_description', 'text' );
		$add( 'section_2_heading', 'heading' );
		$add( 'section_2_left_image', 'image', '', 'section_2_left_image_alt_tag' );
		$add( 'section_2_contact_button', 'link', __( 'Contact us', 'seo-boster' ) );
		$add( 'section_3_heading', 'heading' );
		$add( 'section_3_description', 'text' );
		$add( 'section_3_right_image', 'image', '', 'section_3_right_image_alt_tag' );
		$add( 'section_4_heading', 'heading' );
		$add( 'section_4_description', 'text' );
		$add( 'section_4_right_image', 'image', '', 'section_4_right_image_alt_tag' );
		$add( 'section_4_contact_button', 'link', __( 'Contact us', 'seo-boster' ) );
		$add( 'section_5_main_heading', 'heading' );
		$add( 'section_5_description', 'text' );
		for ( $i = 1; $i <= 6; $i++ ) {
			$add( "section_5_box_{$i}_heading", 'sub' );
			$add( "section_5_box_{$i}_description", 'text' );
		}
		$add( 'section_6_main_heading', 'heading' );
		for ( $i = 1; $i <= 10; $i++ ) {
			$add( "faq_{$i}_heading", 'sub' );
			$add( "faq_{$i}_description", 'text' );
		}
		$add( 'section_7_heading', 'heading' );
		$add( 'section_7_description', 'text' );
		$add( 'section_7_contact_button', 'link', __( 'Contact us', 'seo-boster' ) );
		return $f;
	}

	public function enqueue( $hook ) {
		if ( ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || SEOB_AP_Schema::POST_TYPE !== $screen->post_type ) {
			return;
		}
		if ( ! defined( 'WPSEO_VERSION' ) && ! class_exists( 'RankMath' ) ) {
			return;
		}
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only.
		$saved   = array();
		$images  = array();
		foreach ( self::layout() as $f ) {
			if ( ! $post_id ) {
				break;
			}
			foreach ( array_filter( array( $f['name'], $f['alt'] ) ) as $name ) {
				$v = get_post_meta( $post_id, $name, true );
				if ( 'image' === $f['type'] && $name === $f['name'] ) {
					$url = is_numeric( $v ) ? wp_get_attachment_image_url( (int) $v, 'medium' ) : ( is_string( $v ) ? $v : '' );
					if ( $url ) {
						$images[ $name ] = $url;
					}
				} elseif ( is_string( $v ) && '' !== $v ) {
					$saved[ $name ] = $v;
				}
			}
		}
		// No dependencies on purpose: naming Yoast's scripts as dependencies makes WordPress load
		// both its block and classic editor scripts, and the second copy empties the SEO title and
		// meta description in the Yoast box. The script waits for Yoast or Rank Math itself.
		wp_enqueue_script( 'seob-editor-seo', SEOB_URL . 'assets/js/editor-seo.js', array(), SEOB_VERSION, true );
		wp_localize_script(
			'seob-editor-seo',
			'seobEditorSeo',
			array(
				'fields' => self::layout(),
				'saved'  => $saved,
				'images' => $images,
			)
		);
	}
}
