<?php
/**
 * Existing Design Protection, Non-Destructive Visual Tweaks & Bulk Color/Layout Editor.
 *
 * Ensures existing site designs stay untouched on install while giving the SEO team
 * safe, optional tools inside Content & Image Updater to adjust colors, typography,
 * buttons, page templates, Divi layouts, or custom CSS whenever a client asks for changes.
 *
 * @package SEO_Boster
 */

defined( 'ABSPATH' ) || exit;

class SEOB_CU_Designer {

	const OPTION = 'seob_cu_design_tweaks';

	public static function hooks() {
		add_filter( 'body_class', array( __CLASS__, 'filter_body_class' ) );
		add_action( 'wp_head', array( __CLASS__, 'render_front_tweaks' ), 120 );
	}

	/* ==================================================================
	 * Active Site Design Detection
	 * ================================================================== */

	/**
	 * Detect what design/template currently renders posts of $post_type and whether
	 * SEO Boster's Area Pages template override is active.
	 *
	 * @param string $post_type Post type slug.
	 * @return array
	 */
	public static function detect_active_design( $post_type = 'areas-we-serve' ) {
		$ap_design       = class_exists( 'SEOB_AP_Design' ) ? SEOB_AP_Design::settings() : array( 'mode' => 'existing', 'divi_template' => 0, 'el_template' => 0 );
		$ap_mode         = isset( $ap_design['mode'] ) ? (string) $ap_design['mode'] : 'existing';
		$theme           = function_exists( 'wp_get_theme' ) ? wp_get_theme()->get( 'Name' ) : 'WordPress Theme';
		$has_divi        = class_exists( 'SEOB_AP_Design' ) && SEOB_AP_Design::has_divi();
		$has_el          = class_exists( 'SEOB_AP_Design' ) && SEOB_AP_Design::has_elementor();
		$area_pt         = class_exists( 'SEOB_AP_Schema' ) ? SEOB_AP_Schema::POST_TYPE : 'areas-we-serve';
		$plugin_override = ( $post_type === $area_pt && 'existing' !== $ap_mode );

		$divi_tb_body_ids = array();
		$divi_tb_names    = array();
		if ( $has_divi ) {
			$tpls = get_posts(
				array(
					'post_type'      => 'et_template',
					'post_status'    => 'publish',
					'posts_per_page' => 50,
					'fields'         => 'ids',
				)
			);
			foreach ( $tpls as $tid ) {
				if ( '1' !== (string) get_post_meta( $tid, '_et_enabled', true ) ) {
					continue;
				}
				$use_on  = (array) get_post_meta( $tid, '_et_use_on', false );
				$is_def  = '1' === (string) get_post_meta( $tid, '_et_default', true );
				$matches = false;
				foreach ( $use_on as $cond ) {
					if ( false !== strpos( (string) $cond, 'post_type:' . $post_type ) || ( 'page' === $post_type && false !== strpos( (string) $cond, 'singular:post_type:page' ) ) ) {
						$matches = true;
						break;
					}
				}
				if ( $matches || ( $is_def && empty( $divi_tb_body_ids ) ) ) {
					$body_id = (int) get_post_meta( $tid, '_et_body_layout_id', true );
					if ( $body_id > 0 && '1' === (string) get_post_meta( $tid, '_et_body_layout_enabled', true ) ) {
						$divi_tb_body_ids[] = $body_id;
						$divi_tb_names[]    = get_the_title( $tid );
					}
				}
			}
		}

		$el_tpl_id   = 0;
		$el_tpl_name = '';
		if ( $has_el ) {
			$el_tpls = get_posts(
				array(
					'post_type'      => 'elementor_library',
					'post_status'    => 'publish',
					'posts_per_page' => 50,
					'fields'         => 'ids',
				)
			);
			foreach ( $el_tpls as $eid ) {
				$conds = (array) get_post_meta( $eid, '_elementor_conditions', true );
				foreach ( $conds as $c ) {
					if ( false !== strpos( (string) $c, 'singular/' . $post_type ) ) {
						$el_tpl_id   = (int) $eid;
						$el_tpl_name = get_the_title( $eid );
						break 2;
					}
				}
			}
		}

		if ( $plugin_override && 'builtin' === $ap_mode ) {
			$label      = __( 'SEO Boster Built-in Layout (Template Override Active)', 'seo-boster' );
			$detail     = __( 'Area Pages is currently overriding your site template with SEO Boster\'s built-in layout.', 'seo-boster' );
			$edit_url   = admin_url( 'admin.php?page=seo-boster-area-pages&tab=layout' );
			$edit_label = __( 'Edit Built-in Layout', 'seo-boster' );
		} elseif ( ! empty( $divi_tb_names ) ) {
			$label      = sprintf( __( 'Divi Theme Builder (%s)', 'seo-boster' ), implode( ', ', array_unique( $divi_tb_names ) ) );
			$detail     = __( 'Your site\'s active Divi Theme Builder template controls these pages and stays intact.', 'seo-boster' );
			$edit_url   = admin_url( 'admin.php?page=et_theme_builder' );
			$edit_label = __( 'Open Divi Theme Builder', 'seo-boster' );
		} elseif ( $el_tpl_id ) {
			$label      = sprintf( __( 'Elementor Pro Template (%s)', 'seo-boster' ), $el_tpl_name );
			$detail     = __( 'Your site\'s active Elementor Single template controls these pages and stays intact.', 'seo-boster' );
			$edit_url   = admin_url( 'post.php?post=' . $el_tpl_id . '&action=elementor' );
			$edit_label = __( 'Edit Elementor Template', 'seo-boster' );
		} elseif ( $has_divi ) {
			$label      = sprintf( __( 'Divi Theme & Builder (%s)', 'seo-boster' ), $theme );
			$detail     = __( 'Pages render with your site\'s existing Divi design (kept untouched).', 'seo-boster' );
			$edit_url   = admin_url( 'admin.php?page=et_theme_builder' );
			$edit_label = __( 'Open Divi Theme Builder', 'seo-boster' );
		} elseif ( $has_el ) {
			$label      = sprintf( __( 'Elementor + %s', 'seo-boster' ), $theme );
			$detail     = __( 'Pages render with your site\'s existing Elementor / theme design (kept untouched).', 'seo-boster' );
			$edit_url   = admin_url( 'edit.php?post_type=elementor_library&tabs_group=theme' );
			$edit_label = __( 'Open Elementor Templates', 'seo-boster' );
		} else {
			$label      = sprintf( __( 'Active Theme: %s', 'seo-boster' ), $theme );
			$detail     = __( 'Pages render using your active WordPress theme template (kept untouched).', 'seo-boster' );
			$edit_url   = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ? admin_url( 'site-editor.php' ) : admin_url( 'customize.php' );
			$edit_label = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ? __( 'Open Site Editor', 'seo-boster' ) : __( 'Open Theme Customizer', 'seo-boster' );
		}

		return array(
			'label'            => $label,
			'detail'           => $detail,
			'edit_url'         => $edit_url,
			'edit_label'       => $edit_label,
			'plugin_override'  => $plugin_override,
			'override_mode'    => $ap_mode,
			'has_divi'         => $has_divi,
			'has_elementor'    => $has_el,
			'divi_tb_body_ids' => array_values( array_unique( $divi_tb_body_ids ) ),
		);
	}

