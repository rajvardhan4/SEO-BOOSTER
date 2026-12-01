<?php
/**
 * 1-Click Snapshot Backup & Rollback Manager.
 *
 * Automatically saves a complete pre-modification snapshot of any post
 * (post fields, featured image, Elementor JSON, ACF custom fields,
 * page template/Divi layout meta, Yoast & Rank Math postmeta) before optimization
 * or bulk updates, enabling instant 1-click single-step or master restore.
 *
 * @package SEO_Boster
 */

defined( 'ABSPATH' ) || exit;

class SEOB_Backup_Manager {

	const META_KEY          = '_seob_backup_snapshot';
	const ORIGINAL_META_KEY = '_seob_cu_original_snapshot';

	/**
	 * Build a complete snapshot array for a post.
	 *
	 * @param int $post_id Target post ID.
	 * @return array|false Snapshot payload or false if post missing.
	 */
	private static function capture_snapshot( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}

		$post_id = (int) $post->ID;

		// 1. Core Post Data.
		$core = array(
			'post_title'   => $post->post_title,
			'post_content' => $post->post_content,
			'post_excerpt' => $post->post_excerpt,
			'post_status'  => $post->post_status,
			'post_name'    => $post->post_name,
		);

		// 2. SEO, Media & Layout Postmeta.
		$seo_meta = array(
			'rank_math_title'         => get_post_meta( $post_id, 'rank_math_title', true ),
			'rank_math_description'   => get_post_meta( $post_id, 'rank_math_description', true ),
			'rank_math_focus_keyword' => get_post_meta( $post_id, 'rank_math_focus_keyword', true ),
			'rank_math_robots'        => get_post_meta( $post_id, 'rank_math_robots', true ),
			'_yoast_wpseo_title'      => get_post_meta( $post_id, '_yoast_wpseo_title', true ),
			'_yoast_wpseo_metadesc'   => get_post_meta( $post_id, '_yoast_wpseo_metadesc', true ),
			'_yoast_wpseo_focuskw'    => get_post_meta( $post_id, '_yoast_wpseo_focuskw', true ),
			'seo_title'               => get_post_meta( $post_id, 'seo_title', true ),
			'meta_desc'               => get_post_meta( $post_id, 'meta_desc', true ),
			'_seob_ap_keyword'        => get_post_meta( $post_id, '_seob_ap_keyword', true ),
			'_thumbnail_id'           => get_post_meta( $post_id, '_thumbnail_id', true ),
			'_wp_page_template'       => get_post_meta( $post_id, '_wp_page_template', true ),
			'_et_pb_page_layout'      => get_post_meta( $post_id, '_et_pb_page_layout', true ),
			'_et_pb_show_title'       => get_post_meta( $post_id, '_et_pb_show_title', true ),
		);

		// 3. Raw Elementor JSON (kept raw to preserve exact builder layout).
		$elementor_data = get_post_meta( $post_id, '_elementor_data', true );

		// 4. ACF & Custom Photo Fields (store raw DB values where available + formatted fallback).
		$acf_fields = array();
		$acf_raw    = array();
		if ( function_exists( 'get_fields' ) ) {
			$acf_data = get_fields( $post_id, false );
			if ( is_array( $acf_data ) ) {
				$acf_fields = $acf_data;
			}
		}

		$all_meta = get_post_meta( $post_id );
		if ( is_array( $all_meta ) ) {
			foreach ( $all_meta as $mk => $vals ) {
				if ( in_array( $mk, array( self::META_KEY, self::ORIGINAL_META_KEY, '_elementor_data', '_elementor_css', '_edit_lock', '_edit_last' ), true ) ) {
					continue;
				}
				if ( isset( $all_meta[ '_' . $mk ] )
					|| ( class_exists( 'SEOB_AP_Schema' ) && isset( SEOB_AP_Schema::fields()[ $mk ] ) )
					|| preg_match( '/(_image|photo|banner_img|hero_img)$/i', $mk ) ) {
					$acf_raw[ $mk ] = get_post_meta( $post_id, $mk, true );
				}
			}
		}

