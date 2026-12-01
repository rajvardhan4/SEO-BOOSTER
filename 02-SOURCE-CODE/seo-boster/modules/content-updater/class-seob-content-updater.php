<?php
/**
 * Existing Pages Content & Image Updater Module.
 *
 * Completely separate standalone module for sites where Area Pages or standard
 * pages ALREADY exist:
 * - Scans existing pages for duplicate template text, thin word count & shared images.
 * - Bulk rewrites & differentiates content per page (ACF, Divi, Elementor, WP Blocks)
 *   so every city/service page on a client site is genuinely unique.
 * - Bulk swaps unique photos across pages (Magnific, Media Library, Pexels, or Custom Pool).
 * - Zero-AI Bulk Find & Replace with dry-run preview across all builders & ACF meta.
 * - Automatic 1-click pre-update Snapshot & Batch Rollback guardrails.
 *
 * @package SEO_Boster
 */

defined( 'ABSPATH' ) || exit;

class SEOB_Content_Updater extends SEOB_Module {

	public function id() {
		return 'content-updater';
	}

	public function name() {
		return __( 'Content & Image Updater', 'seo-boster' );
	}

	public function menu_slug() {
		return 'seob-content-updater';
	}

	public function description() {
		return __( 'Already have Area Pages or site pages? Make content unique on every page, swap different photos, or run Find & Replace in 1 click without breaking design.', 'seo-boster' );
	}

	public function icon() {
		return 'dashicons-update-alt';
	}