	/* ==================================================================
	 * Non-Destructive Design & Style Tweaks (Off by default)
	 * ================================================================== */

	public static function defaults() {
		$area = class_exists( 'SEOB_AP_Schema' ) ? SEOB_AP_Schema::POST_TYPE : 'areas-we-serve';
		return array(
			'on'               => 0,
			'post_types'       => array( $area, 'page' ),
			'post_ids'         => '',
			'heading_color'    => '',
			'text_color'       => '',
			'link_color'       => '',
			'btn_bg'           => '',
			'btn_text'         => '',
			'btn_hover_bg'     => '',
			'h1_size'          => '',
			'h2_size'          => '',
			'body_size'        => '',
			'body_line_height' => '',
			'container_width'  => '',
			'section_padding'  => '',
			'btn_radius'       => '',
			'img_radius'       => '',
			'hide_title'       => 0,
			'custom_css'       => '',
		);
	}

	public static function tweaks() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function save_tweaks( array $input ) {
		$clean_px = static function ( $val, $min, $max ) {
			$v = trim( (string) $val );
			if ( '' === $v || ! is_numeric( $v ) ) {
				return '';
			}
			$n = (int) $v;
			return ( $n >= $min && $n <= $max ) ? (string) $n : '';
		};
		$clean_num = static function ( $val, $min, $max ) {
			$v = trim( (string) $val );
			if ( '' === $v || ! is_numeric( $v ) ) {
				return '';
			}
			$f = (float) $v;
			return ( $f >= $min && $f <= $max ) ? (string) $f : '';
		};
		$clean_hex = static function ( $val ) {
			$h = sanitize_hex_color( trim( (string) $val ) );
			return $h ? $h : '';
		};

		$pts = isset( $input['post_types'] ) && is_array( $input['post_types'] )
			? array_values( array_unique( array_filter( array_map( 'sanitize_key', $input['post_types'] ) ) ) )
			: array();

		$ids_raw = isset( $input['post_ids'] ) ? (string) $input['post_ids'] : '';
		$ids_arr = array_values( array_unique( array_filter( array_map( 'absint', preg_split( '/[\s,]+/', $ids_raw ) ) ) ) );

		$css = isset( $input['custom_css'] ) ? wp_strip_all_tags( (string) $input['custom_css'] ) : '';
		$css = preg_replace( '/@import\b[^;]*;?/i', '', $css );
		$css = preg_replace( '/expression\s*\(|javascript\s*:/i', '', $css );

		$data = array(
			'on'               => ! empty( $input['on'] ) ? 1 : 0,
			'post_types'       => $pts,
			'post_ids'         => implode( ', ', $ids_arr ),
			'heading_color'    => $clean_hex( $input['heading_color'] ?? '' ),
			'text_color'       => $clean_hex( $input['text_color'] ?? '' ),
			'link_color'       => $clean_hex( $input['link_color'] ?? '' ),
			'btn_bg'           => $clean_hex( $input['btn_bg'] ?? '' ),
			'btn_text'         => $clean_hex( $input['btn_text'] ?? '' ),
			'btn_hover_bg'     => $clean_hex( $input['btn_hover_bg'] ?? '' ),
			'h1_size'          => $clean_px( $input['h1_size'] ?? '', 18, 96 ),
			'h2_size'          => $clean_px( $input['h2_size'] ?? '', 14, 72 ),
			'body_size'        => $clean_px( $input['body_size'] ?? '', 11, 32 ),
			'body_line_height' => $clean_num( $input['body_line_height'] ?? '', 1.0, 3.0 ),
			'container_width'  => $clean_px( $input['container_width'] ?? '', 640, 1920 ),
			'section_padding'  => $clean_px( $input['section_padding'] ?? '', 0, 220 ),
			'btn_radius'       => $clean_px( $input['btn_radius'] ?? '', 0, 100 ),
			'img_radius'       => $clean_px( $input['img_radius'] ?? '', 0, 100 ),
			'hide_title'       => ! empty( $input['hide_title'] ) ? 1 : 0,
			'custom_css'       => trim( $css ),
		);

		update_option( self::OPTION, $data, false );
		return $data;
	}