		return array(
			'seq'            => uniqid( '', true ),
			'timestamp'      => current_time( 'timestamp' ),
			'date_time'      => current_time( 'mysql' ),
			'user_id'        => get_current_user_id(),
			'core'           => $core,
			'seo_meta'       => $seo_meta,
			'elementor_data' => is_string( $elementor_data ) ? $elementor_data : '',
			'acf_fields'     => $acf_fields,
			'acf_raw'        => $acf_raw,
		);
	}

	/**
	 * Apply a captured snapshot array onto a post.
	 *
	 * @param int   $post_id  Post ID.
	 * @param array $snapshot Snapshot payload.
	 * @return true|WP_Error
	 */
	private static function apply_snapshot( $post_id, array $snapshot ) {
		$post_id = (int) $post_id;
		if ( empty( $snapshot['core'] ) ) {
			return new WP_Error( 'seob_no_snapshot', __( 'No rollback snapshot found for this page.', 'seo-boster' ) );
		}

		// 1. Restore Core Post Data.
		$update_args = array(
			'ID'           => $post_id,
			'post_title'   => $snapshot['core']['post_title'],
			'post_content' => $snapshot['core']['post_content'],
			'post_excerpt' => $snapshot['core']['post_excerpt'],
			'post_status'  => $snapshot['core']['post_status'],
		);
		$updated = wp_update_post( wp_slash( $update_args ), true );
		if ( is_wp_error( $updated ) ) {
			return $updated;
		}

		// 2. Restore SEO, Thumbnail & Layout Postmeta.
		if ( ! empty( $snapshot['seo_meta'] ) && is_array( $snapshot['seo_meta'] ) ) {
			foreach ( $snapshot['seo_meta'] as $meta_key => $meta_val ) {
				if ( '' === $meta_val || false === $meta_val || null === $meta_val ) {
					delete_post_meta( $post_id, $meta_key );
				} else {
					update_post_meta( $post_id, $meta_key, $meta_val );
				}
			}
		}

		// 3. Restore Elementor Data if present in snapshot.
		if ( isset( $snapshot['elementor_data'] ) && '' !== $snapshot['elementor_data'] ) {
			update_post_meta( $post_id, '_elementor_data', wp_slash( $snapshot['elementor_data'] ) );
			delete_post_meta( $post_id, '_elementor_css' );
			if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			}
		}

		// 4. Restore ACF Fields (prefer raw postmeta values so image IDs & URLs match exact original types).
		if ( ! empty( $snapshot['acf_raw'] ) && is_array( $snapshot['acf_raw'] ) ) {
			foreach ( $snapshot['acf_raw'] as $f_key => $f_val ) {
				update_post_meta( $post_id, $f_key, $f_val );
			}
		} elseif ( ! empty( $snapshot['acf_fields'] ) && is_array( $snapshot['acf_fields'] ) && function_exists( 'update_field' ) ) {
			foreach ( $snapshot['acf_fields'] as $f_key => $f_val ) {
				update_field( $f_key, $f_val, $post_id );
			}
		}

		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'remove_static_resources' ) ) {
			ET_Core_PageResource::remove_static_resources( (string) $post_id, 'all' );
		}
		clean_post_cache( $post_id );
		update_post_meta( $post_id, '_seob_last_rollback', current_time( 'mysql' ) );

		return true;
	}

	/**
	 * Create an automatic rollback snapshot for a post.
	 *
	 * @param int  $post_id           Target post ID.
	 * @param bool $preserve_original Also store pristine original snapshot if none exists yet.
	 * @return bool True if snapshot was saved.
	 */
	public static function create_snapshot( $post_id, $preserve_original = false ) {
		$snapshot = self::capture_snapshot( $post_id );
		if ( ! is_array( $snapshot ) ) {
			return false;
		}
		$post_id = (int) $post_id;
		$saved   = (bool) update_post_meta( $post_id, self::META_KEY, $snapshot );

		if ( $preserve_original && ! self::has_original_snapshot( $post_id ) ) {
			update_post_meta( $post_id, self::ORIGINAL_META_KEY, $snapshot );
		}
		return $saved;
	}

	/**
	 * Perform a 1-click restore from latest or pristine original snapshot.
	 *
	 * @param int  $post_id      Post ID to restore.
	 * @param bool $use_original Restore pristine original snapshot instead of latest step.
	 * @return bool|WP_Error True on success, WP_Error on failure.
	 */
	public static function rollback( $post_id, $use_original = false ) {
		$post_id  = (int) $post_id;
		$snapshot = $use_original ? get_post_meta( $post_id, self::ORIGINAL_META_KEY, true ) : false;
		if ( ! is_array( $snapshot ) || empty( $snapshot['core'] ) ) {
			$snapshot = get_post_meta( $post_id, self::META_KEY, true );
		}
		if ( ! is_array( $snapshot ) || empty( $snapshot['core'] ) ) {
			return new WP_Error( 'seob_no_snapshot', __( 'No rollback snapshot found for this page.', 'seo-boster' ) );
		}
		return self::apply_snapshot( $post_id, $snapshot );
	}

	/**
	 * Check if a post has an active rollback snapshot.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function has_snapshot( $post_id ) {
		$snapshot = get_post_meta( (int) $post_id, self::META_KEY, true );
		return is_array( $snapshot ) && ! empty( $snapshot['timestamp'] );
	}

	/**
	 * Check if a post has a pristine original snapshot.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function has_original_snapshot( $post_id ) {
		$snapshot = get_post_meta( (int) $post_id, self::ORIGINAL_META_KEY, true );
		return is_array( $snapshot ) && ! empty( $snapshot['timestamp'] );
	}

	/**
	 * Clear pristine original marker when a single rollback already restored the exact original timestamp.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function maybe_clear_original_after_single_rollback( $post_id ) {
		$post_id = (int) $post_id;
		$orig    = get_post_meta( $post_id, self::ORIGINAL_META_KEY, true );
		$latest  = get_post_meta( $post_id, self::META_KEY, true );
		if ( is_array( $orig ) && is_array( $latest ) && isset( $orig['seq'], $latest['seq'] ) && $orig['seq'] === $latest['seq'] ) {
			delete_post_meta( $post_id, self::ORIGINAL_META_KEY );
		}
	}

	/**
	 * Find all post IDs that have a Content Updater pristine original snapshot.
	 *
	 * @return int[]
	 */
	public static function original_snapshot_post_ids() {
		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s",
					self::ORIGINAL_META_KEY
				)
			);
			return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
		}
		// Lightweight CLI test fallback when $wpdb is not initialized.
		$out = array();
		if ( ! empty( $GLOBALS['_postmeta'] ) && is_array( $GLOBALS['_postmeta'] ) ) {
			foreach ( $GLOBALS['_postmeta'] as $pid => $meta ) {
				if ( isset( $meta[ self::ORIGINAL_META_KEY ] ) ) {
					$out[] = (int) $pid;
				}
			}
		}
		return $out;
	}

	/**
	 * Restore every post modified by Content & Image Updater back to its pristine original state.
	 *
	 * @return int Count of posts restored.
	 */
	public static function restore_all_originals() {
		$ids      = self::original_snapshot_post_ids();
		$restored = 0;

		foreach ( $ids as $pid ) {
			if ( ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}
			$res = self::rollback( $pid, true );
			if ( true === $res ) {
				delete_post_meta( $pid, self::ORIGINAL_META_KEY );
				delete_post_meta( $pid, self::META_KEY );
				delete_post_meta( $pid, '_seob_cu_updated' );
				++$restored;
			}
		}
		return $restored;
	}

	/**
	 * Get formatted date/time info of a snapshot.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function get_snapshot_info( $post_id ) {
		$snapshot = get_post_meta( (int) $post_id, self::META_KEY, true );
		if ( ! is_array( $snapshot ) || empty( $snapshot['timestamp'] ) ) {
			return '';
		}
		return sprintf( __( 'Backup from %s', 'seo-boster' ), date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $snapshot['timestamp'] ) );
	}
}