	public function stats() {
		global $wpdb;
		$cnt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s", '_seob_cu_updated' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return array(
			__( 'pages refreshed', 'seo-boster' ) => $cnt,
			__( 'mode', 'seo-boster' )            => __( 'Safe Snapshot', 'seo-boster' ),
		);
	}

	public function register() {
		SEOB_CU_Jobs::maybe_upgrade();
		SEOB_CU_Designer::hooks();
		add_action( SEOB_CU_Jobs::CRON_HOOK, array( 'SEOB_CU_Jobs', 'cron' ) );

		if ( is_admin() ) {
			add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
			add_action( 'admin_post_seob_cu_start_job', array( $this, 'handle_start_job' ) );
			add_action( 'admin_post_seob_cu_job_action', array( $this, 'handle_job_action' ) );
			add_action( 'admin_post_seob_cu_rollback_single', array( $this, 'handle_rollback_single' ) );
			add_action( 'admin_post_seob_cu_find_replace', array( $this, 'handle_find_replace' ) );
			add_action( 'admin_post_seob_cu_keep_existing_design', array( $this, 'handle_keep_existing_design' ) );
			add_action( 'admin_post_seob_cu_save_tweaks', array( $this, 'handle_save_tweaks' ) );
			add_action( 'admin_post_seob_cu_swap_colors', array( $this, 'handle_swap_colors' ) );
			add_action( 'admin_post_seob_cu_apply_layout', array( $this, 'handle_apply_layout' ) );
			add_action( 'admin_post_seob_cu_restore_all', array( $this, 'handle_restore_everything' ) );
			add_action( 'admin_post_seob_cu_save_settings', array( $this, 'handle_save_settings' ) );
			add_action( 'wp_ajax_seob_cu_step', array( $this, 'ajax_step' ) );
			add_action( 'wp_ajax_seob_cu_fr_preview', array( $this, 'ajax_fr_preview' ) );
		}
	}

	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, $this->menu_slug() ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'seob-cu-admin', SEOB_URL . 'assets/js/content-updater-admin.js', array( 'jquery' ), SEOB_VERSION, true );
		wp_localize_script(
			'seob-cu-admin',
			'seobCU',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'stepNonce' => wp_create_nonce( 'seob_cu_step' ),
				'frNonce'  => wp_create_nonce( 'seob_cu_fr' ),
				'parallel' => SEOB_CU_Jobs::parallel(),
				'i18n'     => array(
					'pickTitle' => __( 'Select Photos for Page Pool (Hold Ctrl/Shift for multiple)', 'seo-boster' ),
					'pickBtn'   => __( 'Add Selected Photos to Pool', 'seo-boster' ),
					'done'      => __( 'All pages updated cleanly!', 'seo-boster' ),
					'paused'    => __( 'Job paused. Review notes below, then click Resume.', 'seo-boster' ),
					'busy'      => __( 'Working in background...', 'seo-boster' ),
					'needAction' => __( 'Choose a Content Update mode or an Image Update mode before starting.', 'seo-boster' ),
					'needPages'  => __( 'Select at least one page from the table first.', 'seo-boster' ),
					'needPool'   => __( 'Pick at least one photo for your Custom Image Pool first.', 'seo-boster' ),
				),
			)
		);
	}

	/* ==================================================================
	 * Form & AJAX Handlers
	 * ================================================================== */

	public function handle_start_job() {
		SEOB_Security::verify( 'seob_cu_start_job' );

		$post_ids     = isset( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] ) ? array_map( 'absint', wp_unslash( $_POST['post_ids'] ) ) : array();
		$post_ids     = array_values( array_filter( $post_ids ) );
		$content_mode = sanitize_key( SEOB_Security::post_text( 'content_mode' ) );
		$image_mode   = sanitize_key( SEOB_Security::post_text( 'image_mode' ) );

		$valid_c = array( 'none', 'unique_full', 'differentiate', 'expand_seo', 'custom' );
		$valid_i = array( 'none', 'magnific', 'library', 'custom_pool' );
		$content_mode = in_array( $content_mode, $valid_c, true ) ? $content_mode : 'none';
		$image_mode   = in_array( $image_mode, $valid_i, true ) ? $image_mode : 'none';

		if ( empty( $post_ids ) ) {
			SEOB_Security::redirect( $this->admin_url( array( 'seob_msg' => 'no_pages' ) ) );
		}
		if ( 'none' === $content_mode && 'none' === $image_mode ) {
			SEOB_Security::redirect( $this->admin_url( array( 'seob_msg' => 'no_mode' ) ) );
		}
		if ( 'none' !== $content_mode && ! SEOB_AP_AI::has_key() ) {
			SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'settings', 'seob_msg' => 'need_ai_key' ) ) );
		}

		// Collect per-row focus keyword inputs.
		$keywords = array();
		if ( isset( $_POST['kw'] ) && is_array( $_POST['kw'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above, sanitized per entry below.
			foreach ( wp_unslash( $_POST['kw'] ) as $pid => $val ) {
				$pid = absint( $pid );
				if ( $pid > 0 && '' !== trim( (string) $val ) ) {
					$keywords[ $pid ] = sanitize_text_field( (string) $val );
				}
			}
		}

		// Filter permitted post IDs cleanly.
		$allowed_ids = array();
		foreach ( $post_ids as $pid ) {
			if ( current_user_can( 'edit_post', $pid ) ) {
				$allowed_ids[] = $pid;
			}
		}
		if ( empty( $allowed_ids ) ) {
			SEOB_Security::redirect( $this->admin_url( array( 'seob_msg' => 'no_pages' ) ) );
		}

		$pool_ids = array();
		$raw_pool = SEOB_Security::post_text( 'image_pool_ids' );
		if ( '' !== $raw_pool ) {
			$pool_ids = array_values( array_filter( array_map( 'absint', explode( ',', $raw_pool ) ) ) );
		}

		if ( 'custom_pool' === $image_mode && empty( $pool_ids ) ) {
			SEOB_Security::redirect( $this->admin_url( array( 'seob_msg' => 'no_pool' ) ) );
		}

		$settings = array(
			'content_mode'     => $content_mode,
			'custom_prompt'    => SEOB_Security::post_textarea( 'custom_prompt' ),
			'optimize_meta'    => '1' === SEOB_Security::post_text( 'optimize_meta' ) ? 1 : 0,
			'image_mode'       => $image_mode,
			'image_pool_ids'   => $pool_ids,
			'image_copies'     => '1' === SEOB_Security::post_text( 'image_copies' ) ? 1 : 0,
			'swap_backgrounds' => '1' === SEOB_Security::post_text( 'swap_backgrounds' ) ? 1 : 0,
			'use_pexels'       => '1' === SEOB_Security::post_text( 'use_pexels' ) ? 1 : 0,
			'keywords'         => $keywords,
		);

		$parts = array();
		if ( 'none' !== $content_mode ) {
			$parts[] = 'Rewrite (' . $content_mode . ')';
		}
		if ( 'none' !== $image_mode ) {
			$parts[] = 'Images (' . $image_mode . ')';
		}
		$job_name = implode( ' + ', $parts ) . ' - ' . count( $allowed_ids ) . ' pages';

		$job_id = SEOB_CU_Jobs::create( $job_name, $allowed_ids, $settings );

		SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'jobs', 'job' => $job_id ) ) );
	}

	public function ajax_step() {
		check_ajax_referer( 'seob_cu_step', 'nonce' );
		if ( ! SEOB_Security::can_use() ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$job_id = isset( $_POST['job'] ) ? absint( $_POST['job'] ) : 0;
		if ( ! $job_id ) {
			wp_send_json_error( array( 'message' => 'missing' ) );
		}
		wp_send_json_success( SEOB_CU_Jobs::step( $job_id ) );
	}

	public function handle_job_action() {
		SEOB_Security::verify( 'seob_cu_job_action' );
		$job_id = absint( SEOB_Security::post_text( 'job' ) );
		$do     = sanitize_key( SEOB_Security::post_text( 'do' ) );

		if ( ! $job_id ) {
			SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'jobs' ) ) );
		}

		$msg = '';
		$n   = 0;

		if ( 'pause' === $do ) {
			SEOB_CU_Jobs::set_job_status( $job_id, 'paused' );
			$msg = 'job_pause';
		} elseif ( 'resume' === $do ) {
			SEOB_CU_Jobs::set_job_status( $job_id, 'running' );
			SEOB_CU_Jobs::schedule();
			$msg = 'job_resume';
		} elseif ( 'retry' === $do ) {
			SEOB_CU_Jobs::retry_failed( $job_id );
			$msg = 'job_retry';
		} elseif ( 'rollback_all' === $do ) {
			$n   = SEOB_CU_Jobs::rollback_job( $job_id );
			$msg = 'job_rollback';
		}

		SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'jobs', 'job' => $job_id, 'seob_msg' => $msg, 'n' => $n ) ) );
	}

	public function handle_rollback_single() {
		SEOB_Security::verify( 'seob_cu_rollback' );
		$post_id   = absint( SEOB_Security::post_text( 'post_id' ) );
		$back_tab  = sanitize_key( SEOB_Security::post_text( 'back_tab' ) );
		$back_tab  = in_array( $back_tab, array( 'scan', 'jobs' ), true ) ? $back_tab : 'scan';
		$job_id    = absint( SEOB_Security::post_text( 'job' ) );

		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			SEOB_Security::redirect( $this->admin_url( array( 'tab' => $back_tab, 'seob_msg' => 'forbidden' ) ) );
		}

		$res = SEOB_Backup_Manager::rollback( $post_id );
		if ( is_wp_error( $res ) ) {
			set_transient( 'seob_cu_err_' . get_current_user_id(), $res->get_error_message(), 60 );
			SEOB_Security::redirect( $this->admin_url( array( 'tab' => $back_tab, 'seob_msg' => 'error' ) ) );
		}
		SEOB_Backup_Manager::maybe_clear_original_after_single_rollback( $post_id );
		delete_post_meta( $post_id, '_seob_cu_updated' );

		$args = array( 'tab' => $back_tab, 'seob_msg' => 'rolled_back' );
		if ( $job_id ) {
			$args['job'] = $job_id;
		}
		SEOB_Security::redirect( $this->admin_url( $args ) );
	}

	public function ajax_fr_preview() {
		check_ajax_referer( 'seob_cu_fr', 'nonce' );
		if ( ! SEOB_Security::can_use() ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}

		$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : 'page';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- preserve exact search characters cleanly.
		$find      = isset( $_POST['find'] ) ? (string) wp_unslash( $_POST['find'] ) : '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$replace   = isset( $_POST['replace'] ) ? (string) wp_unslash( $_POST['replace'] ) : '';
		$scopes    = isset( $_POST['scopes'] ) && is_array( $_POST['scopes'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['scopes'] ) ) : array( 'acf', 'content' );
		$case      = ! empty( $_POST['case_sensitive'] );

		if ( '' === $find ) {
			wp_send_json_error( array( 'message' => __( 'Enter text to search for.', 'seo-boster' ) ) );
		}

		$post_ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 250,
				'fields'         => 'ids',
			)
		);

		$matches = SEOB_CU_Transformer::find_and_replace( $post_ids, $find, $replace, $scopes, $case, true );
		wp_send_json_success( array( 'matches' => $matches, 'scanned' => count( $post_ids ) ) );
	}

	public function handle_find_replace() {
		SEOB_Security::verify( 'seob_cu_find_replace' );

		$post_type = sanitize_key( SEOB_Security::post_text( 'fr_post_type' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above.
		$find      = isset( $_POST['fr_find'] ) ? (string) wp_unslash( $_POST['fr_find'] ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$replace   = isset( $_POST['fr_replace'] ) ? (string) wp_unslash( $_POST['fr_replace'] ) : '';
		$scopes    = isset( $_POST['fr_scopes'] ) && is_array( $_POST['fr_scopes'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['fr_scopes'] ) ) : array( 'acf', 'content' );
		$case      = '1' === SEOB_Security::post_text( 'fr_case' );

		if ( '' === $find ) {
			SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'replace', 'seob_msg' => 'fr_empty' ) ) );
		}

		$post_ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 250,
				'fields'         => 'ids',
			)
		);

		$results = SEOB_CU_Transformer::find_and_replace( $post_ids, $find, $replace, $scopes, $case, false );
		$hits    = 0;
		foreach ( $results as $r ) {
			$hits += (int) $r['hits'];
		}
		set_transient( 'seob_cu_fr_report_' . get_current_user_id(), $results, 300 );

		SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'replace', 'seob_msg' => 'fr_done', 'n' => count( $results ), 'hits' => $hits ) ) );
	}

	public function handle_save_settings() {
		SEOB_Security::verify( 'seob_cu_save_settings' );

		if ( '1' === SEOB_Security::post_text( 'test_ai' ) ) {
			$r = SEOB_AP_AI::test();
			if ( is_wp_error( $r ) ) {
				set_transient( 'seob_cu_err_' . get_current_user_id(), $r->get_error_message(), 60 );
				SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'settings', 'seob_msg' => 'ai_fail' ) ) );
			}
			SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'settings', 'seob_msg' => 'ai_ok' ) ) );
		}

		// Save AI provider settings directly to shared encrypted storage so this module works 100% standalone.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above.
		$key = isset( $_POST['api_key'] ) ? trim( preg_replace( '/[^\x21-\x7E]/', '', (string) wp_unslash( $_POST['api_key'] ) ) ) : '';
		SEOB_AP_AI::save(
			sanitize_key( SEOB_Security::post_text( 'provider' ) ),
			SEOB_Security::post_text( 'model' ),
			substr( $key, 0, 500 ),
			sanitize_key( SEOB_Security::post_text( 'speed' ) ),
			SEOB_Security::post_text( 'base_url' )
		);

		$source = sanitize_key( SEOB_Security::post_text( 'image_source' ) );
		SEOB_AP_Images::save_source( $source );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$mg_key = isset( $_POST['magnific_key'] ) ? trim( preg_replace( '/[^\x21-\x7E]/', '', (string) wp_unslash( $_POST['magnific_key'] ) ) ) : '';
		if ( '' !== $mg_key ) {
			SEOB_AP_Images::save_magnific_key( substr( $mg_key, 0, 300 ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$px_key = isset( $_POST['pexels_key'] ) ? trim( preg_replace( '/[^\x21-\x7E]/', '', (string) wp_unslash( $_POST['pexels_key'] ) ) ) : '';
		if ( '' !== $px_key ) {
			SEOB_AP_Images::save_pexels_key( substr( $px_key, 0, 300 ) );
		}

		SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'settings', 'seob_msg' => 'settings_saved' ) ) );
	}

	public function handle_keep_existing_design() {
		SEOB_Security::verify( 'seob_cu_keep_existing' );
		$disable_tpls = '1' === SEOB_Security::post_text( 'disable_plugin_templates' );
		$back_tab     = 'design' === sanitize_key( SEOB_Security::post_text( 'back_tab' ) ) ? 'design' : 'scan';
		if ( class_exists( 'SEOB_AP_Design' ) ) {
			SEOB_AP_Design::keep_existing( $disable_tpls );
		}
		SEOB_Security::redirect( $this->admin_url( array( 'tab' => $back_tab, 'seob_msg' => 'design_restored' ) ) );
	}

	public function handle_save_tweaks() {
		SEOB_Security::verify( 'seob_cu_save_tweaks' );
		if ( '1' === SEOB_Security::post_text( 'reset_tweaks' ) ) {
			SEOB_CU_Designer::reset_tweaks();
			SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'design', 'seob_msg' => 'tweaks_reset' ) ) );
		}

		$post_types = isset( $_POST['tweak_post_types'] ) && is_array( $_POST['tweak_post_types'] )
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			? array_map( 'sanitize_key', wp_unslash( $_POST['tweak_post_types'] ) )
			: array();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- CSS sanitized cleanly in save_tweaks().
		$custom_css = isset( $_POST['custom_css'] ) ? (string) wp_unslash( $_POST['custom_css'] ) : '';

		SEOB_CU_Designer::save_tweaks(
			array(
				'on'               => '1' === SEOB_Security::post_text( 'tweaks_on' ) ? 1 : 0,
				'post_types'       => $post_types,
				'post_ids'         => SEOB_Security::post_text( 'tweak_post_ids' ),
				'heading_color'    => SEOB_Security::post_text( 'heading_color' ),
				'text_color'       => SEOB_Security::post_text( 'text_color' ),
				'link_color'       => SEOB_Security::post_text( 'link_color' ),
				'btn_bg'           => SEOB_Security::post_text( 'btn_bg' ),
				'btn_text'         => SEOB_Security::post_text( 'btn_text' ),
				'btn_hover_bg'     => SEOB_Security::post_text( 'btn_hover_bg' ),
				'h1_size'          => SEOB_Security::post_text( 'h1_size' ),
				'h2_size'          => SEOB_Security::post_text( 'h2_size' ),
				'body_size'        => SEOB_Security::post_text( 'body_size' ),
				'body_line_height' => SEOB_Security::post_text( 'body_line_height' ),
				'container_width'  => SEOB_Security::post_text( 'container_width' ),
				'section_padding'  => SEOB_Security::post_text( 'section_padding' ),
				'btn_radius'       => SEOB_Security::post_text( 'btn_radius' ),
				'img_radius'       => SEOB_Security::post_text( 'img_radius' ),
				'hide_title'       => '1' === SEOB_Security::post_text( 'hide_title' ) ? 1 : 0,
				'custom_css'       => $custom_css,
			)
		);

		SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'design', 'seob_msg' => 'tweaks_saved' ) ) );
	}

	public function handle_swap_colors() {
		SEOB_Security::verify( 'seob_cu_swap_colors' );
		$post_type  = sanitize_key( SEOB_Security::post_text( 'color_post_type' ) );
		$include_tb = '1' === SEOB_Security::post_text( 'include_tb' );
		$old        = SEOB_Security::post_text_array( 'color_old' );
		$new        = SEOB_Security::post_text_array( 'color_new' );
		$map        = array();
		foreach ( $old as $i => $o ) {
			$o = sanitize_hex_color( $o );
			$n = isset( $new[ $i ] ) ? sanitize_hex_color( $new[ $i ] ) : '';
			if ( $o && $n && strtolower( $o ) !== strtolower( $n ) ) {
				$map[ $o ] = $n;
			}
		}

		$post_ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 250,
				'fields'         => 'ids',
			)
		);

		$n = SEOB_CU_Designer::swap_colors( $post_ids, $map, $include_tb, $post_type );
		SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'design', 'cu_pt' => $post_type, 'seob_msg' => 'colors_swapped', 'n' => $n ) ) );
	}

	public function handle_apply_layout() {
		SEOB_Security::verify( 'seob_cu_apply_layout' );
		$post_type       = sanitize_key( SEOB_Security::post_text( 'layout_post_type' ) );
		$wp_template     = sanitize_text_field( SEOB_Security::post_text( 'wp_template' ) );
		$divi_layout     = sanitize_key( SEOB_Security::post_text( 'divi_layout' ) );
		$divi_show_title = sanitize_key( SEOB_Security::post_text( 'divi_show_title' ) );

		$post_ids = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => 250,
				'fields'         => 'ids',
			)
		);

		$n = SEOB_CU_Designer::apply_layout_attributes( $post_ids, $wp_template, $divi_layout, $divi_show_title );
		SEOB_Security::redirect( $this->admin_url( array( 'tab' => 'design', 'cu_pt' => $post_type, 'seob_msg' => 'layout_applied', 'n' => $n ) ) );
	}

	/**
	 * Restore EVERY page, template, image, color, SEO meta, and style tweak touched by
	 * Content & Image Updater back to its exact pristine original state.
	 *
	 * @return int Count of pages/templates restored.
	 */
	public static function restore_all_to_original() {
		if ( class_exists( 'SEOB_CU_Jobs' ) ) {
			SEOB_CU_Jobs::mark_all_rolled_back();
		}
		$restored = SEOB_Backup_Manager::restore_all_originals();
		if ( class_exists( 'SEOB_CU_Designer' ) ) {
			SEOB_CU_Designer::reset_tweaks();
		}
		if ( class_exists( 'SEOB_AP_Design' ) ) {
			SEOB_AP_Design::keep_existing( false );
		}
		if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'remove_static_resources' ) ) {
			ET_Core_PageResource::remove_static_resources( 'all', 'all' );
		}
		return (int) $restored;
	}

	public function handle_restore_everything() {
		SEOB_Security::verify( 'seob_cu_restore_all' );
		$back_tab = sanitize_key( SEOB_Security::post_text( 'back_tab' ) );
		$back_tab = in_array( $back_tab, array( 'scan', 'replace', 'design', 'jobs', 'settings' ), true ) ? $back_tab : 'scan';
		$n        = self::restore_all_to_original();
		SEOB_Security::redirect( $this->admin_url( array( 'tab' => $back_tab, 'seob_msg' => 'restored_all', 'n' => $n ) ) );
	}

	/* ==================================================================
	 * UI Rendering
	 * ================================================================== */

	public function render_page() {
		if ( ! SEOB_Security::can_use() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seo-boster' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'scan';
		$tabs = array(
			'scan'     => __( '1. Scan & Update Existing Pages', 'seo-boster' ),
			'replace'  => __( '2. Bulk Find & Replace (No AI)', 'seo-boster' ),
			'design'   => __( '3. Design & Style (Keep Existing)', 'seo-boster' ),
			'jobs'     => __( '4. Batch Progress & Rollback', 'seo-boster' ),
			'settings' => __( '5. AI & Image Keys', 'seo-boster' ),
		);
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'scan';

		SEOB_Admin::page_start( $this->name(), $this->description(), $tabs, $tab, $this->admin_url() );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$n    = isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$hits = isset( $_GET['hits'] ) ? absint( $_GET['hits'] ) : 0;
		$err  = (string) get_transient( 'seob_cu_err_' . get_current_user_id() );

		SEOB_Admin::notice_from_query(
			array(
				'no_pages'        => array( 'error', __( 'Please select at least one existing page to update.', 'seo-boster' ) ),
				'no_mode'         => array( 'error', __( 'Please select a Content Rewrite mode or an Image Update mode.', 'seo-boster' ) ),
				'no_pool'         => array( 'error', __( 'Please select at least one photo for the Custom Image Pool.', 'seo-boster' ) ),
				'need_ai_key'     => array( 'warning', __( 'To rewrite text with AI, please save your AI API key below first (or choose Images Only mode).', 'seo-boster' ) ),
				'rolled_back'     => array( 'success', __( 'Page restored cleanly from backup snapshot!', 'seo-boster' ) ),
				'job_pause'       => array( 'success', __( 'Batch job paused.', 'seo-boster' ) ),
				'job_resume'      => array( 'success', __( 'Batch job resumed.', 'seo-boster' ) ),
				'job_retry'       => array( 'success', __( 'Failed pages queued for retry.', 'seo-boster' ) ),
				/* translators: %d count */
				'job_rollback'    => array( 'success', sprintf( __( 'Restored %d pages cleanly to their exact state before this job!', 'seo-boster' ), $n ) ),
				'fr_empty'        => array( 'error', __( 'Enter text in "Find" field before replacing.', 'seo-boster' ) ),
				/* translators: 1: hits, 2: pages */
				'fr_done'         => array( 'success', sprintf( __( 'Applied %1$d replacements across %2$d pages! Safety snapshots were created for every modified page.', 'seo-boster' ), $hits, $n ) ),
				'design_restored' => array( 'success', __( 'Site design preserved! Plugin template override has been disabled so your existing design renders untouched.', 'seo-boster' ) ),
				'tweaks_saved'    => array( 'success', __( 'Style tweaks saved! Your existing site design stays intact with your custom adjustments applied on top.', 'seo-boster' ) ),
				'tweaks_reset'    => array( 'success', __( 'All style tweaks cleared. Pages now render 100% pure site design.', 'seo-boster' ) ),
				/* translators: %d count */
				'colors_swapped'  => array( 'success', sprintf( __( 'Swapped brand colors across %d pages/templates (snapshots saved for rollback).', 'seo-boster' ), $n ) ),
				/* translators: %d count */
				'layout_applied'  => array( 'success', sprintf( __( 'Updated page template / Divi layout settings on %d pages (snapshots saved for rollback).', 'seo-boster' ), $n ) ),
				/* translators: %d count */
				'restored_all'    => array( 'success', sprintf( __( 'Everything restored back to original! %d modified pages/templates, images, colors, SEO meta, and style tweaks are now exactly as they were before.', 'seo-boster' ), $n ) ),
				'settings_saved'  => array( 'success', __( 'AI & Image settings saved.', 'seo-boster' ) ),
				/* translators: 1: provider, 2: model */
				'ai_ok'           => array( 'success', sprintf( __( 'AI Connected! %1$s (%2$s) is ready.', 'seo-boster' ), SEOB_AP_AI::info()['name'], SEOB_AP_AI::model() ) ),
				/* translators: %s error */
				'ai_fail'         => array( 'error', sprintf( __( 'AI connection failed: %s', 'seo-boster' ), $err ) ),
				'error'           => array( 'error', $err ? $err : __( 'Action failed.', 'seo-boster' ) ),
			)
		);

		$orig_count = count( SEOB_Backup_Manager::original_snapshot_post_ids() );
		$tweaks_on  = ! empty( SEOB_CU_Designer::tweaks()['on'] );
		$has_edits  = ( $orig_count > 0 || $tweaks_on );
		?>
		<!-- Top 1-Click Master Restore Bar (Always visible across all tabs) -->
		<div class="seob-card" style="padding: 13px 18px; margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; border-left: 4px solid <?php echo $has_edits ? '#c92a2a' : '#2f9e44'; ?>; background: <?php echo $has_edits ? '#fff8f8' : '#ffffff'; ?>;">
			<div>
				<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
					<span class="dashicons <?php echo $has_edits ? 'dashicons-backup' : 'dashicons-shield-alt'; ?>" style="color: <?php echo $has_edits ? '#c92a2a' : '#2f9e44'; ?>;"></span>
					<strong>
						<?php
						if ( $has_edits ) {
							echo esc_html( sprintf( __( '1-Click Master Undo Available (%d pages/templates backed up)', 'seo-boster' ), $orig_count ) );
						} else {
							esc_html_e( 'Auto-Backup Protection Active (Original State Saved Before Any Edit)', 'seo-boster' );
						}
						?>
					</strong>
					<?php if ( $tweaks_on ) : ?>
						<span class="seob-badge seob-badge-low"><?php esc_html_e( 'Style Tweaks Active', 'seo-boster' ); ?></span>
					<?php endif; ?>
				</div>
				<p class="seob-help" style="margin: 3px 0 0 28px;">
					<?php esc_html_e( 'If any issue happens or you want to revert everything, click the button on the right to restore all content, images, colors, templates, SEO meta & style tweaks back to how they were before.', 'seo-boster' ); ?>
				</p>
			</div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin: 0;">
				<?php SEOB_Security::field( 'seob_cu_restore_all' ); ?>
				<input type="hidden" name="action" value="seob_cu_restore_all" />
				<input type="hidden" name="back_tab" value="<?php echo esc_attr( $tab ); ?>" />
				<?php if ( $has_edits ) : ?>
					<button type="submit" class="seob-btn seob-btn-ghost seob-danger" style="border-color: #c92a2a; font-weight: 700;" onclick="return confirm('<?php esc_attr_e( 'Restore ALL content, images, colors, templates, SEO meta, and style tweaks back to their exact original state before any update?', 'seo-boster' ); ?>');">
						<span class="dashicons dashicons-undo"></span> <?php esc_html_e( 'Restore Everything Back to Original', 'seo-boster' ); ?>
					</button>
				<?php else : ?>
					<button type="button" class="seob-btn seob-btn-ghost" disabled style="opacity: 0.65; cursor: default;">
						<span class="dashicons dashicons-yes"></span> <?php esc_html_e( 'Everything Original (0 Changes)', 'seo-boster' ); ?>
					</button>
				<?php endif; ?>
			</form>
		</div>
		<?php

		switch ( $tab ) {
			case 'replace':
				$this->screen_find_replace();
				break;
			case 'design':
				$this->screen_design();
				break;
			case 'jobs':
				$this->screen_jobs();
				break;
			case 'settings':
				$this->screen_settings();
				break;
			default:
				$this->screen_scan();
		}

		SEOB_Admin::page_end();
	}

	private function screen_scan() {
		$post_types  = SEOB_CU_Analyzer::public_post_types();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter navigation.
		$cur_pt      = isset( $_GET['cu_pt'] ) && isset( $post_types[ sanitize_key( wp_unslash( $_GET['cu_pt'] ) ) ] ) ? sanitize_key( wp_unslash( $_GET['cu_pt'] ) ) : SEOB_CU_Analyzer::default_post_type();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cur_status  = isset( $_GET['cu_status'] ) ? sanitize_key( wp_unslash( $_GET['cu_status'] ) ) : 'any';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cur_loc     = isset( $_GET['cu_loc'] ) ? sanitize_key( wp_unslash( $_GET['cu_loc'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cur_search  = isset( $_GET['cu_s'] ) ? sanitize_text_field( wp_unslash( $_GET['cu_s'] ) ) : '';

		$scan  = SEOB_CU_Analyzer::scan_posts(
			array(
				'post_type'     => $cur_pt,
				'post_status'   => $cur_status,
				'location_term' => $cur_loc,
				'search'        => $cur_search,
			)
		);
		$items = $scan['items'];
		$stats = $scan['stats'];
		$has_ai = SEOB_AP_AI::has_key();

		$loc_tax   = class_exists( 'SEOB_AP_Schema' ) ? SEOB_AP_Schema::TAXONOMY : 'location';
		$loc_terms = taxonomy_exists( $loc_tax ) ? get_terms( array( 'taxonomy' => $loc_tax, 'hide_empty' => true ) ) : array();
		$design    = SEOB_CU_Designer::detect_active_design( $cur_pt );
		?>

		<!-- Active Design Guard Banner -->
		<div class="seob-card" style="padding: 14px 18px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; border-left: 4px solid <?php echo $design['plugin_override'] ? '#e67700' : '#2f9e44'; ?>;">
			<div>
				<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
					<span class="dashicons <?php echo $design['plugin_override'] ? 'dashicons-warning' : 'dashicons-yes-alt'; ?>" style="color: <?php echo $design['plugin_override'] ? '#e67700' : '#2f9e44'; ?>;"></span>
					<strong><?php echo esc_html( $design['label'] ); ?></strong>
					<span class="seob-badge <?php echo $design['plugin_override'] ? 'seob-badge-low' : 'seob-badge-high'; ?>">
						<?php echo $design['plugin_override'] ? esc_html__( 'Plugin Override On', 'seo-boster' ) : esc_html__( 'Existing Site Design Preserved', 'seo-boster' ); ?>
					</span>
				</div>
				<p class="seob-help" style="margin: 4px 0 0 28px;"><?php echo esc_html( $design['detail'] ); ?></p>
			</div>
			<div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
				<?php if ( $design['plugin_override'] ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin: 0;">
						<?php SEOB_Security::field( 'seob_cu_keep_existing' ); ?>
						<input type="hidden" name="action" value="seob_cu_keep_existing_design" />
						<input type="hidden" name="disable_plugin_templates" value="1" />
						<input type="hidden" name="back_tab" value="scan" />
						<button type="submit" class="seob-btn seob-btn-primary seob-btn-sm"><?php esc_html_e( 'Keep Site\'s Original Design (Turn Off Override)', 'seo-boster' ); ?></button>
					</form>
				<?php endif; ?>
				<a href="<?php echo esc_url( $this->admin_url( array( 'tab' => 'design', 'cu_pt' => $cur_pt ) ) ); ?>" class="seob-btn seob-btn-ghost seob-btn-sm">
					<span class="dashicons dashicons-admin-appearance"></span> <?php esc_html_e( 'Change / Tweak Design', 'seo-boster' ); ?>
				</a>
				<a href="<?php echo esc_url( $design['edit_url'] ); ?>" target="_blank" class="seob-btn seob-btn-ghost seob-btn-sm">
					<span class="dashicons dashicons-edit"></span> <?php echo esc_html( $design['edit_label'] ); ?>
				</a>
			</div>
		</div>

		<!-- KPI Summary Bar -->
		<div class="seob-stats seob-stats-small">
			<div class="seob-stat">
				<span class="seob-stat-num"><?php echo (int) $stats['total']; ?></span>
				<span class="seob-stat-label"><?php esc_html_e( 'Existing pages scanned', 'seo-boster' ); ?></span>
			</div>
			<div class="seob-stat <?php echo $stats['duplicate_pages'] > 0 ? 'seob-stat-none' : 'seob-stat-high'; ?>">
				<span class="seob-stat-num"><?php echo (int) $stats['duplicate_pages']; ?></span>
				<span class="seob-stat-label"><?php esc_html_e( 'Duplicate content risk (>=35%)', 'seo-boster' ); ?></span>
			</div>
			<div class="seob-stat <?php echo $stats['shared_image_pages'] > 0 ? 'seob-stat-low' : 'seob-stat-high'; ?>">
				<span class="seob-stat-num"><?php echo (int) $stats['shared_image_pages']; ?></span>
				<span class="seob-stat-label"><?php esc_html_e( 'Shared or missing images', 'seo-boster' ); ?></span>
			</div>
			<div class="seob-stat <?php echo $has_ai ? 'seob-stat-high' : 'seob-stat-medium'; ?>">
				<span class="seob-stat-num" style="font-size: 16px; line-height: 24px;">
					<?php echo $has_ai ? esc_html( SEOB_AP_AI::info()['name'] ) : esc_html__( 'Images Only', 'seo-boster' ); ?>
				</span>
				<span class="seob-stat-label">
					<?php if ( $has_ai ) : ?>
						<?php esc_html_e( 'AI Ready for Unique Rewrite', 'seo-boster' ); ?>
					<?php else : ?>
						<a href="<?php echo esc_url( $this->admin_url( array( 'tab' => 'settings' ) ) ); ?>"><?php esc_html_e( 'Add AI Key for text rewrite', 'seo-boster' ); ?></a>
					<?php endif; ?>
				</span>
			</div>
		</div>

		<!-- Filter Existing Pages -->
		<div class="seob-card" style="padding: 16px 20px;">
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end;">
				<input type="hidden" name="page" value="<?php echo esc_attr( $this->menu_slug() ); ?>" />
				<input type="hidden" name="tab" value="scan" />
				<div>
					<label class="seob-label" for="cu-pt"><?php esc_html_e( 'Post Type', 'seo-boster' ); ?></label>
					<select id="cu-pt" name="cu_pt" class="seob-select" style="min-width: 210px;">
						<?php foreach ( $post_types as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $cur_pt, $slug ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div>
					<label class="seob-label" for="cu-status"><?php esc_html_e( 'Status', 'seo-boster' ); ?></label>
					<select id="cu-status" name="cu_status" class="seob-select" style="min-width: 120px;">
						<option value="any" <?php selected( $cur_status, 'any' ); ?>><?php esc_html_e( 'All', 'seo-boster' ); ?></option>
						<option value="publish" <?php selected( $cur_status, 'publish' ); ?>><?php esc_html_e( 'Published', 'seo-boster' ); ?></option>
						<option value="draft" <?php selected( $cur_status, 'draft' ); ?>><?php esc_html_e( 'Drafts', 'seo-boster' ); ?></option>
					</select>
				</div>
				<?php if ( ! empty( $loc_terms ) && ! is_wp_error( $loc_terms ) ) : ?>
					<div>
						<label class="seob-label" for="cu-loc"><?php esc_html_e( 'Location Filter', 'seo-boster' ); ?></label>
						<select id="cu-loc" name="cu_loc" class="seob-select" style="min-width: 160px;">
							<option value=""><?php esc_html_e( 'All Locations', 'seo-boster' ); ?></option>
							<?php foreach ( $loc_terms as $term ) : ?>
								<option value="<?php echo esc_attr( $term->slug ); ?>" <?php selected( $cur_loc, $term->slug ); ?>><?php echo esc_html( $term->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>
				<div style="flex: 1; min-width: 180px;">
					<label class="seob-label" for="cu-s"><?php esc_html_e( 'Search Title / City', 'seo-boster' ); ?></label>
					<input id="cu-s" type="search" name="cu_s" class="seob-input" value="<?php echo esc_attr( $cur_search ); ?>" placeholder="<?php esc_attr_e( 'e.g. Dallas, Plumbing...', 'seo-boster' ); ?>" />
				</div>
				<button type="submit" class="seob-btn seob-btn-primary"><span class="dashicons dashicons-search"></span> <?php esc_html_e( 'Scan Pages', 'seo-boster' ); ?></button>
			</form>
		</div>

		<!-- Main Selection & Bulk Action Form -->
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="seob-cu-main-form">
			<?php SEOB_Security::field( 'seob_cu_start_job' ); ?>
			<input type="hidden" name="action" value="seob_cu_start_job" />

			<div class="seob-card seob-card-flush" style="margin-bottom: 18px;">
				<div class="seob-table-head" style="flex-wrap: wrap;">
					<div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
						<strong style="margin-right: 4px;"><?php esc_html_e( 'Quick Select:', 'seo-boster' ); ?></strong>
						<button type="button" class="seob-btn seob-btn-ghost seob-btn-sm" id="seob-cu-sel-all"><?php esc_html_e( 'All', 'seo-boster' ); ?></button>
						<button type="button" class="seob-btn seob-btn-ghost seob-btn-sm" id="seob-cu-sel-none"><?php esc_html_e( 'None', 'seo-boster' ); ?></button>
						<button type="button" class="seob-btn seob-btn-ghost seob-btn-sm" id="seob-cu-sel-dups"><?php esc_html_e( 'Duplicate Text (>=35%)', 'seo-boster' ); ?></button>
						<button type="button" class="seob-btn seob-btn-ghost seob-btn-sm" id="seob-cu-sel-imgs"><?php esc_html_e( 'Shared / No Photos', 'seo-boster' ); ?></button>
						<button type="button" class="seob-btn seob-btn-ghost seob-btn-sm" id="seob-cu-sel-thin"><?php esc_html_e( 'Thin (<450 words)', 'seo-boster' ); ?></button>
						<span class="seob-pill" id="seob-cu-selected-count">0 selected</span>
					</div>
					<input type="search" class="seob-input seob-filter" placeholder="<?php esc_attr_e( 'Filter visible rows...', 'seo-boster' ); ?>" data-seob-filter="#seob-cu-table" />
				</div>

				<table class="seob-table" id="seob-cu-table">
					<thead>
						<tr>
							<th style="width: 34px;"><input type="checkbox" id="seob-cu-check-all" /></th>
							<th><?php esc_html_e( 'Page / Detected Context', 'seo-boster' ); ?></th>
							<th style="width: 115px;"><?php esc_html_e( 'Storage', 'seo-boster' ); ?></th>
							<th style="width: 155px;"><?php esc_html_e( 'Words & Duplication', 'seo-boster' ); ?></th>
							<th style="width: 185px;"><?php esc_html_e( 'Current Images', 'seo-boster' ); ?></th>
							<th style="width: 210px;"><?php esc_html_e( 'Target Focus Keyword', 'seo-boster' ); ?></th>
							<th style="width: 105px; text-align: right;"><?php esc_html_e( 'Safety', 'seo-boster' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $items ) ) : ?>
							<tr><td colspan="7" class="seob-empty"><?php esc_html_e( 'No pages found for this post type / filter.', 'seo-boster' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $items as $it ) : ?>
								<?php
								$sim         = (int) $it['similarity'];
								$sim_class   = $sim >= 60 ? 'none' : ( $sim >= 35 ? 'low' : 'high' );
								$sim_label   = $sim >= 35 ? sprintf( __( '%d%% Similar', 'seo-boster' ), $sim ) : __( 'Unique', 'seo-boster' );
								$has_img_issue = ( $it['shared_image_cnt'] > 0 || empty( $it['images'] ) ) ? 1 : 0;
								$row_key     = strtolower( $it['title'] . ' ' . $it['location'] . ' ' . $it['keyword'] . ' ' . $it['storage']['label'] );
								?>
								<tr data-seob-row="<?php echo esc_attr( $row_key ); ?>"
									data-sim="<?php echo (int) $sim; ?>"
									data-img-issue="<?php echo (int) $has_img_issue; ?>"
									data-words="<?php echo (int) $it['word_count']; ?>">
									<td>
										<input type="checkbox" class="seob-cu-cb" name="post_ids[]" value="<?php echo (int) $it['id']; ?>" />
									</td>
									<td>
										<strong><a href="<?php echo esc_url( $it['edit_link'] ); ?>" target="_blank"><?php echo esc_html( $it['title'] ); ?></a></strong>
										<span class="seob-badge <?php echo 'publish' === $it['status'] ? 'seob-badge-high' : 'seob-badge-low'; ?>"><?php echo esc_html( ucfirst( $it['status'] ) ); ?></span>
										<div class="seob-link-row">
											<a href="<?php echo esc_url( $it['permalink'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'seo-boster' ); ?></a>
											<?php
											if ( ! empty( $it['storage']['elementor'] ) ) {
												$design_edit_url = admin_url( 'post.php?post=' . (int) $it['id'] . '&action=elementor' );
											} elseif ( ! empty( $it['storage']['divi'] ) ) {
												$design_edit_url = add_query_arg( array( 'et_fb' => '1', 'PageSpeed' => 'off' ), $it['permalink'] );
											} else {
												$design_edit_url = $it['edit_link'];
											}
											?>
											<a href="<?php echo esc_url( $design_edit_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Edit Design', 'seo-boster' ); ?></a>
											<?php if ( $it['location'] ) : ?>
												<span style="color: #64748b;"><?php echo esc_html( __( 'City:', 'seo-boster' ) . ' ' . $it['location'] ); ?></span>
											<?php endif; ?>
											<?php if ( $it['last_updated'] ) : ?>
												<span style="color: #16a34a; font-weight: 600;"><?php esc_html_e( 'Refreshed', 'seo-boster' ); ?></span>
											<?php endif; ?>
										</div>
									</td>
									<td>
										<span class="seob-pill" style="font-size: 11px;"><?php echo esc_html( $it['storage']['label'] ); ?></span>
									</td>
									<td>
										<div><strong><?php echo (int) $it['word_count']; ?></strong> <small><?php esc_html_e( 'words', 'seo-boster' ); ?></small></div>
										<span class="seob-badge seob-badge-<?php echo esc_attr( $sim_class ); ?>" style="margin-left: 0; margin-top: 4px;"><?php echo esc_html( $sim_label ); ?></span>
									</td>
									<td>
										<?php if ( empty( $it['images'] ) ) : ?>
											<span class="seob-badge seob-badge-none" style="margin-left: 0;"><?php esc_html_e( 'No photos', 'seo-boster' ); ?></span>
										<?php else : ?>
											<div style="display: flex; gap: 4px; flex-wrap: wrap; align-items: center;">
												<?php foreach ( array_slice( $it['images'], 0, 4 ) as $img ) : ?>
													<img src="<?php echo esc_url( $img['thumb'] ); ?>" alt="" style="width: 30px; height: 30px; object-fit: cover; border-radius: 4px; border: 1px solid #cbd5e1;" />
												<?php endforeach; ?>
												<?php if ( count( $it['images'] ) > 4 ) : ?>
													<small style="color: #64748b;">+<?php echo (int) ( count( $it['images'] ) - 4 ); ?></small>
												<?php endif; ?>
											</div>
											<?php if ( $it['shared_image_cnt'] > 0 ) : ?>
												<small style="color: #e67700; font-weight: 600; display: block; margin-top: 3px;">
													<?php echo esc_html( sprintf( __( '%d shared across pages', 'seo-boster' ), $it['shared_image_cnt'] ) ); ?>
												</small>
											<?php endif; ?>
										<?php endif; ?>
									</td>
									<td>
										<input type="text" class="seob-input" name="kw[<?php echo (int) $it['id']; ?>]" value="<?php echo esc_attr( $it['keyword'] ); ?>" style="padding: 6px 8px; font-size: 12px;" />
										<small style="color: <?php echo $it['seo_score'] >= 80 ? '#16a34a' : '#64748b'; ?>; font-weight: 600;">
											<?php echo esc_html( sprintf( __( 'SEO Score: %d/100', 'seo-boster' ), $it['seo_score'] ) ); ?>
										</small>
									</td>
									<td style="text-align: right;">
										<?php if ( $it['has_snapshot'] ) : ?>
											<button type="submit" form="seob-cu-roll-<?php echo (int) $it['id']; ?>" class="seob-btn seob-btn-ghost seob-btn-sm" title="<?php echo esc_attr( $it['snapshot_tip'] ); ?>" onclick="return confirm('<?php esc_attr_e( 'Restore this page back to its saved snapshot?', 'seo-boster' ); ?>');">
												<?php esc_html_e( 'Rollback', 'seo-boster' ); ?>
											</button>
										<?php else : ?>
											<span style="color: #94a3b8; font-size: 11px;"><?php esc_html_e( 'Auto on run', 'seo-boster' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<!-- Bulk Action Configuration Card -->
			<div class="seob-card" style="border: 2px solid #3b5bdb;">
				<h3 style="margin-bottom: 12px; font-size: 17px; display: flex; align-items: center; gap: 8px;">
					<span class="dashicons dashicons-admin-tools" style="color: #3b5bdb;"></span>
					<?php esc_html_e( 'Choose What to Change Across Selected Pages (Each Page Gets Different Output)', 'seo-boster' ); ?>
				</h3>

				<div class="seob-form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 24px;">
					<!-- Column 1: Content Differentiation -->
					<div style="background: #f8fafc; padding: 16px; border-radius: 10px; border: 1px solid #e2e8f0;">
						<label class="seob-label" for="seob-cu-content-mode">
							<?php esc_html_e( '1. Text & Content Change Mode', 'seo-boster' ); ?>
						</label>
						<select id="seob-cu-content-mode" name="content_mode" class="seob-select" style="margin-bottom: 10px;">
							<option value="unique_full" <?php selected( $has_ai, true ); ?>><?php esc_html_e( 'Full Unique Rewrite (100% Different Per Page, Keep Exact Design)', 'seo-boster' ); ?></option>
							<option value="differentiate"><?php esc_html_e( 'Differentiate Headings, Intros & FAQs (Remove Duplication)', 'seo-boster' ); ?></option>
							<option value="expand_seo"><?php esc_html_e( 'Expand Thin Content (850-1200 words) & Optimize SEO', 'seo-boster' ); ?></option>
							<option value="custom"><?php esc_html_e( 'Custom AI Instructions (Apply Prompt Differently on Each Page)', 'seo-boster' ); ?></option>
							<option value="none" <?php selected( $has_ai, false ); ?>><?php esc_html_e( 'No Text Change (Images Only - Zero AI)', 'seo-boster' ); ?></option>
						</select>

						<div id="seob-cu-prompt-wrap">
							<label class="seob-label" for="seob-cu-custom-prompt" style="font-size: 12px;">
								<?php esc_html_e( 'Extra Instructions for Client Requirements (optional):', 'seo-boster' ); ?>
							</label>
							<textarea id="seob-cu-custom-prompt" name="custom_prompt" rows="3" class="seob-textarea" placeholder="<?php esc_attr_e( 'Example: Client wants eco-friendly focus, highlight 15-year warranty, and keep every city page opening unique.', 'seo-boster' ); ?>"></textarea>

							<label class="seob-check" style="margin-top: 8px;">
								<input type="checkbox" name="optimize_meta" value="1" checked />
								<?php esc_html_e( 'Also calibrate SEO Title, Meta Description & Rank Math 85+ meta', 'seo-boster' ); ?>
							</label>
						</div>
					</div>

					<!-- Column 2: Unique Image Swapper -->
					<div style="background: #f8fafc; padding: 16px; border-radius: 10px; border: 1px solid #e2e8f0;">
						<label class="seob-label" for="seob-cu-image-mode">
							<?php esc_html_e( '2. Photos & Images Change Mode', 'seo-boster' ); ?>
						</label>
						<select id="seob-cu-image-mode" name="image_mode" class="seob-select" style="margin-bottom: 10px;">
							<?php if ( SEOB_AP_Images::has_magnific() ) : ?>
								<option value="magnific"><?php esc_html_e( 'Magnific Stock Photos (Fresh Unique Photos Per Page - Agency Key Active)', 'seo-boster' ); ?></option>
							<?php endif; ?>
							<option value="library"><?php esc_html_e( 'Auto-Rotate From Site Media Library (+ Pexels if saved)', 'seo-boster' ); ?></option>
							<option value="custom_pool"><?php esc_html_e( 'Pick My Own Multi-Photo Pool (Rotate Differently Across Pages)', 'seo-boster' ); ?></option>
							<option value="none"><?php esc_html_e( 'No Image Change (Keep Existing Images)', 'seo-boster' ); ?></option>
						</select>

						<div id="seob-cu-pool-wrap" style="display: none; margin: 10px 0; padding: 10px; background: #fff; border: 1px dashed #94a3b8; border-radius: 8px;">
							<input type="hidden" name="image_pool_ids" id="seob-cu-pool-ids" value="" />
							<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
								<button type="button" class="seob-btn seob-btn-ghost seob-btn-sm" id="seob-cu-pick-pool">
									<span class="dashicons dashicons-format-gallery"></span> <?php esc_html_e( 'Choose Photos for Pool', 'seo-boster' ); ?>
								</button>
								<button type="button" class="seob-link-btn seob-danger" id="seob-cu-clear-pool" style="display: none;"><?php esc_html_e( 'Clear pool', 'seo-boster' ); ?></button>
							</div>
							<div id="seob-cu-pool-preview" style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px;"></div>
						</div>

						<div id="seob-cu-image-opts">
							<label class="seob-check">
								<input type="checkbox" name="image_copies" value="1" checked />
								<?php esc_html_e( 'Create SEO image filenames & localized Alt tags per city page', 'seo-boster' ); ?>
							</label>
							<label class="seob-check">
								<input type="checkbox" name="swap_backgrounds" value="1" />
								<?php esc_html_e( 'Also change Section / Hero background images (Divi/Elementor/Section 7)', 'seo-boster' ); ?>
							</label>
							<?php if ( SEOB_AP_Images::has_pexels() ) : ?>
								<label class="seob-check">
									<input type="checkbox" name="use_pexels" value="1" checked />
									<?php esc_html_e( 'Use Pexels top-up if Media Library has few matches', 'seo-boster' ); ?>
								</label>
							<?php endif; ?>
						</div>
					</div>
				</div>

				<div class="seob-actions" style="margin-top: 16px; justify-content: space-between;">
					<div class="seob-help" style="margin: 0;">
						<strong><?php esc_html_e( 'Safety Guardrail:', 'seo-boster' ); ?></strong>
						<?php esc_html_e( 'Automatic snapshot backup is saved before touching every page. Original URLs/slugs are never changed.', 'seo-boster' ); ?>
					</div>
					<button type="submit" class="seob-btn seob-btn-primary seob-btn-lg" id="seob-cu-submit-btn">
						<span class="dashicons dashicons-update-alt"></span> <?php esc_html_e( 'Create Snapshots & Update Selected Pages', 'seo-boster' ); ?>
					</button>
				</div>
			</div>
		</form>

		<?php
		// Standalone Rollback forms placed outside the main form so HTML forms never nest.
		foreach ( $items as $it ) {
			if ( ! $it['has_snapshot'] ) {
				continue;
			}
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="seob-cu-roll-<?php echo (int) $it['id']; ?>">
				<?php SEOB_Security::field( 'seob_cu_rollback' ); ?>
				<input type="hidden" name="action" value="seob_cu_rollback_single" />
				<input type="hidden" name="post_id" value="<?php echo (int) $it['id']; ?>" />
				<input type="hidden" name="back_tab" value="scan" />
			</form>
			<?php
		}
	}

	private function screen_find_replace() {
		$post_types = SEOB_CU_Analyzer::public_post_types();
		$def_pt     = SEOB_CU_Analyzer::default_post_type();
		$report     = get_transient( 'seob_cu_fr_report_' . get_current_user_id() );
		if ( is_array( $report ) ) {
			delete_transient( 'seob_cu_fr_report_' . get_current_user_id() );
		}
		?>
		<div class="seob-card">
			<h3><?php esc_html_e( 'Bulk Find & Replace Across Existing Pages (Zero AI Cost)', 'seo-boster' ); ?></h3>
			<p class="seob-help"><?php esc_html_e( 'Quickly swap phone numbers, contact URLs, old service descriptions, or brand phrases across all existing pages (ACF fields, Divi shortcodes, Elementor JSON, Gutenberg & SEO meta) with dry-run preview and safety snapshots.', 'seo-boster' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="seob-cu-fr-form">
				<?php SEOB_Security::field( 'seob_cu_find_replace' ); ?>
				<input type="hidden" name="action" value="seob_cu_find_replace" />

				<div class="seob-form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-top: 12px;">
					<div>
						<label class="seob-label" for="fr-pt"><?php esc_html_e( 'Target Post Type', 'seo-boster' ); ?></label>
						<select id="fr-pt" name="fr_post_type" class="seob-select">
							<?php foreach ( $post_types as $slug => $label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $def_pt, $slug ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div>
						<label class="seob-label" for="fr-find"><?php esc_html_e( 'Find Exact Text / URL / Phone *', 'seo-boster' ); ?></label>
						<input id="fr-find" type="text" name="fr_find" class="seob-input" required placeholder="(352) 555-0199" />
					</div>
					<div>
						<label class="seob-label" for="fr-replace"><?php esc_html_e( 'Replace With', 'seo-boster' ); ?></label>
						<input id="fr-replace" type="text" name="fr_replace" class="seob-input" placeholder="(352) 489-6673" />
					</div>
				</div>

				<div style="margin-top: 14px; display: flex; flex-wrap: wrap; gap: 18px;">
					<label class="seob-check"><input type="checkbox" name="fr_scopes[]" value="acf" checked /> <?php esc_html_e( 'ACF & Custom Fields', 'seo-boster' ); ?></label>
					<label class="seob-check"><input type="checkbox" name="fr_scopes[]" value="content" checked /> <?php esc_html_e( 'Divi / Elementor / Post Content', 'seo-boster' ); ?></label>
					<label class="seob-check"><input type="checkbox" name="fr_scopes[]" value="seo" checked /> <?php esc_html_e( 'SEO Title & Meta Descriptions', 'seo-boster' ); ?></label>
					<label class="seob-check"><input type="checkbox" name="fr_scopes[]" value="title" /> <?php esc_html_e( 'Page Titles', 'seo-boster' ); ?></label>
					<label class="seob-check"><input type="checkbox" name="fr_case" id="fr-case" value="1" /> <?php esc_html_e( 'Case-sensitive match', 'seo-boster' ); ?></label>
				</div>

				<div class="seob-actions" style="margin-top: 16px;">
					<button type="button" class="seob-btn seob-btn-ghost" id="seob-cu-fr-preview-btn">
						<span class="dashicons dashicons-visibility"></span> <?php esc_html_e( 'Preview Matches First (Dry Run)', 'seo-boster' ); ?>
					</button>
					<button type="submit" class="seob-btn seob-btn-primary" onclick="return confirm('<?php esc_attr_e( 'Save safety snapshots and apply this Find & Replace across all matching pages?', 'seo-boster' ); ?>');">
						<span class="dashicons dashicons-yes"></span> <?php esc_html_e( 'Snapshot & Apply Replace', 'seo-boster' ); ?>
					</button>
				</div>
			</form>

			<div id="seob-cu-fr-preview-box" style="display: none; margin-top: 18px; padding: 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px;"></div>

			<?php if ( is_array( $report ) ) : ?>
				<div style="margin-top: 20px;">
					<h4><?php esc_html_e( 'Last Applied Replacements:', 'seo-boster' ); ?></h4>
					<?php if ( empty( $report ) ) : ?>
						<p class="seob-help"><?php esc_html_e( 'No occurrences found matching your search text.', 'seo-boster' ); ?></p>
					<?php else : ?>
						<table class="seob-table">
							<thead><tr><th><?php esc_html_e( 'Page', 'seo-boster' ); ?></th><th><?php esc_html_e( 'Hits', 'seo-boster' ); ?></th><th><?php esc_html_e( 'Updated Areas', 'seo-boster' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( $report as $row ) : ?>
									<tr>
										<td><strong><?php echo esc_html( $row['title'] ); ?></strong></td>
										<td><span class="seob-badge seob-badge-high"><?php echo (int) $row['hits']; ?></span></td>
										<td><small><?php echo esc_html( implode( ', ', $row['locations'] ) ); ?></small></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function screen_design() {
		$post_types = SEOB_CU_Analyzer::public_post_types();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- filter navigation.
		$cur_pt     = isset( $_GET['cu_pt'] ) && isset( $post_types[ sanitize_key( wp_unslash( $_GET['cu_pt'] ) ) ] ) ? sanitize_key( wp_unslash( $_GET['cu_pt'] ) ) : SEOB_CU_Analyzer::default_post_type();
		$design     = SEOB_CU_Designer::detect_active_design( $cur_pt );
		$tweaks     = SEOB_CU_Designer::tweaks();
		$colors     = SEOB_CU_Designer::scan_colors( $cur_pt );
		$templates  = function_exists( 'get_page_templates' ) ? get_page_templates( null, $cur_pt ) : array();
		?>

		<!-- 1. Active Design Status & Override Guard -->
		<div class="seob-card" style="border-left: 4px solid <?php echo $design['plugin_override'] ? '#e67700' : '#2f9e44'; ?>;">
			<div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px;">
				<div>
					<h3 style="margin-bottom: 6px;"><?php esc_html_e( 'Active Site Design (Kept Untouched by Default)', 'seo-boster' ); ?></h3>
					<p style="margin: 0 0 6px;">
						<strong><?php echo esc_html( $design['label'] ); ?></strong>
						<span class="seob-badge <?php echo $design['plugin_override'] ? 'seob-badge-low' : 'seob-badge-high'; ?>">
							<?php echo $design['plugin_override'] ? esc_html__( 'Plugin Override Active', 'seo-boster' ) : esc_html__( 'Site Design Preserved', 'seo-boster' ); ?>
						</span>
					</p>
					<p class="seob-help" style="margin: 0;"><?php echo esc_html( $design['detail'] ); ?></p>
				</div>
				<div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
					<a href="<?php echo esc_url( $design['edit_url'] ); ?>" target="_blank" class="seob-btn seob-btn-primary">
						<span class="dashicons dashicons-edit"></span> <?php echo esc_html( $design['edit_label'] ); ?>
					</a>
					<?php if ( $design['plugin_override'] ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin: 0;">
							<?php SEOB_Security::field( 'seob_cu_keep_existing' ); ?>
							<input type="hidden" name="action" value="seob_cu_keep_existing_design" />
							<input type="hidden" name="disable_plugin_templates" value="1" />
							<input type="hidden" name="back_tab" value="design" />
							<button type="submit" class="seob-btn seob-btn-ghost"><?php esc_html_e( 'Disable Plugin Template Override', 'seo-boster' ); ?></button>
						</form>
					<?php endif; ?>
				</div>
			</div>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="margin-top: 14px; padding-top: 14px; border-top: 1px solid #e2e8f0; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
				<input type="hidden" name="page" value="<?php echo esc_attr( $this->menu_slug() ); ?>" />
				<input type="hidden" name="tab" value="design" />
				<label class="seob-label" for="cu-design-pt" style="margin: 0;"><?php esc_html_e( 'Inspect Design & Colors for Post Type:', 'seo-boster' ); ?></label>
				<select id="cu-design-pt" name="cu_pt" class="seob-select" style="width: auto; min-width: 220px;">
					<?php foreach ( $post_types as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $cur_pt, $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="submit" class="seob-btn seob-btn-ghost seob-btn-sm"><?php esc_html_e( 'Switch Post Type', 'seo-boster' ); ?></button>
			</form>
		</div>

		<!-- 2. Optional Non-Destructive Visual & CSS Tweaks -->
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seob-card">
			<?php SEOB_Security::field( 'seob_cu_save_tweaks' ); ?>
			<input type="hidden" name="action" value="seob_cu_save_tweaks" />

			<h3><?php esc_html_e( 'Optional Design & Style Tweaks (Applied Cleanly on Top of Existing Design)', 'seo-boster' ); ?></h3>
			<p class="seob-help"><?php esc_html_e( 'Leave any field empty to keep your site\'s original look untouched. Nothing changes on the frontend unless you check "Enable style tweaks" and save.', 'seo-boster' ); ?></p>

			<label class="seob-check" style="margin: 12px 0; padding: 10px 14px; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0;">
				<input type="checkbox" name="tweaks_on" value="1" <?php checked( ! empty( $tweaks['on'] ) ); ?> />
				<strong><?php esc_html_e( 'Enable these visual tweaks on selected pages (uncheck anytime to restore 100% original site look)', 'seo-boster' ); ?></strong>
			</label>

			<div class="seob-form-grid" style="margin-top: 14px;">
				<div>
					<span class="seob-label"><?php esc_html_e( 'Apply Tweaks To Post Types:', 'seo-boster' ); ?></span>
					<div style="display: flex; flex-wrap: wrap; gap: 12px;">
						<?php foreach ( $post_types as $slug => $label ) : ?>
							<label class="seob-check" style="margin: 0;">
								<input type="checkbox" name="tweak_post_types[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, (array) $tweaks['post_types'], true ) ); ?> />
								<?php echo esc_html( $label ); ?>
							</label>
						<?php endforeach; ?>
						<label class="seob-check" style="margin: 0;">
							<input type="checkbox" name="tweak_post_types[]" value="__all__" <?php checked( in_array( '__all__', (array) $tweaks['post_types'], true ) ); ?> />
							<?php esc_html_e( 'All singular pages', 'seo-boster' ); ?>
						</label>
					</div>
				</div>
				<div>
					<label class="seob-label" for="tweak-ids"><?php esc_html_e( 'Or Only Specific Page IDs (optional, comma-separated):', 'seo-boster' ); ?></label>
					<input id="tweak-ids" type="text" name="tweak_post_ids" class="seob-input" value="<?php echo esc_attr( $tweaks['post_ids'] ); ?>" placeholder="e.g. 101, 102, 105 (leave empty to match Post Types above)" />
				</div>
			</div>

			<div class="seob-form-grid seob-form-grid-3" style="margin-top: 14px;">
				<div>
					<label class="seob-label" for="tw-hc"><?php esc_html_e( 'Heading Color (H1-H4)', 'seo-boster' ); ?></label>
					<input id="tw-hc" type="text" name="heading_color" class="seob-input" value="<?php echo esc_attr( $tweaks['heading_color'] ); ?>" placeholder="#111111 (optional)" />
				</div>
				<div>
					<label class="seob-label" for="tw-tc"><?php esc_html_e( 'Body Text Color', 'seo-boster' ); ?></label>
					<input id="tw-tc" type="text" name="text_color" class="seob-input" value="<?php echo esc_attr( $tweaks['text_color'] ); ?>" placeholder="#333333 (optional)" />
				</div>
				<div>
					<label class="seob-label" for="tw-lc"><?php esc_html_e( 'Link Color', 'seo-boster' ); ?></label>
					<input id="tw-lc" type="text" name="link_color" class="seob-input" value="<?php echo esc_attr( $tweaks['link_color'] ); ?>" placeholder="#1b6d87 (optional)" />
				</div>
				<div>
					<label class="seob-label" for="tw-bbg"><?php esc_html_e( 'Button Background Color', 'seo-boster' ); ?></label>
					<input id="tw-bbg" type="text" name="btn_bg" class="seob-input" value="<?php echo esc_attr( $tweaks['btn_bg'] ); ?>" placeholder="#1b6d87 (optional)" />
				</div>
				<div>
					<label class="seob-label" for="tw-btxt"><?php esc_html_e( 'Button Text Color', 'seo-boster' ); ?></label>
					<input id="tw-btxt" type="text" name="btn_text" class="seob-input" value="<?php echo esc_attr( $tweaks['btn_text'] ); ?>" placeholder="#ffffff (optional)" />
				</div>
				<div>
					<label class="seob-label" for="tw-bhov"><?php esc_html_e( 'Button Hover Color', 'seo-boster' ); ?></label>
					<input id="tw-bhov" type="text" name="btn_hover_bg" class="seob-input" value="<?php echo esc_attr( $tweaks['btn_hover_bg'] ); ?>" placeholder="#0f4c60 (optional)" />
				</div>
				<div>
					<label class="seob-label" for="tw-h1"><?php esc_html_e( 'H1 Size (px)', 'seo-boster' ); ?></label>
					<input id="tw-h1" type="number" min="18" max="96" name="h1_size" class="seob-input" value="<?php echo esc_attr( $tweaks['h1_size'] ); ?>" placeholder="e.g. 46" />
				</div>
				<div>
					<label class="seob-label" for="tw-h2"><?php esc_html_e( 'H2 Size (px)', 'seo-boster' ); ?></label>
					<input id="tw-h2" type="number" min="14" max="72" name="h2_size" class="seob-input" value="<?php echo esc_attr( $tweaks['h2_size'] ); ?>" placeholder="e.g. 34" />
				</div>
				<div>
					<label class="seob-label" for="tw-ps"><?php esc_html_e( 'Body Text Size (px)', 'seo-boster' ); ?></label>
					<input id="tw-ps" type="number" min="11" max="32" name="body_size" class="seob-input" value="<?php echo esc_attr( $tweaks['body_size'] ); ?>" placeholder="e.g. 16" />
				</div>
				<div>
					<label class="seob-label" for="tw-lh"><?php esc_html_e( 'Body Line Height', 'seo-boster' ); ?></label>
					<input id="tw-lh" type="number" step="0.1" min="1.0" max="3.0" name="body_line_height" class="seob-input" value="<?php echo esc_attr( $tweaks['body_line_height'] ); ?>" placeholder="e.g. 1.7" />
				</div>
				<div>
					<label class="seob-label" for="tw-cw"><?php esc_html_e( 'Container Max Width (px)', 'seo-boster' ); ?></label>
					<input id="tw-cw" type="number" min="640" max="1920" name="container_width" class="seob-input" value="<?php echo esc_attr( $tweaks['container_width'] ); ?>" placeholder="e.g. 1200" />
				</div>
				<div>
					<label class="seob-label" for="tw-sp"><?php esc_html_e( 'Section Top/Bottom Padding (px)', 'seo-boster' ); ?></label>
					<input id="tw-sp" type="number" min="0" max="220" name="section_padding" class="seob-input" value="<?php echo esc_attr( $tweaks['section_padding'] ); ?>" placeholder="e.g. 60" />
				</div>
				<div>
					<label class="seob-label" for="tw-br"><?php esc_html_e( 'Button Corner Radius (px)', 'seo-boster' ); ?></label>
					<input id="tw-br" type="number" min="0" max="100" name="btn_radius" class="seob-input" value="<?php echo esc_attr( $tweaks['btn_radius'] ); ?>" placeholder="e.g. 8" />
				</div>
				<div>
					<label class="seob-label" for="tw-ir"><?php esc_html_e( 'Image Corner Radius (px)', 'seo-boster' ); ?></label>
					<input id="tw-ir" type="number" min="0" max="100" name="img_radius" class="seob-input" value="<?php echo esc_attr( $tweaks['img_radius'] ); ?>" placeholder="e.g. 10" />
				</div>
				<div style="display: flex; align-items: flex-end; padding-bottom: 6px;">
					<label class="seob-check">
						<input type="checkbox" name="hide_title" value="1" <?php checked( ! empty( $tweaks['hide_title'] ) ); ?> />
						<?php esc_html_e( 'Hide default theme Page Title banner', 'seo-boster' ); ?>
					</label>
				</div>
			</div>

			<div style="margin-top: 12px;">
				<label class="seob-label" for="tw-css"><?php esc_html_e( 'Custom CSS for These Pages (optional)', 'seo-boster' ); ?></label>
				<textarea id="tw-css" name="custom_css" rows="4" class="seob-textarea" style="font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;" placeholder="/* Example: .et_pb_toggle_title { font-size: 18px; } */"><?php echo esc_textarea( $tweaks['custom_css'] ); ?></textarea>
			</div>

			<div class="seob-actions">
				<button type="submit" class="seob-btn seob-btn-primary"><span class="dashicons dashicons-saved"></span> <?php esc_html_e( 'Save Design Tweaks', 'seo-boster' ); ?></button>
				<button type="submit" name="reset_tweaks" value="1" class="seob-btn seob-btn-ghost seob-danger" onclick="return confirm('<?php esc_attr_e( 'Clear all custom style tweaks and keep pure site design?', 'seo-boster' ); ?>');"><?php esc_html_e( 'Clear All Tweaks', 'seo-boster' ); ?></button>
			</div>
		</form>

		<div class="seob-form-grid">
			<!-- 3. Bulk Brand Color Swapper -->
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seob-card">
				<?php SEOB_Security::field( 'seob_cu_swap_colors' ); ?>
				<input type="hidden" name="action" value="seob_cu_swap_colors" />
				<input type="hidden" name="color_post_type" value="<?php echo esc_attr( $cur_pt ); ?>" />

				<h3><?php esc_html_e( 'Bulk Brand Color Swapper (Divi / Elementor)', 'seo-boster' ); ?></h3>
				<p class="seob-help"><?php esc_html_e( 'Colors currently detected in this post type\'s builder data. Change any color to replace it across all existing pages (with automatic rollback snapshots).', 'seo-boster' ); ?></p>

				<?php if ( empty( $colors ) ) : ?>
					<p class="seob-help"><em><?php esc_html_e( 'No custom builder hex colors found in this post type (theme colors are controlled via Customizer or Tweaks above).', 'seo-boster' ); ?></em></p>
				<?php else : ?>
					<?php $idx = 0; ?>
					<?php foreach ( $colors as $hex => $cnt ) : ?>
						<div class="seob-map-row">
							<span class="seob-swatch is-static" style="background: <?php echo esc_attr( $hex ); ?>"></span>
							<code><?php echo esc_html( $hex ); ?></code>
							<small style="color: #64748b;">(<?php echo (int) $cnt; ?>x)</small>
							<span class="dashicons dashicons-arrow-right-alt"></span>
							<input type="hidden" name="color_old[<?php echo (int) $idx; ?>]" value="<?php echo esc_attr( $hex ); ?>" />
							<input type="color" name="color_new[<?php echo (int) $idx; ?>]" value="<?php echo esc_attr( $hex ); ?>" />
						</div>
						<?php ++$idx; ?>
					<?php endforeach; ?>

					<?php if ( ! empty( $design['divi_tb_body_ids'] ) ) : ?>
						<label class="seob-check" style="margin-top: 12px;">
							<input type="checkbox" name="include_tb" value="1" checked />
							<?php esc_html_e( 'Also swap inside active Divi Theme Builder template', 'seo-boster' ); ?>
						</label>
					<?php endif; ?>

					<div class="seob-actions">
						<button type="submit" class="seob-btn seob-btn-primary" onclick="return confirm('<?php esc_attr_e( 'Save safety snapshots and swap selected colors across existing pages?', 'seo-boster' ); ?>');"><?php esc_html_e( 'Snapshot & Swap Colors', 'seo-boster' ); ?></button>
					</div>
				<?php endif; ?>
			</form>

			<!-- 4. Bulk Page Template & Divi Layout Changer -->
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seob-card">
				<?php SEOB_Security::field( 'seob_cu_apply_layout' ); ?>
				<input type="hidden" name="action" value="seob_cu_apply_layout" />
				<input type="hidden" name="layout_post_type" value="<?php echo esc_attr( $cur_pt ); ?>" />

				<h3><?php esc_html_e( 'Bulk Page Template & Divi Layout Settings', 'seo-boster' ); ?></h3>
				<p class="seob-help"><?php esc_html_e( 'Change the WordPress page template or Divi sidebar/title settings across all pages of this post type in 1 click (saves snapshots before modifying).', 'seo-boster' ); ?></p>

				<div style="margin-top: 10px;">
					<label class="seob-label" for="cu-wp-tpl"><?php esc_html_e( 'WordPress / Elementor Page Template', 'seo-boster' ); ?></label>
					<select id="cu-wp-tpl" name="wp_template" class="seob-select">
						<option value=""><?php esc_html_e( '-- Keep Existing (No Change) --', 'seo-boster' ); ?></option>
						<option value="default"><?php esc_html_e( 'Default Template', 'seo-boster' ); ?></option>
						<?php foreach ( $templates as $tpl_name => $tpl_file ) : ?>
							<option value="<?php echo esc_attr( $tpl_file ); ?>"><?php echo esc_html( $tpl_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<?php if ( $design['has_divi'] ) : ?>
					<div style="margin-top: 12px;">
						<label class="seob-label" for="cu-divi-lay"><?php esc_html_e( 'Divi Page Layout (Sidebar)', 'seo-boster' ); ?></label>
						<select id="cu-divi-lay" name="divi_layout" class="seob-select">
							<option value=""><?php esc_html_e( '-- Keep Existing (No Change) --', 'seo-boster' ); ?></option>
							<option value="et_full_width_page"><?php esc_html_e( 'Full Width (No Sidebar)', 'seo-boster' ); ?></option>
							<option value="et_no_sidebar"><?php esc_html_e( 'Standard No Sidebar', 'seo-boster' ); ?></option>
							<option value="et_right_sidebar"><?php esc_html_e( 'Right Sidebar', 'seo-boster' ); ?></option>
						</select>
					</div>
					<div style="margin-top: 12px;">
						<label class="seob-label" for="cu-divi-ttl"><?php esc_html_e( 'Divi Post Title Visibility', 'seo-boster' ); ?></label>
						<select id="cu-divi-ttl" name="divi_show_title" class="seob-select">
							<option value=""><?php esc_html_e( '-- Keep Existing (No Change) --', 'seo-boster' ); ?></option>
							<option value="off"><?php esc_html_e( 'Hide Default Title', 'seo-boster' ); ?></option>
							<option value="on"><?php esc_html_e( 'Show Default Title', 'seo-boster' ); ?></option>
						</select>
					</div>
				<?php endif; ?>

				<div class="seob-actions">
					<button type="submit" class="seob-btn seob-btn-primary" onclick="return confirm('<?php esc_attr_e( 'Save safety snapshots and update template/layout settings across pages?', 'seo-boster' ); ?>');"><?php esc_html_e( 'Snapshot & Apply Layout Settings', 'seo-boster' ); ?></button>
				</div>
			</form>
		</div>
		<?php
	}

	private function screen_jobs() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		$job_id = isset( $_GET['job'] ) ? absint( $_GET['job'] ) : 0;
		$job    = $job_id ? SEOB_CU_Jobs::job( $job_id ) : null;

		if ( ! $job ) {
			$jobs = SEOB_CU_Jobs::jobs();
			echo '<div class="seob-card seob-card-flush">';
			if ( ! $jobs ) {
				echo '<div class="seob-empty"><p>' . esc_html__( 'No update batches run yet.', 'seo-boster' ) . '</p><a class="seob-btn seob-btn-primary" href="' . esc_url( $this->admin_url() ) . '">' . esc_html__( 'Scan & Update Existing Pages', 'seo-boster' ) . '</a></div></div>';
				return;
			}
			echo '<table class="seob-table"><thead><tr><th>#</th><th>' . esc_html__( 'Batch Name', 'seo-boster' ) . '</th><th>' . esc_html__( 'Progress', 'seo-boster' ) . '</th><th>' . esc_html__( 'Status', 'seo-boster' ) . '</th><th>' . esc_html__( 'Started', 'seo-boster' ) . '</th></tr></thead><tbody>';
			foreach ( $jobs as $j ) {
				$c = SEOB_CU_Jobs::counts( $j->id );
				echo '<tr><td>' . (int) $j->id . '</td><td><a href="' . esc_url( $this->admin_url( array( 'tab' => 'jobs', 'job' => $j->id ) ) ) . '"><strong>' . esc_html( $j->name ) . '</strong></a></td><td>' . (int) $c['finished'] . ' / ' . (int) $c['total'] . '</td><td><span class="seob-badge seob-badge-' . esc_attr( 'finished' === $j->status ? 'high' : ( 'paused' === $j->status ? 'low' : 'medium' ) ) . '">' . esc_html( ucfirst( $j->status ) ) . '</span></td><td>' . esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $j->created_at ) ) . '</td></tr>';
			}
			echo '</tbody></table></div>';
			return;
		}

		$c     = SEOB_CU_Jobs::counts( $job_id );
		$items = SEOB_CU_Jobs::items( $job_id );
		$pct   = $c['total'] ? (int) floor( $c['finished'] / $c['total'] * 100 ) : 0;

		$act = function ( $do, $label, $class = 'seob-btn-ghost', $confirm = '' ) use ( $job_id ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;"' . ( $confirm ? ' data-seob-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>';
			SEOB_Security::field( 'seob_cu_job_action' );
			echo '<input type="hidden" name="action" value="seob_cu_job_action"><input type="hidden" name="job" value="' . (int) $job_id . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
			echo '<button type="submit" class="seob-btn ' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
		};
		?>
		<div class="seob-card seob-progress-card" id="seob-cu-progress" data-job="<?php echo (int) $job_id; ?>" data-status="<?php echo esc_attr( $job->status ); ?>">
			<div class="seob-report-bar">
				<h2><?php echo esc_html( $job->name ); ?> <span class="seob-pill"><?php echo (int) $c['total']; ?> <?php esc_html_e( 'pages', 'seo-boster' ); ?></span></h2>
				<div style="display: flex; gap: 8px; flex-wrap: wrap;">
					<?php
					if ( 'running' === $job->status ) {
						$act( 'pause', __( 'Pause', 'seo-boster' ) );
					} elseif ( 'paused' === $job->status ) {
						$act( 'resume', __( 'Resume', 'seo-boster' ), 'seob-btn-primary' );
					}
					if ( $c['failed'] ) {
						$act( 'retry', __( 'Retry Failed', 'seo-boster' ), 'seob-btn-primary' );
					}
					if ( $c['done'] ) {
						$act( 'rollback_all', __( 'Rollback Entire Batch', 'seo-boster' ), 'seob-btn-ghost seob-danger', __( 'Restore ALL pages updated by this batch back to their snapshots?', 'seo-boster' ) );
					}
					?>
				</div>
			</div>

			<div class="seob-bar"><span id="seob-cu-bar-fill" style="width:<?php echo (int) $pct; ?>%"></span></div>
			<p class="seob-progress-text">
				<strong id="seob-cu-pct"><?php echo (int) $pct; ?>%</strong> &middot;
				<span id="seob-cu-done"><?php echo (int) $c['finished']; ?></span> / <?php echo (int) $c['total']; ?> &middot;
				<span id="seob-cu-state"></span>
			</p>
			<ul class="seob-mini-stats">
				<li><span class="seob-dot is-done"></span><?php esc_html_e( 'Updated', 'seo-boster' ); ?> <strong id="seob-cu-c-done"><?php echo (int) $c['done']; ?></strong></li>
				<li><span class="seob-dot is-failed"></span><?php esc_html_e( 'Failed', 'seo-boster' ); ?> <strong id="seob-cu-c-failed"><?php echo (int) $c['failed']; ?></strong></li>
				<li><span class="seob-dot is-skipped"></span><?php esc_html_e( 'Rolled Back', 'seo-boster' ); ?> <strong id="seob-cu-c-rolled"><?php echo (int) $c['rolled_back']; ?></strong></li>
			</ul>
		</div>

		<div class="seob-card seob-card-flush">
			<table class="seob-table">
				<thead>
					<tr>
						<th class="seob-col-num">#</th>
						<th><?php esc_html_e( 'Page', 'seo-boster' ); ?></th>
						<th><?php esc_html_e( 'Before', 'seo-boster' ); ?></th>
						<th><?php esc_html_e( 'After Update', 'seo-boster' ); ?></th>
						<th><?php esc_html_e( 'Status', 'seo-boster' ); ?></th>
						<th style="text-align: right;"><?php esc_html_e( 'Actions', 'seo-boster' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $items as $it ) : ?>
						<?php
						$badge = 'done' === $it->status ? 'high' : ( 'failed' === $it->status ? 'none' : ( 'rolled_back' === $it->status ? 'low' : 'medium' ) );
						?>
						<tr>
							<td class="seob-col-num"><?php echo (int) $it->row_index + 1; ?></td>
							<td><strong><?php echo esc_html( $it->post_title ); ?></strong></td>
							<td><small style="color: #64748b;"><?php echo esc_html( $it->before_summary ? $it->before_summary : '-' ); ?></small></td>
							<td><small style="color: #0f172a; font-weight: 500;"><?php echo esc_html( $it->after_summary ? $it->after_summary : '-' ); ?></small></td>
							<td>
								<span class="seob-badge seob-badge-<?php echo esc_attr( $badge ); ?>"><?php echo esc_html( ucwords( str_replace( '_', ' ', $it->status ) ) ); ?></span>
								<?php if ( $it->message && 'failed' === $it->status ) : ?>
									<span class="seob-reason" style="color: #c92a2a;"><?php echo esc_html( $it->message ); ?></span>
								<?php endif; ?>
							</td>
							<td style="text-align: right; white-space: nowrap;">
								<?php if ( $it->post_id && get_post( $it->post_id ) ) : ?>
									<a href="<?php echo esc_url( get_permalink( $it->post_id ) ); ?>" target="_blank" class="seob-btn seob-btn-ghost seob-btn-sm"><?php esc_html_e( 'View', 'seo-boster' ); ?></a>
									<?php if ( 'done' === $it->status && SEOB_Backup_Manager::has_snapshot( $it->post_id ) ) : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
											<?php SEOB_Security::field( 'seob_cu_rollback' ); ?>
											<input type="hidden" name="action" value="seob_cu_rollback_single" />
											<input type="hidden" name="post_id" value="<?php echo (int) $it->post_id; ?>" />
											<input type="hidden" name="back_tab" value="jobs" />
											<input type="hidden" name="job" value="<?php echo (int) $job_id; ?>" />
											<button type="submit" class="seob-btn seob-btn-ghost seob-btn-sm seob-danger" onclick="return confirm('<?php esc_attr_e( 'Rollback this page to before update?', 'seo-boster' ); ?>');"><?php esc_html_e( 'Rollback', 'seo-boster' ); ?></button>
										</form>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private function screen_settings() {
		$s   = SEOB_AP_AI::settings();
		$img = SEOB_AP_Images::settings();
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="seob-card" autocomplete="off">
			<?php SEOB_Security::field( 'seob_cu_save_settings' ); ?>
			<input type="hidden" name="action" value="seob_cu_save_settings" />

			<h3><?php esc_html_e( 'AI Writer Settings (Shared Encrypted Key Storage)', 'seo-boster' ); ?></h3>
			<p class="seob-help"><?php esc_html_e( 'Keys are encrypted cleanly and shared across SEO Boster, so configuring here works even if the Area Pages module is disabled.', 'seo-boster' ); ?></p>

			<div class="seob-form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 16px; margin-bottom: 18px;">
				<div>
					<label class="seob-label" for="cu-provider"><?php esc_html_e( 'AI Provider', 'seo-boster' ); ?></label>
					<select id="cu-provider" name="provider" class="seob-select">
						<?php $saved = SEOB_AP_AI::saved_keys(); ?>
						<?php foreach ( SEOB_AP_AI::providers() as $pid => $info ) : ?>
							<option value="<?php echo esc_attr( $pid ); ?>" <?php selected( $s['provider'], $pid ); ?>>
								<?php echo esc_html( $info['name'] . ( isset( $saved[ $pid ] ) ? ' (key saved)' : '' ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
				<div>
					<label class="seob-label" for="cu-key"><?php esc_html_e( 'API Key', 'seo-boster' ); ?></label>
					<input id="cu-key" type="password" name="api_key" class="seob-input" value="" placeholder="<?php echo $s['last4'] ? esc_attr( 'Saved ending in ...' . $s['last4'] ) : esc_attr__( 'Paste API key', 'seo-boster' ); ?>" />
				</div>
				<div>
					<label class="seob-label" for="cu-model"><?php esc_html_e( 'Model Override (optional)', 'seo-boster' ); ?></label>
					<input id="cu-model" type="text" name="model" class="seob-input" value="<?php echo esc_attr( $s['model'] ); ?>" placeholder="<?php esc_attr_e( 'Leave empty for automatic', 'seo-boster' ); ?>" />
				</div>
				<div>
					<label class="seob-label" for="cu-speed"><?php esc_html_e( 'Writing Speed', 'seo-boster' ); ?></label>
					<select id="cu-speed" name="speed" class="seob-select">
						<option value="fast" <?php selected( $s['speed'], 'fast' ); ?>><?php esc_html_e( 'Fast (Recommended)', 'seo-boster' ); ?></option>
						<option value="balanced" <?php selected( $s['speed'], 'balanced' ); ?>><?php esc_html_e( 'Best Quality', 'seo-boster' ); ?></option>
					</select>
				</div>
				<div>
					<label class="seob-label" for="cu-base-url"><?php esc_html_e( 'Custom Base URL (only for Custom provider)', 'seo-boster' ); ?></label>
					<input id="cu-base-url" type="url" name="base_url" class="seob-input" value="<?php echo esc_attr( $s['base_url'] ); ?>" placeholder="https://api.openai.com/v1" />
				</div>
			</div>

			<hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 20px 0;" />

			<h3><?php esc_html_e( 'Image Source Settings', 'seo-boster' ); ?></h3>
			<div class="seob-form-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 16px;">
				<div>
					<label class="seob-label" for="cu-img-src"><?php esc_html_e( 'Default Image Source', 'seo-boster' ); ?></label>
					<select id="cu-img-src" name="image_source" class="seob-select">
						<option value="magnific" <?php selected( $img['source'], 'magnific' ); ?>><?php esc_html_e( 'Magnific Stock Photos (Built-in Agency Key)', 'seo-boster' ); ?></option>
						<option value="library" <?php selected( $img['source'], 'library' ); ?>><?php esc_html_e( 'WordPress Media Library First', 'seo-boster' ); ?></option>
					</select>
				</div>
				<div>
					<label class="seob-label" for="cu-mg-key"><?php esc_html_e( 'Magnific Key Override (optional)', 'seo-boster' ); ?></label>
					<input id="cu-mg-key" type="password" name="magnific_key" class="seob-input" value="" placeholder="<?php echo esc_attr( SEOB_AP_Images::has_magnific() ? __( 'Agency default key active', 'seo-boster' ) : '' ); ?>" />
				</div>
				<div>
					<label class="seob-label" for="cu-px-key"><?php esc_html_e( 'Pexels Key (optional)', 'seo-boster' ); ?></label>
					<input id="cu-px-key" type="password" name="pexels_key" class="seob-input" value="" placeholder="<?php echo $img['pexels_last4'] ? esc_attr( 'Saved ...' . $img['pexels_last4'] ) : ''; ?>" />
				</div>
			</div>

			<div class="seob-actions" style="margin-top: 18px;">
				<button type="submit" class="seob-btn seob-btn-primary"><?php esc_html_e( 'Save Settings', 'seo-boster' ); ?></button>
				<button type="submit" name="test_ai" value="1" class="seob-btn seob-btn-ghost"><?php esc_html_e( 'Test AI Connection', 'seo-boster' ); ?></button>
			</div>
		</form>
		<?php
	}
}