	public static function reset_tweaks() {
		delete_option( self::OPTION );
	}

	/**
	 * Build scoped CSS string from saved tweaks.
	 *
	 * @param array $t Saved tweaks.
	 * @return string
	 */
	public static function build_tweaks_css( array $t ) {
		if ( empty( $t['on'] ) ) {
			return '';
		}
		$root  = 'body.seob-cu-styled';
		$rules = array();

		if ( '' !== $t['heading_color'] ) {
			$rules[] = "{$root} :is(h1,h2,h3,h4,.et_pb_text h1,.et_pb_text h2,.et_pb_text h3,.elementor-heading-title){color:{$t['heading_color']} !important;}";
		}
		if ( '' !== $t['h1_size'] ) {
			$rules[] = "{$root} :is(h1,.et_pb_text h1,.elementor-widget-heading h1.elementor-heading-title){font-size:{$t['h1_size']}px !important;}";
		}
		if ( '' !== $t['h2_size'] ) {
			$rules[] = "{$root} :is(h2,.et_pb_text h2,.elementor-widget-heading h2.elementor-heading-title){font-size:{$t['h2_size']}px !important;}";
		}
		if ( '' !== $t['text_color'] ) {
			$rules[] = "{$root} :is(.entry-content p,.entry-content li,.et_pb_text,.et_pb_text p,.et_pb_text li,.elementor-text-editor,.elementor-text-editor p,.seob-area p){color:{$t['text_color']} !important;}";
		}
		if ( '' !== $t['body_size'] || '' !== $t['body_line_height'] ) {
			$decl = '';
			if ( '' !== $t['body_size'] ) {
				$decl .= "font-size:{$t['body_size']}px !important;";
			}
			if ( '' !== $t['body_line_height'] ) {
				$decl .= "line-height:{$t['body_line_height']} !important;";
			}
			$rules[] = "{$root} :is(.entry-content p,.entry-content li,.et_pb_text,.et_pb_text p,.et_pb_text li,.elementor-text-editor,.elementor-text-editor p){{$decl}}";
		}
		if ( '' !== $t['link_color'] ) {
			$rules[] = "{$root} :is(.entry-content,.et-l--body,.elementor) a:not(.et_pb_button):not(.elementor-button):not(.wp-block-button__link):not([class*=\"dnxte\"] a){color:{$t['link_color']} !important;}";
		}

		$btn_decl = '';
		if ( '' !== $t['btn_bg'] ) {
			$btn_decl .= "background-color:{$t['btn_bg']} !important;background-image:none !important;border-color:{$t['btn_bg']} !important;";
		}
		if ( '' !== $t['btn_text'] ) {
			$btn_decl .= "color:{$t['btn_text']} !important;";
		}
		if ( '' !== $t['btn_radius'] ) {
			$btn_decl .= "border-radius:{$t['btn_radius']}px !important;";
		}
		$btn_sel = "{$root} :is(.et_pb_button,.elementor-button,.wp-block-button__link,[class*=\"dnxte\"] a[href],.seob-area-btn)";
		if ( '' !== $btn_decl ) {
			$rules[] = "{$btn_sel}{{$btn_decl}}";
		}
		if ( '' !== $t['btn_hover_bg'] ) {
			$rules[] = "{$btn_sel}:is(:hover,:focus-visible){background-color:{$t['btn_hover_bg']} !important;border-color:{$t['btn_hover_bg']} !important;}";
		}

		if ( '' !== $t['container_width'] ) {
			$rules[] = "{$root} :is(.et_pb_row,.elementor-section > .elementor-container,.seob-area-wrap){max-width:{$t['container_width']}px !important;}";
		}
		if ( '' !== $t['section_padding'] ) {
			$rules[] = "{$root} :is(.et_pb_section,.elementor-section,.seob-sec){padding-top:{$t['section_padding']}px !important;padding-bottom:{$t['section_padding']}px !important;}";
		}
		if ( '' !== $t['img_radius'] ) {
			$rules[] = "{$root} :is(.et_pb_image_wrap,.et_pb_image_wrap img,.elementor-image img,.entry-content img,.seob-area img){border-radius:{$t['img_radius']}px !important;}";
		}
		if ( ! empty( $t['hide_title'] ) ) {
			$rules[] = "{$root} :is(.entry-header .entry-title,.et_post_meta_wrapper h1.entry-title,.page-header .page-title){display:none !important;}";
		}
		if ( '' !== $t['custom_css'] ) {
			$rules[] = $t['custom_css'];
		}

		return implode( "\n", $rules );
	}

