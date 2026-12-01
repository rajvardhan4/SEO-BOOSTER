<?php
/**
 * Background Batch Queue for Existing Pages Content & Image Updater.
 *
 * Processes existing pages step-by-step via parallel AJAX workers and WP-Cron backup,
 * keeps anti-duplicate memory across pages in the batch, and provides 1-click full-batch rollback.
 *
 * @package SEO_Boster
 */

defined( 'ABSPATH' ) || exit;

class SEOB_CU_Jobs {

	const DB_VERSION = '1';
	const CRON_HOOK  = 'seob_cu_run_jobs';

	public static function jobs_table() {
		global $wpdb;
		return $wpdb->prefix . 'seob_cu_jobs';
	}

	public static function items_table() {
		global $wpdb;
		return $wpdb->prefix . 'seob_cu_items';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c  = $wpdb->get_charset_collate();
		$jt = self::jobs_table();
		$it = self::items_table();

		dbDelta(
			"CREATE TABLE {$jt} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(191) NOT NULL DEFAULT '',
			settings longtext NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'running',
			total int(11) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id)
		) {$c};"
		);

		dbDelta(
			"CREATE TABLE {$it} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			job_id bigint(20) unsigned NOT NULL DEFAULT 0,
			row_index int(11) unsigned NOT NULL DEFAULT 0,
			post_id bigint(20) unsigned NOT NULL DEFAULT 0,
			post_title varchar(191) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'pending',
			before_summary text NULL,
			after_summary text NULL,
			message text NULL,
			attempts int(11) unsigned NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY job_status (job_id,status)
		) {$c};"
		);

		update_option( 'seob_cu_db_version', self::DB_VERSION, false );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'seob_cu_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Queue a batch update job for a list of existing page IDs.
	 *
	 * @param string $name     Job label.
	 * @param int[]  $post_ids Target post IDs.
	 * @param array  $settings Job configuration.
	 * @return int Job ID.
	 */
	public static function create( $name, array $post_ids, array $settings ) {
		global $wpdb;
		$post_ids = array_values( array_unique( array_filter( array_map( 'absint', $post_ids ) ) ) );

		$wpdb->insert(
			self::jobs_table(),
			array(
				'name'       => sanitize_text_field( (string) $name ),
				'settings'   => wp_json_encode( $settings ),
				'status'     => 'running',
				'total'      => count( $post_ids ),
				'user_id'    => get_current_user_id(),
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%s' )
		);
		$job_id = (int) $wpdb->insert_id;

		foreach ( $post_ids as $idx => $pid ) {
			$title = get_the_title( $pid );
			$wpdb->insert(
				self::items_table(),
				array(
					'job_id'     => $job_id,
					'row_index'  => $idx,
					'post_id'    => $pid,
					'post_title' => $title ? wp_strip_all_tags( $title ) : ( '#' . $pid ),
					'status'     => 'pending',
					'updated_at' => current_time( 'mysql' ),
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s' )
			);
		}

		self::schedule();
		return $job_id;
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 60, self::CRON_HOOK );
		}
	}

	public static function job( $id ) {
		global $wpdb;
		$t   = self::jobs_table();
		$job = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $job ) {
			$job->settings = json_decode( (string) $job->settings, true );
		}
		return $job;
	}

	public static function jobs( $limit = 25 ) {
		global $wpdb;
		$t = self::jobs_table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT id, name, status, total, created_at FROM {$t} ORDER BY id DESC LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function items( $job_id ) {
		global $wpdb;
		$t = self::items_table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE job_id = %d ORDER BY row_index ASC", $job_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function counts( $job_id ) {
		global $wpdb;
		$t    = self::items_table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM {$t} WHERE job_id = %d GROUP BY status", $job_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out  = array( 'pending' => 0, 'working' => 0, 'done' => 0, 'failed' => 0, 'skipped' => 0, 'rolled_back' => 0 );
		foreach ( $rows as $r ) {
			$out[ $r->status ] = (int) $r->n;
		}
		$out['total']    = array_sum( $out );
		$out['finished'] = $out['done'] + $out['failed'] + $out['skipped'] + $out['rolled_back'];
		return $out;
	}

	public static function set_job_status( $job_id, $status ) {
		global $wpdb;
		$wpdb->update( self::jobs_table(), array( 'status' => $status ), array( 'id' => (int) $job_id ), array( '%s' ), array( '%d' ) );
	}

	private static function update_item( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql' );
		$wpdb->update( self::items_table(), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Claim the next pending item atomically and process it.
	 *
	 * @param int $job_id Job ID.
	 * @return array Progress payload.
	 */
	public static function step( $job_id ) {
		$job = self::job( $job_id );
		if ( ! $job ) {
			return array( 'error' => 'missing' );
		}
		if ( 'running' !== $job->status ) {
			return array( 'counts' => self::counts( $job_id ), 'status' => $job->status );
		}

		$item = self::claim( (int) $job_id );
		$last = null;
		if ( $item ) {
			ignore_user_abort( true );
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			$last = self::process_item( $job, $item );
		}

		$counts = self::counts( $job_id );
		$job    = self::job( $job_id );
		if ( 'running' === $job->status && 0 === $counts['pending'] + $counts['working'] ) {
			self::set_job_status( $job_id, 'finished' );
			$job->status = 'finished';
		}

		return array(
			'counts' => $counts,
			'status' => $item || 'running' !== $job->status ? $job->status : 'busy',
			'last'   => $last,
		);
	}

	/**
	 * Atomically claim next pending item.
	 *
	 * @param int $job_id Job ID.
	 * @return array|null
	 */
	private static function claim( $job_id ) {
		global $wpdb;
		$t = self::items_table();

		// Release stale working rows (e.g. if a request timed out after 4 minutes).
		$wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'pending' WHERE job_id = %d AND status = 'working' AND updated_at < %s", $job_id, gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 240 ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DateTime.CurrentTimeTimestamp.Requested

		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$t} WHERE job_id = %d AND status = 'pending' ORDER BY row_index ASC LIMIT 8", $job_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( $ids as $id ) {
			$won = $wpdb->query( $wpdb->prepare( "UPDATE {$t} SET status = 'working', attempts = attempts + 1, updated_at = %s WHERE id = %d AND status = 'pending'", current_time( 'mysql' ), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( 1 === (int) $won ) {
				return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			}
		}
		return null;
	}

	/**
	 * Execute update on one post item.
	 *
	 * @param object $job  Job object.
	 * @param array  $item Row array.
	 * @return array
	 */
	private static function process_item( $job, array $item ) {
		$settings    = is_array( $job->settings ) ? $job->settings : array();
		$post_id     = (int) $item['post_id'];
		$title       = (string) $item['post_title'];
		$used_opt    = 'seob_cu_used_' . (int) $job->id;
		$used_angles = get_option( $used_opt, array() );
		$used_angles = is_array( $used_angles ) ? $used_angles : array();

		$res = SEOB_CU_Transformer::process_post( $post_id, $settings, (int) $item['row_index'], (int) $job->total, $used_angles );

		if ( is_wp_error( $res ) ) {
			$fatal = in_array( $res->get_error_code(), array( 'seob_no_key', 'seob_no_images' ), true )
				|| ( is_array( $res->get_error_data() ) && in_array( (int) ( $res->get_error_data()['status'] ?? 0 ), array( 401, 403 ), true ) );
			$retry = ! $fatal && (int) $item['attempts'] < 3;

			self::update_item(
				$item['id'],
				array(
					'status'  => $retry ? 'pending' : 'failed',
					'message' => $res->get_error_message(),
				)
			);

			if ( $fatal || ( ! $retry && self::same_failures( (int) $job->id, $res->get_error_message() ) ) ) {
				self::set_job_status( (int) $job->id, 'paused' );
			}

			return array(
				'title'   => $title,
				'status'  => 'failed',
				'message' => $res->get_error_message(),
			);
		}

		if ( ! empty( $res['used_add'] ) && is_array( $res['used_add'] ) ) {
			$fresh_used  = get_option( $used_opt, array() );
			$fresh_used  = is_array( $fresh_used ) ? $fresh_used : array();
			$merged_used = array_slice( array_values( array_unique( array_merge( $fresh_used, $res['used_add'] ) ) ), -60 );
			update_option( $used_opt, $merged_used, false );
		}

		self::update_item(
			$item['id'],
			array(
				'status'         => 'done',
				'before_summary' => $res['before'],
				'after_summary'  => $res['after'],
				'message'        => __( 'Snapshot saved & page updated cleanly', 'seo-boster' ),
			)
		);

		return array(
			'title'  => $title,
			'status' => 'done',
		);
	}

	private static function same_failures( $job_id, $message ) {
		global $wpdb;
		$t    = self::items_table();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT status, message FROM {$t} WHERE job_id = %d AND status IN ('done','failed') ORDER BY updated_at DESC, id DESC LIMIT 3", $job_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( count( $rows ) < 3 ) {
			return false;
		}
		foreach ( $rows as $r ) {
			if ( 'failed' !== $r->status || $r->message !== $message ) {
				return false;
			}
		}
		return true;
	}

	public static function parallel() {
		$n = (int) get_option( 'seob_ap_parallel', 3 );
		// Keep up to 3 parallel workers so anti-duplicate heading memory updates smoothly.
		return max( 1, min( 4, $n ) );
	}

	/**
	 * WP-Cron fallback runner.
	 */
	public static function cron() {
		global $wpdb;
		$jt    = self::jobs_table();
		$ids   = $wpdb->get_col( "SELECT id FROM {$jt} WHERE status = 'running' ORDER BY id ASC" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$start = time();
		foreach ( $ids as $id ) {
			while ( time() - $start < 40 ) {
				$r = self::step( (int) $id );
				if ( empty( $r['last'] ) ) {
					break;
				}
			}
		}
		if ( $ids ) {
			wp_schedule_single_event( time() + 60, self::CRON_HOOK );
		}
	}

	public static function retry_failed( $job_id ) {
		global $wpdb;
		$wpdb->update( self::items_table(), array( 'status' => 'pending', 'attempts' => 0 ), array( 'job_id' => (int) $job_id, 'status' => 'failed' ) );
		self::set_job_status( $job_id, 'running' );
		self::schedule();
	}

	/**
	 * Rollback every updated page in a batch job back to its pre-job snapshot.
	 *
	 * @param int $job_id Job ID.
	 * @return int Count restored.
	 */
	public static function rollback_job( $job_id ) {
		$n = 0;
		foreach ( self::items( $job_id ) as $it ) {
			if ( $it->post_id && 'done' === $it->status && current_user_can( 'edit_post', $it->post_id ) ) {
				$res = SEOB_Backup_Manager::rollback( (int) $it->post_id );
				if ( true === $res ) {
					SEOB_Backup_Manager::maybe_clear_original_after_single_rollback( (int) $it->post_id );
					delete_post_meta( (int) $it->post_id, '_seob_cu_updated' );
					self::update_item( $it->id, array( 'status' => 'rolled_back', 'message' => __( 'Restored from pre-job snapshot', 'seo-boster' ) ) );
					++$n;
				}
			}
		}
		return $n;
	}

	/**
	 * Pause any running jobs and mark updated items as rolled back during Master Restore.
	 */
	public static function mark_all_rolled_back() {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}
		$jt = self::jobs_table();
		$it = self::items_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "UPDATE {$jt} SET status = 'paused' WHERE status = 'running'" );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "UPDATE {$it} SET status = 'rolled_back', message = %s, updated_at = %s WHERE status = 'done'", __( 'Restored via Master Restore Everything', 'seo-boster' ), current_time( 'mysql' ) ) );
	}
}