	/**
	 * Check whether saved design tweaks apply to the current singular request.
	 *
	 * @param array $t Saved tweaks.
	 * @return bool
	 */
	private static function should_apply_front( array $t ) {
		if ( is_admin() || ! is_singular() || empty( $t['on'] ) ) {
			return false;
		}
		$post_id   = get_queried_object_id();
		$post_type = get_post_type( $post_id );
		$ids       = array_filter( array_map( 'absint', preg_split( '/[\s,]+/', (string) $t['post_ids'] ) ) );

		if ( ! empty( $ids ) ) {
			return in_array( (int) $post_id, $ids, true );
		}
		if ( ! empty( $t['post_types'] ) && is_array( $t['post_types'] ) ) {
			return in_array( '__all__', $t['post_types'], true ) || in_array( $post_type, $t['post_types'], true );
		}
		return false;
	}

	/**
	 * Add scoping body class when tweaks are enabled on the current page.
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public static function filter_body_class( $classes ) {
		$t = self::tweaks();
		if ( self::should_apply_front( $t ) && '' !== self::build_tweaks_css( $t ) ) {
			$classes[] = 'seob-cu-styled';
		}
		return $classes;
	}

	/**
	 * Print optional design tweaks on matching singular frontend pages only when enabled.
	 */
	public static function render_front_tweaks() {
		$t = self::tweaks();
		if ( ! self::should_apply_front( $t ) ) {
			return;
		}
		$css = self::build_tweaks_css( $t );
		if ( '' === $css ) {
			return;
		}
		echo "\n<style id=\"seob-cu-design-tweaks\">\n" . wp_strip_all_tags( $css ) . "\n</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS sanitized on save and tags stripped here.
	}

	/* ==================================================================
	 * Bulk Color Swapper & Builder Layout / Template Updater
	 * ================================================================== */

	/**
	 * Extract non-neutral brand hex colors used across existing pages & Theme Builder templates.
	 *
	 * @param string $post_type Post type slug.
	 * @return array [ '#hex' => int_count ]
	 */
	public static function scan_colors( $post_type ) {
		$counts = array();
		$add    = static function ( $text ) use ( &$counts ) {
			if ( ! is_string( $text ) || '' === $text ) {
				return;
			}
			if ( preg_match_all( '/#[0-9a-fA-F]{6}\b/', $text, $m ) ) {
				foreach ( $m[0] as $hex ) {
					$hex = strtolower( $hex );
					if ( class_exists( 'SEOB_AP_Design' ) && SEOB_AP_Design::is_neutral( $hex ) ) {
						continue;
					}
					$counts[ $hex ] = isset( $counts[ $hex ] ) ? $counts[ $hex ] + 1 : 1;
				}
			}
		};

		$posts = get_posts(
			array(
				'post_type'      => sanitize_key( $post_type ),
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 80,
			)
		);
		foreach ( $posts as $p ) {
			$add( $p->post_content );
			$el = get_post_meta( $p->ID, '_elementor_data', true );
			if ( is_string( $el ) && '' !== $el ) {
				$add( $el );
			}
		}

		$info = self::detect_active_design( $post_type );
		foreach ( $info['divi_tb_body_ids'] as $bid ) {
			$add( (string) get_post_field( 'post_content', $bid ) );
		}

		arsort( $counts );
		return array_slice( $counts, 0, 12, true );
	}

	/**
	 * Bulk swap hex colors on existing pages (and optionally active Divi Theme Builder body templates)
	 * with pre-update Snapshot backup for 1-click rollback.
	 *
	 * @param int[]  $post_ids   Post IDs.
	 * @param array  $color_map  ['#old' => '#new'].
	 * @param bool   $include_tb Also update active Divi Theme Builder body layouts?
	 * @param string $post_type  Target post type.
	 * @return int Number of pages/templates updated.
	 */
	public static function swap_colors( array $post_ids, array $color_map, $include_tb = false, $post_type = '' ) {
		$clean_map = array();
		foreach ( $color_map as $old => $new ) {
			$o = sanitize_hex_color( $old );
			$n = sanitize_hex_color( $new );
			if ( $o && $n && strtolower( $o ) !== strtolower( $n ) ) {
				$clean_map[ strtolower( $o ) ] = strtolower( $n );
			}
		}
		if ( empty( $clean_map ) ) {
			return 0;
		}

		$replace_colors = static function ( $str ) use ( $clean_map ) {
			if ( ! is_string( $str ) || '' === $str ) {
				return $str;
			}
			// Token-safe two-pass replacement so swapped colors never collide with each other.
			$tokens = array();
			$i      = 0;
			foreach ( $clean_map as $old => $new ) {
				$tok            = '__SEOB_CLR_' . ( $i++ ) . '__';
				$tokens[ $tok ] = $new;
				$str            = str_ireplace( $old, $tok, $str );
			}
			return str_replace( array_keys( $tokens ), array_values( $tokens ), $str );
		};

		$updated = 0;
		$targets = array_values( array_unique( array_filter( array_map( 'absint', $post_ids ) ) ) );

		if ( $include_tb && '' !== $post_type ) {
			$info = self::detect_active_design( $post_type );
			foreach ( $info['divi_tb_body_ids'] as $bid ) {
				if ( ! in_array( $bid, $targets, true ) ) {
					$targets[] = $bid;
				}
			}
		}

		foreach ( $targets as $pid ) {
			$post = get_post( $pid );
			if ( ! $post || ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}

			$new_content = $replace_colors( (string) $post->post_content );
			$el_raw      = (string) get_post_meta( $pid, '_elementor_data', true );
			$new_el      = '' !== $el_raw ? $replace_colors( $el_raw ) : '';

			if ( $new_content === $post->post_content && $new_el === $el_raw ) {
				continue;
			}

			SEOB_Backup_Manager::create_snapshot( $pid, true );

			if ( $new_content !== $post->post_content ) {
				wp_update_post(
					array(
						'ID'           => $pid,
						'post_content' => wp_slash( $new_content ),
					)
				);
			}
			if ( '' !== $new_el && $new_el !== $el_raw ) {
				$decoded = json_decode( $new_el, true );
				if ( is_array( $decoded ) ) {
					update_post_meta( $pid, '_elementor_data', wp_slash( $new_el ) );
					delete_post_meta( $pid, '_elementor_css' );
				}
			}

			if ( 'et_body_layout' !== $post->post_type ) {
				update_post_meta( $pid, '_seob_cu_updated', current_time( 'mysql' ) );
			}
			if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'remove_static_resources' ) ) {
				ET_Core_PageResource::remove_static_resources( (string) $pid, 'all' );
			}
			clean_post_cache( $pid );
			++$updated;
		}

		if ( $updated > 0 ) {
			if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			}
			if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'remove_static_resources' ) ) {
				ET_Core_PageResource::remove_static_resources( 'all', 'all' );
			}
		}

		return $updated;
	}

	/**
	 * Bulk apply WP Page Template or Divi Page Layout / Title visibility with Snapshot backup.
	 *
	 * @param int[]  $post_ids        Post IDs.
	 * @param string $wp_template     '' = no change, or template filename ('default', 'elementor_header_footer', etc.).
	 * @param string $divi_layout     '' = no change, or et_full_width_page / et_no_sidebar / et_right_sidebar.
	 * @param string $divi_show_title '' = no change, or 'on' / 'off'.
	 * @return int Updated count.
	 */
	public static function apply_layout_attributes( array $post_ids, $wp_template = '', $divi_layout = '', $divi_show_title = '' ) {
		if ( '' === $wp_template && '' === $divi_layout && '' === $divi_show_title ) {
			return 0;
		}

		$updated = 0;
		foreach ( $post_ids as $pid ) {
			$pid = (int) $pid;
			if ( ! $pid || ! get_post( $pid ) || ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}

			SEOB_Backup_Manager::create_snapshot( $pid, true );

			if ( '' !== $wp_template ) {
				if ( 'default' === $wp_template ) {
					delete_post_meta( $pid, '_wp_page_template' );
				} else {
					update_post_meta( $pid, '_wp_page_template', sanitize_text_field( $wp_template ) );
				}
			}
			if ( '' !== $divi_layout && in_array( $divi_layout, array( 'et_full_width_page', 'et_no_sidebar', 'et_right_sidebar', 'et_left_sidebar' ), true ) ) {
				update_post_meta( $pid, '_et_pb_page_layout', $divi_layout );
			}
			if ( '' !== $divi_show_title && in_array( $divi_show_title, array( 'on', 'off' ), true ) ) {
				update_post_meta( $pid, '_et_pb_show_title', $divi_show_title );
			}

			update_post_meta( $pid, '_seob_cu_updated', current_time( 'mysql' ) );
			clean_post_cache( $pid );
			++$updated;
		}

		return $updated;
	}
}
