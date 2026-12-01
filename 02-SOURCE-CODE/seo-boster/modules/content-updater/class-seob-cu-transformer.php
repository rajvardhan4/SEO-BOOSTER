<?php
/**
 * Non-Destructive Content Differentiator, Unique Image Swapper & Find/Replace Engine.
 *
 * Updates already-existing pages (ACF, Divi Builder, Elementor, Gutenberg/Classic HTML)
 * while preserving page builder styles, shortcode attributes, layouts, and URL slugs.
 *
 * @package SEO_Boster
 */

defined( 'ABSPATH' ) || exit;

class SEOB_CU_Transformer {

	/**
	 * Process a single existing post: snapshot -> rewrite content -> swap images -> calibrate SEO.
	 *
	 * @param int   $post_id     Target Post ID.
	 * @param array $settings    Job settings.
	 * @param int   $page_index  Zero-based index in the batch.
	 * @param int   $total_pages Total pages in the batch.
	 * @param array $used_angles Used headings/phrases from earlier pages (passed by ref).
	 * @return array|WP_Error ['before' => string, 'after' => string, 'used_add' => string[]]
	 */
	public static function process_post( $post_id, array $settings, $page_index, $total_pages, array &$used_angles = array() ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'seob_cu_missing', __( 'Page not found.', 'seo-boster' ) );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 240 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		// Measure Before state for reporting.
		$before_words = str_word_count( SEOB_CU_Analyzer::extract_plain_text( $post_id ) );
		$before_eval  = class_exists( 'SEOB_RankMath_Bridge' ) ? SEOB_RankMath_Bridge::evaluate_score( $post_id ) : array( 'score' => 0 );
		$before_score = isset( $before_eval['score'] ) ? (int) $before_eval['score'] : 0;

		// Always create a safety rollback snapshot (preserving first-ever pristine original) first!
		SEOB_Backup_Manager::create_snapshot( $post_id, true );

		$location = SEOB_CU_Analyzer::infer_location( $post_id );
		$city     = $location ? trim( strtok( $location, ',' ) ) : '';
		$service  = SEOB_CU_Analyzer::infer_service( $post_id, $location );
		$keyword  = ! empty( $settings['keywords'][ $post_id ] ) ? sanitize_text_field( $settings['keywords'][ $post_id ] ) : SEOB_CU_Analyzer::infer_keyword( $post_id );
		$business = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$storage  = SEOB_CU_Analyzer::detect_storage( $post_id );

		$content_mode = isset( $settings['content_mode'] ) ? (string) $settings['content_mode'] : 'none';
		$image_mode   = isset( $settings['image_mode'] ) ? (string) $settings['image_mode'] : 'none';
		$changes_made = array();
		$new_used     = array();
		$ai_seo       = array();

		// 1. Rewrite / Differentiate Content if requested.
		if ( 'none' !== $content_mode ) {
			if ( ! SEOB_AP_AI::has_key() ) {
				return new WP_Error( 'seob_no_key', __( 'No AI API key configured. Open Settings tab (or Area Pages > AI & images) to save an API key.', 'seo-boster' ) );
			}

			$ctx = array(
				'post_id'       => (int) $post_id,
				'title'         => $post->post_title,
				'business'      => $business,
				'service'       => $service,
				'location'      => $location,
				'city'          => $city,
				'keyword'       => $keyword,
				'content_mode'  => $content_mode,
				'custom_prompt' => isset( $settings['custom_prompt'] ) ? (string) $settings['custom_prompt'] : '',
				'page_index'    => (int) $page_index,
				'used_angles'   => $used_angles,
			);

			$rewritten_slots = 0;

			// ACF fields layer (if primary or has ACF text fields).
			if ( $storage['acf'] ) {
				$acf_res = self::rewrite_acf_fields( $post_id, $ctx );
				if ( is_wp_error( $acf_res ) ) {
					return $acf_res;
				}
				$rewritten_slots += (int) $acf_res['count'];
				$new_used         = array_merge( $new_used, $acf_res['headings'] );
				if ( ! empty( $acf_res['seo_title'] ) ) {
					$ai_seo['title'] = $acf_res['seo_title'];
				}
				if ( ! empty( $acf_res['meta_desc'] ) ) {
					$ai_seo['desc'] = $acf_res['meta_desc'];
				}
			}

			// Page builder / editor post_content layer (Divi, Elementor, Gutenberg, Classic).
			if ( $storage['divi'] ) {
				$divi_res = self::rewrite_divi_content( $post_id, $ctx );
				if ( is_wp_error( $divi_res ) ) {
					return $divi_res;
				}
				$rewritten_slots += (int) $divi_res['count'];
				$new_used         = array_merge( $new_used, $divi_res['headings'] );
				if ( empty( $ai_seo['title'] ) && ! empty( $divi_res['seo_title'] ) ) {
					$ai_seo['title'] = $divi_res['seo_title'];
				}
				if ( empty( $ai_seo['desc'] ) && ! empty( $divi_res['meta_desc'] ) ) {
					$ai_seo['desc'] = $divi_res['meta_desc'];
				}
			} elseif ( $storage['elementor'] ) {
				$el_res = self::rewrite_elementor_content( $post_id, $ctx );
				if ( is_wp_error( $el_res ) ) {
					return $el_res;
				}
				$rewritten_slots += (int) $el_res['count'];
				$new_used         = array_merge( $new_used, $el_res['headings'] );
				if ( empty( $ai_seo['title'] ) && ! empty( $el_res['seo_title'] ) ) {
					$ai_seo['title'] = $el_res['seo_title'];
				}
				if ( empty( $ai_seo['desc'] ) && ! empty( $el_res['meta_desc'] ) ) {
					$ai_seo['desc'] = $el_res['meta_desc'];
				}
			} elseif ( ! $storage['acf'] ) {
				// Standard WordPress Gutenberg blocks or Classic HTML.
				$wp_res = self::rewrite_wp_content( $post_id, $ctx );
				if ( is_wp_error( $wp_res ) ) {
					return $wp_res;
				}
				$rewritten_slots += (int) $wp_res['count'];
				$new_used         = array_merge( $new_used, $wp_res['headings'] );
				if ( empty( $ai_seo['title'] ) && ! empty( $wp_res['seo_title'] ) ) {
					$ai_seo['title'] = $wp_res['seo_title'];
				}
				if ( empty( $ai_seo['desc'] ) && ! empty( $wp_res['meta_desc'] ) ) {
					$ai_seo['desc'] = $wp_res['meta_desc'];
				}
			}

			if ( $rewritten_slots > 0 ) {
				$changes_made[] = sprintf( __( 'Rewrote %d sections uniquely', 'seo-boster' ), $rewritten_slots );
			}
		}

		// 2. Swap / Assign Unique Images if requested.
		if ( 'none' !== $image_mode ) {
			$img_res = self::swap_page_images( $post_id, $settings, $page_index, $total_pages, $service, $location, $keyword, $storage );
			if ( is_wp_error( $img_res ) ) {
				return $img_res;
			}
			if ( $img_res['count'] > 0 ) {
				$changes_made[] = sprintf( __( 'Updated %d unique photos', 'seo-boster' ), $img_res['count'] );
			} else {
				$changes_made[] = __( 'No image slots matched on page', 'seo-boster' );
			}
		}

		// 3. SEO Title, Meta Description & Rank Math 85+ Calibration.
		$alt_label  = self::localize_phrase( $keyword ? $keyword : $service, $city ) . ' - ' . $business;
		$seo_loc    = ( $city && false === stripos( $keyword, $city ) ) ? $location : '';
		if ( ! empty( $settings['optimize_meta'] ) ) {
			$seo_title = ! empty( $ai_seo['title'] ) ? $ai_seo['title'] : SEOB_RankMath_Bridge::build_calibrated_title( $keyword, $seo_loc, $business );
			$meta_desc = ! empty( $ai_seo['desc'] ) ? $ai_seo['desc'] : SEOB_RankMath_Bridge::build_calibrated_desc( $keyword, $service, $seo_loc );
			SEOB_RankMath_Bridge::inject_postmeta( $post_id, $seo_title, $meta_desc, $keyword );
			$changes_made[] = __( 'SEO meta calibrated', 'seo-boster' );
		}

		// Inject Divi Blurb/Gallery alts only on static blurbs (never overwrite dynamic @ET-DC@ bindings).
		$fresh_post = get_post( $post_id );
		if ( $fresh_post && false !== strpos( (string) $fresh_post->post_content, 'et_pb_' ) ) {
			$updated_divi = preg_replace_callback(
				'/\[et_pb_blurb\s+([^\]]*?)\]/is',
				static function ( $m ) use ( $alt_label ) {
					if ( false !== strpos( $m[1], 'image_alt="@ET-DC@' ) ) {
						return $m[0];
					}
					return SEOB_Image_Optimizer::inject_divi_shortcodes( $m[0], $alt_label );
				},
				(string) $fresh_post->post_content
			);
			if ( is_string( $updated_divi ) && $updated_divi !== $fresh_post->post_content ) {
				wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $updated_divi ) ) );
			}
		}

		self::clear_builder_caches( $post_id );
		update_post_meta( $post_id, '_seob_cu_updated', current_time( 'mysql' ) );

		foreach ( $new_used as $h ) {
			$used_angles[] = $h;
		}
		$used_angles = array_slice( array_values( array_unique( $used_angles ) ), -60 );

		// Measure After state.
		$after_words = str_word_count( SEOB_CU_Analyzer::extract_plain_text( $post_id ) );
		$after_eval  = class_exists( 'SEOB_RankMath_Bridge' ) ? SEOB_RankMath_Bridge::evaluate_score( $post_id, $keyword ) : array( 'score' => 0 );
		$after_score = isset( $after_eval['score'] ) ? (int) $after_eval['score'] : 0;

		return array(
			'before'   => sprintf( '%d words | Score %d', $before_words, $before_score ),
			'after'    => sprintf( '%d words | Score %d (%s)', $after_words, $after_score, implode( ', ', $changes_made ) ),
			'used_add' => $new_used,
		);
	}

	/* ==================================================================
	 * AI Rewriting Layers
	 * ================================================================== */

	private static function safe_substr( $str, $len ) {
		return function_exists( 'mb_substr' ) ? mb_substr( (string) $str, 0, $len ) : substr( (string) $str, 0, $len );
	}

	private static function localize_phrase( $phrase, $city ) {
		$phrase = trim( (string) $phrase );
		$city   = trim( (string) $city );
		if ( '' !== $city && ( '' === $phrase || false === stripos( $phrase, $city ) ) ) {
			return '' === $phrase ? $city : $phrase . ' in ' . $city;
		}
		return $phrase;
	}

	/**
	 * Build shared anti-duplicate system instructions.
	 *
	 * @param array $ctx Page context.
	 * @return string
	 */
	private static function build_rewrite_system_prompt( array $ctx ) {
		$mode_guide = array(
			'unique_full'   => 'Rewrite every single field/slot from scratch so this page reads completely differently from any sibling city pages. Use fresh opening hooks, unique metaphors, localized examples, and different sentence structures.',
			'differentiate' => 'Preserve key factual facts and layout constraints, but completely rephrase all headings, introductions, body paragraphs, and FAQs with distinct phrasing and local context so zero duplicate sentences remain.',
			'expand_seo'    => 'Rewrite and naturally expand descriptions so total page word count reaches 850-1200 words. Include focus keyword naturally in headings, opening 60 words, and descriptions (keep keyword density 1.0%-1.4%).',
			'custom'        => 'Apply the user custom instructions carefully across every field/slot while keeping the content genuinely unique to this specific location and service.',
		);
		$mode_desc = isset( $mode_guide[ $ctx['content_mode'] ] ) ? $mode_guide[ $ctx['content_mode'] ] : $mode_guide['unique_full'];

		// Rotate distinct rhetorical angles based on page_index so sibling pages never start the same way.
		$angles = array(
			'Focus on neighborhood reliability, weather/regional challenges in this city, and fast turnaround.',
			'Focus on long-term cost savings, preventive care, transparent pricing, and quality craftsmanship.',
			'Focus on licensed safety standards, residential & commercial expertise, and step-by-step transparency.',
			'Focus on customer peace of mind, stress-free scheduling, clean workspaces, and satisfaction guarantees.',
			'Focus on modern tools/techniques, durable materials suited for local homes, and responsive local support.',
		);
		$angle = $angles[ ( (int) $ctx['page_index'] ) % count( $angles ) ];

		$extra = '';
		if ( '' !== trim( (string) $ctx['custom_prompt'] ) ) {
			$extra = "\nUSER CUSTOM INSTRUCTIONS:\n" . trim( (string) $ctx['custom_prompt'] ) . "\n";
		}

		return "You are a senior local SEO copywriter transforming existing WordPress page sections so every city/location page on a client website has 100% unique, human-written, conversion-focused copy.\n"
			. "Answer ONLY with ONE valid JSON object matching the exact keys requested. No markdown fences, no commentary.\n\n"
			. "REWRITE STRATEGY:\n- {$mode_desc}\n- Creative Angle for this page: {$angle}\n"
			. "- Strictly NO em dashes or en dashes. Use normal hyphens or commas.\n"
			. "- Do NOT use cliché words 'reliable' or 'expert' or 'professional' in main H2/H3 headings.\n"
			. "- Naturally include the target city/location and focus keyword across headings, intro, and FAQs.\n"
			. "- Always return 'seo_title' (50-60 chars with keyword in first half) and 'meta_desc' (150-158 chars with keyword and CTA).\n"
			. $extra;
	}

	/**
	 * Rewrite ACF fields while preserving empty/filled formatting conventions.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $ctx     Page context.
	 * @return array|WP_Error ['count' => int, 'headings' => string[], 'seo_title' => string, 'meta_desc' => string]
	 */
	private static function rewrite_acf_fields( $post_id, array $ctx ) {
		$fields = SEOB_CU_Analyzer::extract_acf_text_fields( $post_id );
		if ( empty( $fields ) ) {
			return array( 'count' => 0, 'headings' => array(), 'seo_title' => '', 'meta_desc' => '' );
		}

		// Count populated text fields first; only expand empty schema slots in 'expand_seo' mode or on sparse (<3 fields) pages.
		$non_empty_count = 0;
		foreach ( $fields as $info ) {
			if ( '' !== trim( wp_strip_all_tags( $info['value'] ) ) ) {
				++$non_empty_count;
			}
		}
		$slots      = array();
		$expand_all = ( 'expand_seo' === $ctx['content_mode'] ) || ( 'unique_full' === $ctx['content_mode'] && $non_empty_count < 3 );
		foreach ( $fields as $name => $info ) {
			$plain = trim( wp_strip_all_tags( $info['value'] ) );
			if ( '' === $plain && ! $expand_all ) {
				continue;
			}
			// Keep page_heading formatted nicely if already present or populate cleanly.
			$slots[ $name ] = array(
				'label'   => $info['label'],
				'format'  => 'wysiwyg' === $info['type'] ? 'simple HTML paragraphs <p>...</p>' : 'plain text (no HTML tags)',
				'current' => self::safe_substr( $plain, 1200 ),
			);
		}

		if ( empty( $slots ) ) {
			return array( 'count' => 0, 'headings' => array(), 'seo_title' => '', 'meta_desc' => '' );
		}

		// Limit massive custom sites to 42 slots per request to stay cleanly within model context/output limits.
		if ( count( $slots ) > 42 ) {
			$slots = array_slice( $slots, 0, 42, true );
		}

		$rules_hint = array();
		$schema_rules = SEOB_AP_Writer::word_rules( 10 );
		foreach ( array_keys( $slots ) as $k ) {
			if ( isset( $schema_rules[ $k ] ) ) {
				$r = $schema_rules[ $k ];
				$rules_hint[ $k ] = $r[0] . '-' . $r[1] . ' words';
			} elseif ( preg_match( '/(alt_tag|_alt)$/i', $k ) ) {
				$rules_hint[ $k ] = '6-10 words including service and city';
			} elseif ( preg_match( '/heading|title/i', $k ) ) {
				$rules_hint[ $k ] = '5-12 words, Title Case, include city';
			}
		}

		$payload = array(
			'business'      => $ctx['business'],
			'service'       => $ctx['service'],
			'location'      => $ctx['location'],
			'focus_keyword' => $ctx['keyword'],
			'word_targets'  => $rules_hint,
			'fields_to_rewrite' => $slots,
		);

		$user = "Rewrite these ACF page fields for '{$ctx['title']}':\n" . wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! empty( $ctx['used_angles'] ) ) {
			$user .= "\n\nALREADY USED ON OTHER CLIENT PAGES (DO NOT REPEAT OR CLOSELY IMITATE THESE HEADINGS):\n- " . implode( "\n- ", array_slice( $ctx['used_angles'], -35 ) );
		}
		$user .= "\n\nReturn one JSON object containing 'seo_title', 'meta_desc', and EVERY field key from 'fields_to_rewrite' as string values.";

		$system = self::build_rewrite_system_prompt( $ctx );
		$raw    = SEOB_AP_AI::complete( $system, $user, 12000 );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		$json = SEOB_AP_AI::parse_json( $raw );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'seob_ai_json', __( 'AI did not return valid JSON for ACF fields.', 'seo-boster' ) );
		}

		$updated  = 0;
		$headings = array();

		foreach ( $slots as $name => $meta_info ) {
			if ( ! isset( $json[ $name ] ) || ! is_scalar( $json[ $name ] ) ) {
				continue;
			}
			$val = SEOB_AP_Writer::clean( (string) $json[ $name ] );
			if ( '' === $val ) {
				continue;
			}
			$field_def = $fields[ $name ];
			if ( 'wysiwyg' === $field_def['type'] ) {
				$clean_html = wp_kses_post( $val );
				if ( false === strpos( $clean_html, '<p>' ) && false === strpos( $clean_html, '<ul>' ) ) {
					$clean_html = '<p>' . esc_html( wp_strip_all_tags( $clean_html ) ) . '</p>';
				}
				$val = $clean_html;
			} else {
				$val = wp_strip_all_tags( $val );
				if ( preg_match( '/heading$/i', $name ) ) {
					$val = SEOB_AP_Writer::title_case( $val );
					$headings[] = $val;
				}
			}

			// Save cleanly using ACF helper if registered, plus fallback direct postmeta.
			if ( class_exists( 'SEOB_AP_Schema' ) && isset( SEOB_AP_Schema::fields()[ $name ] ) ) {
				SEOB_AP_Schema::save_field( $post_id, $name, $val );
			} elseif ( function_exists( 'update_field' ) && '' !== $field_def['key'] ) {
				update_field( $field_def['key'], $val, $post_id );
			} else {
				update_post_meta( $post_id, $name, $val );
			}
			++$updated;
		}

		if ( 0 === $updated ) {
			return new WP_Error( 'seob_ai_incomplete', __( 'AI response did not include any matching ACF field keys.', 'seo-boster' ) );
		}

		return array(
			'count'     => $updated,
			'headings'  => $headings,
			'seo_title' => isset( $json['seo_title'] ) ? sanitize_text_field( SEOB_AP_Writer::clean( (string) $json['seo_title'] ) ) : '',
			'meta_desc' => isset( $json['meta_desc'] ) ? sanitize_text_field( SEOB_AP_Writer::clean( (string) $json['meta_desc'] ) ) : '',
		);
	}

	/**
	 * Surgically extract & rewrite Divi shortcode text slots without altering styling/structure.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $ctx     Context.
	 * @return array|WP_Error
	 */
	private static function rewrite_divi_content( $post_id, array $ctx ) {
		$post    = get_post( $post_id );
		$content = $post ? (string) $post->post_content : '';
		$slots   = array();
		$refs    = array();

		// 1. Collect inner text from [et_pb_text] blocks (skipping dynamic @ET-DC@ bindings).
		$idx = 0;
		$tokenized = preg_replace_callback(
			'/(\[et_pb_(text|blurb|cta|accordion_item|toggle|fullwidth_header)(\s+[^\]]*)?\])(.*?)(\[\/et_pb_\2\])/is',
			static function ( $m ) use ( &$slots, &$refs, &$idx ) {
				$tag   = strtolower( $m[2] );
				$attrs = isset( $m[3] ) ? $m[3] : '';
				$inner = $m[4];

				// Rewrite title/subhead attribute if non-dynamic.
				if ( preg_match( '/\btitle="([^"]*)"/i', $attrs, $tm ) && false === strpos( $tm[1], '@ET-DC@' ) ) {
					$plain_title = trim( str_replace( array( '%22', '%91', '%93' ), array( '"', '[', ']' ), $tm[1] ) );
					if ( strlen( $plain_title ) >= 3 ) {
						$sk           = 'slot_' . ( $idx++ );
						$slots[ $sk ] = array( 'type' => 'heading_attr', 'current' => $plain_title );
						$refs[ $sk ]  = 'attr_title';
						$attrs        = preg_replace( '/\btitle="[^"]*"/i', 'title="%%' . $sk . '%%"', $attrs, 1 );
					}
				}
				if ( 'fullwidth_header' === $tag && preg_match( '/\bsubhead="([^"]*)"/i', $attrs, $sm ) && false === strpos( $sm[1], '@ET-DC@' ) ) {
					$plain_sub = trim( str_replace( array( '%22', '%91', '%93' ), array( '"', '[', ']' ), $sm[1] ) );
					if ( strlen( $plain_sub ) >= 3 ) {
						$sk           = 'slot_' . ( $idx++ );
						$slots[ $sk ] = array( 'type' => 'subhead_attr', 'current' => $plain_sub );
						$refs[ $sk ]  = 'attr_subhead';
						$attrs        = preg_replace( '/\bsubhead="[^"]*"/i', 'subhead="%%' . $sk . '%%"', $attrs, 1 );
					}
				}

				// Rewrite inner content when non-empty and not dynamic/nested shortcode.
				if ( false === strpos( $inner, '@ET-DC@' ) && false === strpos( $inner, '[et_pb_' ) ) {
					$plain_inner = trim( wp_strip_all_tags( $inner ) );
					if ( strlen( $plain_inner ) >= 4 ) {
						$sk           = 'slot_' . ( $idx++ );
						$slots[ $sk ] = array( 'type' => 'html_block', 'current' => trim( $inner ) );
						$refs[ $sk ]  = 'html';
						$inner        = '%%' . $sk . '%%';
					}
				}

				return '[et_pb_' . $m[2] . $attrs . ']' . $inner . $m[5];
			},
			$content
		);

		if ( empty( $slots ) ) {
			return array( 'count' => 0, 'headings' => array(), 'seo_title' => '', 'meta_desc' => '' );
		}

		// Limit slot count per single AI pass to stay fast & reliable.
		$send_slots = array_slice( $slots, 0, 36, true );
		$payload    = array(
			'business'      => $ctx['business'],
			'service'       => $ctx['service'],
			'location'      => $ctx['location'],
			'focus_keyword' => $ctx['keyword'],
			'slots'         => $send_slots,
		);
		$user = "Rewrite these Divi page content slots cleanly. CRITICAL: Keep existing outer HTML tags (like <h1>, <h2>, <h3>, <p>, <ul><li>) for 'html_block' slots, and plain text ONLY for 'heading_attr' / 'subhead_attr' slots:\n"
			. wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! empty( $ctx['used_angles'] ) ) {
			$user .= "\n\nALREADY USED HEADINGS (DO NOT REPEAT):\n- " . implode( "\n- ", array_slice( $ctx['used_angles'], -35 ) );
		}
		$user .= "\n\nReturn ONE JSON object with 'seo_title', 'meta_desc', and EVERY slot key (e.g. slot_0, slot_1...).";

		$raw = SEOB_AP_AI::complete( self::build_rewrite_system_prompt( $ctx ), $user, 12000 );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		$json = SEOB_AP_AI::parse_json( $raw );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'seob_ai_json', __( 'AI did not return valid JSON for Divi modules.', 'seo-boster' ) );
		}

		$updated  = 0;
		$headings = array();
		foreach ( $slots as $sk => $orig ) {
			if ( isset( $json[ $sk ] ) && is_scalar( $json[ $sk ] ) && '' !== trim( (string) $json[ $sk ] ) ) {
				$rep = SEOB_AP_Writer::clean( (string) $json[ $sk ] );
				if ( 'html' === $refs[ $sk ] ) {
					$rep = wp_kses_post( $rep );
					if ( preg_match( '/<h[1-4][^>]*>(.*?)<\/h[1-4]>/is', $rep, $hm ) ) {
						$headings[] = wp_strip_all_tags( $hm[1] );
					}
				} else {
					$rep        = wp_strip_all_tags( $rep );
					$headings[] = $rep;
					$rep        = str_replace( array( '"', '[', ']' ), array( '%22', '%91', '%93' ), $rep );
				}
				++$updated;
			} else {
				// Restore original safely if missed.
				$rep = 'html' === $refs[ $sk ] ? $orig['current'] : str_replace( array( '"', '[', ']' ), array( '%22', '%91', '%93' ), $orig['current'] );
			}
			$tokenized = str_replace( '%%' . $sk . '%%', $rep, $tokenized );
		}

		if ( 0 === $updated ) {
			return new WP_Error( 'seob_ai_incomplete', __( 'AI response did not include any matching Divi content slots.', 'seo-boster' ) );
		}

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( $tokenized ),
			)
		);

		return array(
			'count'     => $updated,
			'headings'  => $headings,
			'seo_title' => isset( $json['seo_title'] ) ? sanitize_text_field( SEOB_AP_Writer::clean( (string) $json['seo_title'] ) ) : '',
			'meta_desc' => isset( $json['meta_desc'] ) ? sanitize_text_field( SEOB_AP_Writer::clean( (string) $json['meta_desc'] ) ) : '',
		);
	}

	/**
	 * Recursively extract & rewrite Elementor widget text slots safely.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $ctx     Context.
	 * @return array|WP_Error
	 */
	private static function rewrite_elementor_content( $post_id, array $ctx ) {
		$raw = (string) get_post_meta( $post_id, '_elementor_data', true );
		$els = json_decode( $raw, true );
		if ( ! is_array( $els ) || empty( $els ) ) {
			return array( 'count' => 0, 'headings' => array(), 'seo_title' => '', 'meta_desc' => '' );
		}

		$slots = array();
		$idx   = 0;

		$collect = static function ( array &$nodes ) use ( &$collect, &$slots, &$idx ) {
			foreach ( $nodes as &$n ) {
				if ( ! empty( $n['elType'] ) && 'widget' === $n['elType'] && ! empty( $n['settings'] ) && is_array( $n['settings'] ) ) {
					$s = &$n['settings'];
					foreach ( array( 'title', 'editor', 'title_text', 'description_text', 'description' ) as $key ) {
						if ( ! empty( $s[ $key ] ) && is_string( $s[ $key ] ) && empty( $s['__dynamic__'][ $key ] ) && strlen( trim( wp_strip_all_tags( $s[ $key ] ) ) ) >= 3 ) {
							$sk           = 'el_' . ( $idx++ );
							$slots[ $sk ] = array( 'widget' => (string) ( $n['widgetType'] ?? '' ), 'field' => $key, 'current' => $s[ $key ] );
							$s[ $key ]    = '%%' . $sk . '%%';
						}
					}
					if ( ! empty( $s['tabs'] ) && is_array( $s['tabs'] ) ) {
						foreach ( $s['tabs'] as &$tab ) {
							foreach ( array( 'tab_title', 'tab_content' ) as $tk ) {
								if ( ! empty( $tab[ $tk ] ) && is_string( $tab[ $tk ] ) && empty( $tab['__dynamic__'][ $tk ] ) ) {
									$sk           = 'el_' . ( $idx++ );
									$slots[ $sk ] = array( 'widget' => 'accordion', 'field' => $tk, 'current' => $tab[ $tk ] );
									$tab[ $tk ]   = '%%' . $sk . '%%';
								}
							}
						}
						unset( $tab );
					}
					unset( $s );
				}
				if ( ! empty( $n['elements'] ) && is_array( $n['elements'] ) ) {
					$collect( $n['elements'] );
				}
			}
			unset( $n );
		};

		$collect( $els );

		if ( empty( $slots ) ) {
			return array( 'count' => 0, 'headings' => array(), 'seo_title' => '', 'meta_desc' => '' );
		}

		$send_slots = array_slice( $slots, 0, 36, true );
		$payload    = array(
			'business'      => $ctx['business'],
			'service'       => $ctx['service'],
			'location'      => $ctx['location'],
			'focus_keyword' => $ctx['keyword'],
			'slots'         => $send_slots,
		);
		$user = "Rewrite these Elementor widget text slots so each page is unique. Keep simple HTML tags inside 'editor' and 'tab_content' fields, and plain text in titles:\n"
			. wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! empty( $ctx['used_angles'] ) ) {
			$user .= "\n\nALREADY USED HEADINGS (DO NOT REPEAT):\n- " . implode( "\n- ", array_slice( $ctx['used_angles'], -35 ) );
		}
		$user .= "\n\nReturn ONE JSON object with 'seo_title', 'meta_desc', and all slot keys.";

		$ai_res = SEOB_AP_AI::complete( self::build_rewrite_system_prompt( $ctx ), $user, 12000 );
		if ( is_wp_error( $ai_res ) ) {
			return $ai_res;
		}
		$json = SEOB_AP_AI::parse_json( $ai_res );
		if ( ! is_array( $json ) ) {
			return new WP_Error( 'seob_ai_json', __( 'AI did not return valid JSON for Elementor widgets.', 'seo-boster' ) );
		}

		$updated  = 0;
		$headings = array();

		$apply = static function ( array &$nodes ) use ( &$apply, $slots, $json, &$updated, &$headings ) {
			foreach ( $nodes as &$n ) {
				if ( ! empty( $n['elType'] ) && 'widget' === $n['elType'] && ! empty( $n['settings'] ) && is_array( $n['settings'] ) ) {
					$s = &$n['settings'];
					foreach ( array( 'title', 'editor', 'title_text', 'description_text', 'description' ) as $key ) {
						if ( isset( $s[ $key ] ) && is_string( $s[ $key ] ) && preg_match( '/^%%(el_\d+)%%$/', $s[ $key ], $m ) ) {
							$sk = $m[1];
							if ( isset( $json[ $sk ] ) && is_scalar( $json[ $sk ] ) && '' !== trim( (string) $json[ $sk ] ) ) {
								$val = SEOB_AP_Writer::clean( (string) $json[ $sk ] );
								if ( in_array( $key, array( 'title', 'title_text' ), true ) ) {
									$val        = wp_strip_all_tags( $val );
									$headings[] = $val;
								} else {
									$val = wp_kses_post( $val );
								}
								$s[ $key ] = $val;
								++$updated;
							} else {
								$s[ $key ] = $slots[ $sk ]['current'];
							}
						}
					}
					if ( ! empty( $s['tabs'] ) && is_array( $s['tabs'] ) ) {
						foreach ( $s['tabs'] as &$tab ) {
							foreach ( array( 'tab_title', 'tab_content' ) as $tk ) {
								if ( isset( $tab[ $tk ] ) && is_string( $tab[ $tk ] ) && preg_match( '/^%%(el_\d+)%%$/', $tab[ $tk ], $m ) ) {
									$sk = $m[1];
									if ( isset( $json[ $sk ] ) && is_scalar( $json[ $sk ] ) && '' !== trim( (string) $json[ $sk ] ) ) {
										$val        = SEOB_AP_Writer::clean( (string) $json[ $sk ] );
										$tab[ $tk ] = 'tab_title' === $tk ? wp_strip_all_tags( $val ) : wp_kses_post( $val );
										++$updated;
									} else {
										$tab[ $tk ] = $slots[ $sk ]['current'];
									}
								}
							}
						}
						unset( $tab );
					}
					unset( $s );
				}
				if ( ! empty( $n['elements'] ) && is_array( $n['elements'] ) ) {
					$apply( $n['elements'] );
				}
			}
			unset( $n );
		};

		$apply( $els );

		if ( 0 === $updated ) {
			return new WP_Error( 'seob_ai_incomplete', __( 'AI response did not include any matching Elementor widget slots.', 'seo-boster' ) );
		}

		$encoded = wp_json_encode( $els, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( is_string( $encoded ) && '' !== $encoded ) {
			update_post_meta( $post_id, '_elementor_data', wp_slash( $encoded ) );
		}

		return array(
			'count'     => $updated,
			'headings'  => $headings,
			'seo_title' => isset( $json['seo_title'] ) ? sanitize_text_field( SEOB_AP_Writer::clean( (string) $json['seo_title'] ) ) : '',
			'meta_desc' => isset( $json['meta_desc'] ) ? sanitize_text_field( SEOB_AP_Writer::clean( (string) $json['meta_desc'] ) ) : '',
		);
	}

	/**
	 * Rewrite standard Gutenberg blocks or Classic HTML while keeping images/layout wrappers untouched.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $ctx     Context.
	 * @return array|WP_Error
	 */
	private static function rewrite_wp_content( $post_id, array $ctx ) {
		$post    = get_post( $post_id );
		$content = $post ? (string) $post->post_content : '';
		if ( '' === trim( $content ) ) {
			return array( 'count' => 0, 'headings' => array(), 'seo_title' => '', 'meta_desc' => '' );
		}

		if ( function_exists( 'has_blocks' ) && has_blocks( $content ) && function_exists( 'parse_blocks' ) ) {
			$blocks = parse_blocks( $content );
			$slots  = array();
			$idx    = 0;

			$collect_blocks = static function ( array &$list ) use ( &$collect_blocks, &$slots, &$idx ) {
				foreach ( $list as &$b ) {
					$name = isset( $b['blockName'] ) ? (string) $b['blockName'] : '';
					if ( in_array( $name, array( 'core/heading', 'core/paragraph', 'core/list', 'core/list-item', 'core/quote' ), true ) && strlen( trim( wp_strip_all_tags( $b['innerHTML'] ) ) ) >= 4 ) {
						$sk              = 'blk_' . ( $idx++ );
						$slots[ $sk ]    = trim( (string) $b['innerHTML'] );
						$b['innerHTML']  = '%%' . $sk . '%%';
						if ( ! empty( $b['innerContent'] ) && is_array( $b['innerContent'] ) ) {
							$b['innerContent'] = array( '%%' . $sk . '%%' );
						}
					}
					if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
						$collect_blocks( $b['innerBlocks'] );
					}
				}
				unset( $b );
			};
			$collect_blocks( $blocks );

			if ( empty( $slots ) ) {
				return array( 'count' => 0, 'headings' => array(), 'seo_title' => '', 'meta_desc' => '' );
			}

			$payload = array(
				'business'      => $ctx['business'],
				'service'       => $ctx['service'],
				'location'      => $ctx['location'],
				'focus_keyword' => $ctx['keyword'],
				'blocks'        => array_slice( $slots, 0, 36, true ),
			);
			$user = "Rewrite these Gutenberg blocks uniquely. CRITICAL: Keep the exact outer HTML tag of each block (e.g. <h2>...</h2>, <p>...</p>, <ul>...</ul>):\n"
				. wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( ! empty( $ctx['used_angles'] ) ) {
				$user .= "\n\nALREADY USED HEADINGS (DO NOT REPEAT):\n- " . implode( "\n- ", array_slice( $ctx['used_angles'], -35 ) );
			}
			$user .= "\n\nReturn ONE JSON object with 'seo_title', 'meta_desc', and every blk_* key.";

			$raw = SEOB_AP_AI::complete( self::build_rewrite_system_prompt( $ctx ), $user, 10000 );
			if ( is_wp_error( $raw ) ) {
				return $raw;
			}
			$json = SEOB_AP_AI::parse_json( $raw );
			if ( ! is_array( $json ) ) {
				return new WP_Error( 'seob_ai_json', __( 'AI did not return valid JSON for Gutenberg blocks.', 'seo-boster' ) );
			}

			$updated  = 0;
			$headings = array();
			$apply_blocks = static function ( array &$list ) use ( &$apply_blocks, $slots, $json, &$updated, &$headings ) {
				foreach ( $list as &$b ) {
					if ( isset( $b['innerHTML'] ) && preg_match( '/^%%(blk_\d+)%%$/', $b['innerHTML'], $m ) ) {
						$sk = $m[1];
						if ( isset( $json[ $sk ] ) && is_scalar( $json[ $sk ] ) && '' !== trim( (string) $json[ $sk ] ) ) {
							$rep = wp_kses_post( SEOB_AP_Writer::clean( (string) $json[ $sk ] ) );
							if ( preg_match( '/<h[1-4][^>]*>(.*?)<\/h[1-4]>/is', $rep, $hm ) ) {
								$headings[] = wp_strip_all_tags( $hm[1] );
							}
							$b['innerHTML'] = $rep;
							if ( ! empty( $b['innerContent'] ) ) {
								$b['innerContent'] = array( $rep );
							}
							++$updated;
						} else {
							$b['innerHTML'] = $slots[ $sk ];
							if ( ! empty( $b['innerContent'] ) ) {
								$b['innerContent'] = array( $slots[ $sk ] );
							}
						}
					}
					if ( ! empty( $b['innerBlocks'] ) && is_array( $b['innerBlocks'] ) ) {
						$apply_blocks( $b['innerBlocks'] );
					}
				}
				unset( $b );
			};
			$apply_blocks( $blocks );

			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => wp_slash( serialize_blocks( $blocks ) ),
				)
			);

			return array(
				'count'     => $updated,
				'headings'  => $headings,
				'seo_title' => isset( $json['seo_title'] ) ? sanitize_text_field( SEOB_AP_Writer::clean( (string) $json['seo_title'] ) ) : '',
				'meta_desc' => isset( $json['meta_desc'] ) ? sanitize_text_field( SEOB_AP_Writer::clean( (string) $json['meta_desc'] ) ) : '',
			);
		}

		// Classic HTML fallback: protect <img> tags with placeholders so photos never get lost during rewrite.
		$saved_imgs = array();
		$protected  = preg_replace_callback(
			'/<img\b[^>]*>/is',
			static function ( $m ) use ( &$saved_imgs ) {
				$ph                = '[[SEOB_IMG_' . count( $saved_imgs ) . ']]';
				$saved_imgs[ $ph ] = $m[0];
				return $ph;
			},
			$content
		);

		$user = "Rewrite this WordPress HTML page content uniquely for '{$ctx['title']}' in {$ctx['location']}. Preserve ALL placeholder tokens like [[SEOB_IMG_0]] in place and keep clean H2/H3/<p> structure:\n\n"
			. self::safe_substr( $protected, 8000 );
		if ( ! empty( $ctx['used_angles'] ) ) {
			$user .= "\n\nALREADY USED HEADINGS (DO NOT REPEAT):\n- " . implode( "\n- ", array_slice( $ctx['used_angles'], -30 ) );
		}
		$user .= "\n\nReturn ONE JSON object: {\"seo_title\":\"...\",\"meta_desc\":\"...\",\"html_body\":\"...\"}";

		$raw = SEOB_AP_AI::complete( self::build_rewrite_system_prompt( $ctx ), $user, 10000 );
		if ( is_wp_error( $raw ) ) {
			return $raw;
		}
		$json = SEOB_AP_AI::parse_json( $raw );
		if ( ! is_array( $json ) || empty( $json['html_body'] ) ) {
			return new WP_Error( 'seob_ai_json', __( 'AI did not return valid HTML body JSON.', 'seo-boster' ) );
		}

		$new_html = wp_kses_post( (string) $json['html_body'] );
		foreach ( $saved_imgs as $ph => $tag ) {
			if ( false !== strpos( $new_html, $ph ) ) {
				$new_html = str_replace( $ph, $tag, $new_html );
			} else {
				$new_html .= "\n" . $tag;
			}
		}

		$headings = array();
		if ( preg_match_all( '/<h[1-4][^>]*>(.*?)<\/h[1-4]>/is', $new_html, $hm ) ) {
			foreach ( $hm[1] as $h ) {
				$headings[] = wp_strip_all_tags( $h );
			}
		}

		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => wp_slash( $new_html ),
			)
		);

		return array(
			'count'     => 1,
			'headings'  => $headings,
			'seo_title' => isset( $json['seo_title'] ) ? sanitize_text_field( SEOB_AP_Writer::clean( (string) $json['seo_title'] ) ) : '',
			'meta_desc' => isset( $json['meta_desc'] ) ? sanitize_text_field( SEOB_AP_Writer::clean( (string) $json['meta_desc'] ) ) : '',
		);
	}

	/* ==================================================================
	 * Unique Image Assignment Engine
	 * ================================================================== */

	/**
	 * Assign unique, non-duplicated photos to an existing page across ACF, Featured Image, Divi, Elementor, and HTML.
	 *
	 * @param int    $post_id     Post ID.
	 * @param array  $settings    Job settings.
	 * @param int    $page_index  Index in batch.
	 * @param int    $total_pages Total pages in batch.
	 * @param string $service     Service name.
	 * @param string $location    Location string.
	 * @param string $keyword     Focus keyword.
	 * @param array  $storage     Detected storage flags.
	 * @return array|WP_Error ['count' => int]
	 */
	private static function swap_page_images( $post_id, array $settings, $page_index, $total_pages, $service, $location, $keyword, array $storage ) {
		$mode        = isset( $settings['image_mode'] ) ? (string) $settings['image_mode'] : 'library';
		$make_copies = ! empty( $settings['image_copies'] );
		$swap_bgs    = ! empty( $settings['swap_backgrounds'] );

		// Count how many non-icon image slots exist on the page.
		$acf_imgs  = SEOB_CU_Analyzer::extract_acf_image_fields( $post_id );
		$slot_need = 0;
		foreach ( $acf_imgs as $info ) {
			if ( empty( $info['is_icon'] ) ) {
				++$slot_need;
			}
		}
		if ( 0 === $slot_need ) {
			// Estimate Divi/Elementor/WP content image count + featured image.
			$existing = SEOB_CU_Analyzer::extract_images( $post_id );
			$slot_need = max( 4, count( $existing ) );
		}
		$slot_need = max( 4, min( 12, $slot_need ) );

		// Build a fresh unique attachment ID set for this specific page!
		$picked_ids = array();

		if ( 'custom_pool' === $mode && ! empty( $settings['image_pool_ids'] ) && is_array( $settings['image_pool_ids'] ) ) {
			$pool       = array_values( array_filter( array_map( 'absint', $settings['image_pool_ids'] ) ) );
			$picked_ids = SEOB_AP_Images::for_page( $pool, (int) $page_index, $slot_need );
		} elseif ( 'magnific' === $mode && SEOB_AP_Images::has_magnific() ) {
			$svc_arr    = array( 'name' => $service ? $service : get_the_title( $post_id ), 'keywords' => array( $keyword ) );
			$city_tmp   = $location ? trim( strtok( $location, ',' ) ) : '';
			$base_slug  = sanitize_title( self::localize_phrase( $keyword ? $keyword : $service, $city_tmp ) );
			$picked_ids = SEOB_AP_Images::magnific_for_page( $svc_arr, (int) $page_index, max( 1, (int) $total_pages ), $base_slug, $slot_need );
			foreach ( $picked_ids as $pid ) {
				update_post_meta( $pid, '_seob_ap_page_only', 1 );
			}
			// Fill remaining slots from Media Library if Magnific returned fewer.
			if ( count( $picked_ids ) < $slot_need ) {
				$lib_pool   = self::media_library_pool( $service, $keyword );
				$more       = SEOB_AP_Images::for_page( array_values( array_diff( $lib_pool, $picked_ids ) ), (int) $page_index, $slot_need );
				$picked_ids = array_values( array_unique( array_filter( array_merge( $picked_ids, $more ) ) ) );
			}
		} else {
			// 'library' (Media Library smart rotation + optional Pexels fallback).
			$lib_pool = self::media_library_pool( $service, $keyword );
			if ( count( $lib_pool ) < $slot_need && ! empty( $settings['use_pexels'] ) && SEOB_AP_Images::has_pexels() ) {
				$px = SEOB_AP_Images::from_pexels( $service ? $service : $keyword, array( $keyword ), $slot_need );
				$lib_pool = array_values( array_unique( array_merge( $lib_pool, $px ) ) );
			}
			$picked_ids = SEOB_AP_Images::for_page( $lib_pool, (int) $page_index, $slot_need );
		}

		$picked_ids = array_values( array_filter( array_map( 'absint', $picked_ids ) ) );
		if ( empty( $picked_ids ) ) {
			return new WP_Error( 'seob_no_images', __( 'No usable images found in selected image source.', 'seo-boster' ) );
		}

		$city      = $location ? trim( strtok( $location, ',' ) ) : '';
		$business  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$localized = self::localize_phrase( $keyword ? $keyword : $service, $city );
		$alt_base  = trim( $localized . ' - ' . $business );
		$slug_base = sanitize_title( $localized );

		// Optionally create localized SEO filename copies.
		$final_ids = array();
		foreach ( $picked_ids as $idx => $src_id ) {
			$alt_text = sprintf( '%s (%d)', $alt_base, $idx + 1 );
			if ( 0 === $idx ) {
				$alt_text = $alt_base;
			}
			if ( $make_copies ) {
				$final_ids[] = SEOB_AP_Images::page_copy( $src_id, $post_id, $slug_base . '-' . ( $idx + 1 ), $alt_text, SEOB_AP_Writer::title_case( $slug_base . ' ' . ( $idx + 1 ) ) );
			} else {
				if ( '' === trim( (string) get_post_meta( $src_id, '_wp_attachment_image_alt', true ) ) ) {
					update_post_meta( $src_id, '_wp_attachment_image_alt', $alt_text );
				}
				$final_ids[] = $src_id;
			}
		}

		$swapped = 0;
		$cursor  = 0;
		$next_id = static function () use ( &$final_ids, &$cursor ) {
			$id = $final_ids[ $cursor % count( $final_ids ) ];
			++$cursor;
			return (int) $id;
		};

		// A. Update ACF Image fields + alt tag fields.
		$schema_fields = class_exists( 'SEOB_AP_Schema' ) ? SEOB_AP_Schema::fields() : array();
		foreach ( $acf_imgs as $field => $info ) {
			if ( ! empty( $info['is_icon'] ) ) {
				continue;
			}
			if ( 'section_7_background_image' === $field && ! $swap_bgs && empty( $info['id'] ) && empty( $info['url'] ) ) {
				continue;
			}
			$new_id = $next_id();
			if ( isset( $schema_fields[ $field ] ) ) {
				SEOB_AP_Schema::save_field( $post_id, $field, $new_id );
			} elseif ( function_exists( 'update_field' ) && '' !== $info['key'] ) {
				update_field( $info['key'], $new_id, $post_id );
			} elseif ( '' === $info['key'] && is_string( $info['value'] ) && preg_match( '#^https?://#i', trim( $info['value'] ) ) ) {
				$new_url = (string) wp_get_attachment_image_url( $new_id, 'full' );
				update_post_meta( $post_id, $field, $new_url ? esc_url_raw( $new_url ) : $new_id );
			} else {
				update_post_meta( $post_id, $field, $new_id );
			}
			if ( ! empty( $info['alt_field'] ) ) {
				$alt_val = $alt_base;
				if ( class_exists( 'SEOB_AP_Schema' ) ) {
					SEOB_AP_Schema::save_field( $post_id, $info['alt_field'], $alt_val );
				} else {
					update_post_meta( $post_id, $info['alt_field'], $alt_val );
				}
			}
			++$swapped;
		}

		// B. Update Featured Image (Thumbnail).
		set_post_thumbnail( $post_id, $final_ids[0] );

		// C. Update Divi shortcodes in post_content ([et_pb_image], [et_pb_blurb], [et_pb_gallery], optional backgrounds).
		$post = get_post( $post_id );
		if ( $post && false !== strpos( (string) $post->post_content, '[et_pb_' ) ) {
			$content = (string) $post->post_content;
			$content = preg_replace_callback(
				'/\[et_pb_(image|blurb|gallery|section|row|column|fullwidth_header|cta)(\s+[^\]]*)?\]/is',
				static function ( $m ) use ( $next_id, $alt_base, $swap_bgs, &$swapped, $final_ids ) {
					$tag   = strtolower( $m[1] );
					$attrs = isset( $m[2] ) ? $m[2] : '';

					if ( 'image' === $tag && preg_match( '/\bsrc="([^"]*)"/i', $attrs, $sm ) && false === strpos( $sm[1], '@ET-DC@' ) ) {
						if ( ! SEOB_CU_Analyzer::is_logo_or_icon_url( $sm[1] ) ) {
							$aid = $next_id();
							$url = (string) wp_get_attachment_image_url( $aid, 'full' );
							if ( $url ) {
								$attrs = str_replace( $sm[0], 'src="' . esc_url_raw( $url ) . '"', $attrs );
								if ( preg_match( '/\balt="[^"]*"/i', $attrs, $am ) ) {
									$attrs = str_replace( $am[0], 'alt="' . esc_attr( $alt_base ) . '"', $attrs );
								} else {
									$attrs .= ' alt="' . esc_attr( $alt_base ) . '"';
								}
								++$swapped;
							}
						}
					} elseif ( 'blurb' === $tag && preg_match( '/\bimage="([^"]*)"/i', $attrs, $bm ) && false === strpos( $bm[1], '@ET-DC@' ) ) {
						if ( ! SEOB_CU_Analyzer::is_logo_or_icon_url( $bm[1] ) ) {
							$aid = $next_id();
							$url = (string) wp_get_attachment_image_url( $aid, 'large' );
							if ( $url ) {
								$attrs = str_replace( $bm[0], 'image="' . esc_url_raw( $url ) . '"', $attrs );
								if ( preg_match( '/\bimage_alt="([^"]*)"/i', $attrs, $iam ) ) {
									if ( false === strpos( $iam[1], '@ET-DC@' ) ) {
										$attrs = str_replace( $iam[0], 'image_alt="' . esc_attr( $alt_base ) . '"', $attrs );
									}
								} else {
									$attrs .= ' image_alt="' . esc_attr( $alt_base ) . '"';
								}
								++$swapped;
							}
						}
					} elseif ( 'gallery' === $tag && preg_match( '/\bgallery_ids="[^"]*"/i', $attrs, $gm ) ) {
						$attrs    = str_replace( $gm[0], 'gallery_ids="' . implode( ',', $final_ids ) . '"', $attrs );
						$swapped += count( $final_ids );
					} elseif ( $swap_bgs && preg_match( '/\bbackground_image="([^"]*)"/i', $attrs, $bgm ) && false === strpos( $bgm[1], '@ET-DC@' ) ) {
						if ( ! SEOB_CU_Analyzer::is_logo_or_icon_url( $bgm[1] ) ) {
							$aid = $next_id();
							$url = (string) wp_get_attachment_image_url( $aid, 'full' );
							if ( $url ) {
								$attrs = str_replace( $bgm[0], 'background_image="' . esc_url_raw( $url ) . '"', $attrs );
								++$swapped;
							}
						}
					}

					return '[et_pb_' . $m[1] . $attrs . ']';
				},
				$content
			);

			if ( $content !== $post->post_content ) {
				wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $content ) ) );
			}
		} elseif ( $post && ! $storage['elementor'] && false !== strpos( (string) $post->post_content, '<img' ) ) {
			// D. Standard HTML / Gutenberg image replacement.
			$content = preg_replace_callback(
				'/<img\b([^>]*)>/is',
				static function ( $m ) use ( $next_id, $alt_base, &$swapped ) {
					$attrs = $m[1];
					if ( preg_match( '/\bsrc=["\']([^"\']+)["\']/i', $attrs, $sm ) && SEOB_CU_Analyzer::is_logo_or_icon_url( $sm[1] ) ) {
						return $m[0];
					}
					$aid = $next_id();
					$url = (string) wp_get_attachment_image_url( $aid, 'full' );
					if ( ! $url ) {
						return $m[0];
					}
					if ( isset( $sm[0] ) ) {
						$attrs = str_replace( $sm[0], 'src="' . esc_url_raw( $url ) . '"', $attrs );
					}
					if ( preg_match( '/\bwp-image-\d+/i', $attrs, $wm ) ) {
						$attrs = str_replace( $wm[0], 'wp-image-' . $aid, $attrs );
					}
					$attrs = preg_replace( '/\bsrcset=["\'][^"\']*["\']/i', '', $attrs );
					if ( preg_match( '/\balt=["\'][^"\']*["\']/i', $attrs, $am ) ) {
						$attrs = str_replace( $am[0], 'alt="' . esc_attr( $alt_base ) . '"', $attrs );
					} else {
						$attrs .= ' alt="' . esc_attr( $alt_base ) . '"';
					}
					++$swapped;
					return '<img ' . trim( $attrs ) . '>';
				},
				(string) $post->post_content
			);
			if ( $content !== $post->post_content ) {
				wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $content ) ) );
			}
		}

		// E. Elementor JSON image replacement.
		if ( $storage['elementor'] ) {
			$el_raw = (string) get_post_meta( $post_id, '_elementor_data', true );
			$els    = json_decode( $el_raw, true );
			if ( is_array( $els ) ) {
				$walk_img = static function ( array &$nodes ) use ( &$walk_img, $next_id, $swap_bgs, &$swapped, $final_ids ) {
					foreach ( $nodes as &$n ) {
						if ( ! empty( $n['settings'] ) && is_array( $n['settings'] ) ) {
							$s = &$n['settings'];
							foreach ( array( 'image', 'bg_image' ) as $img_key ) {
								if ( ! empty( $s[ $img_key ] ) && is_array( $s[ $img_key ] ) && empty( $s['__dynamic__'][ $img_key ] ) ) {
									$cur_url = isset( $s[ $img_key ]['url'] ) ? (string) $s[ $img_key ]['url'] : '';
									if ( '' !== $cur_url && ! SEOB_CU_Analyzer::is_logo_or_icon_url( $cur_url ) ) {
										$aid = $next_id();
										$url = (string) wp_get_attachment_image_url( $aid, 'full' );
										if ( $url ) {
											$s[ $img_key ]['id']  = $aid;
											$s[ $img_key ]['url'] = $url;
											++$swapped;
										}
									}
								}
							}
							if ( ! empty( $s['gallery'] ) && is_array( $s['gallery'] ) ) {
								$new_gal = array();
								foreach ( $final_ids as $gid ) {
									$gurl = (string) wp_get_attachment_image_url( $gid, 'full' );
									if ( $gurl ) {
										$new_gal[] = array( 'id' => $gid, 'url' => $gurl );
									}
								}
								if ( $new_gal ) {
									$s['gallery'] = $new_gal;
									$swapped     += count( $new_gal );
								}
							}
							if ( $swap_bgs && ! empty( $s['background_image'] ) && is_array( $s['background_image'] ) && ! empty( $s['background_image']['url'] ) && empty( $s['__dynamic__']['background_image'] ) ) {
								$aid = $next_id();
								$url = (string) wp_get_attachment_image_url( $aid, 'full' );
								if ( $url ) {
									$s['background_image']['id']  = $aid;
									$s['background_image']['url'] = $url;
									++$swapped;
								}
							}
							unset( $s );
						}
						if ( ! empty( $n['elements'] ) && is_array( $n['elements'] ) ) {
							$walk_img( $n['elements'] );
						}
					}
					unset( $n );
				};
				$walk_img( $els );
				$encoded = wp_json_encode( $els, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				if ( is_string( $encoded ) && '' !== $encoded ) {
					update_post_meta( $post_id, '_elementor_data', wp_slash( $encoded ) );
				}
			}
		}

		return array( 'count' => $swapped );
	}

	/**
	 * Build sorted Media Library pool matching a service/keyword, falling back to general photos.
	 *
	 * @param string $service Service name.
	 * @param string $keyword Focus keyword.
	 * @return int[]
	 */
	private static function media_library_pool( $service, $keyword ) {
		$ranked = array_keys( SEOB_AP_Images::rank( $service ? $service : $keyword, array( $keyword ), false ) );
		if ( count( $ranked ) < 6 ) {
			$gen    = SEOB_AP_Images::general( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . ' ' . $service );
			$ranked = array_values( array_unique( array_merge( $ranked, $gen ) ) );
		}
		if ( count( $ranked ) < 4 ) {
			foreach ( SEOB_AP_Images::library() as $id => $img ) {
				if ( ! $img['logo'] && ! $img['copy'] ) {
					$ranked[] = (int) $id;
				}
			}
			$ranked = array_values( array_unique( $ranked ) );
		}
		return array_map( 'intval', $ranked );
	}

	/* ==================================================================
	 * Zero-AI Bulk Find & Replace (Dry-Run + Apply with Snapshot)
	 * ================================================================== */

	/**
	 * Search & optionally replace across Title, ACF Fields, Post Content, Elementor JSON, and SEO Meta.
	 *
	 * @param array  $post_ids       Post IDs.
	 * @param string $find           Exact search string.
	 * @param string $replace        Replacement string.
	 * @param array  $scopes         Scopes: ['acf', 'content', 'title', 'seo'].
	 * @param bool   $case_sensitive Case-sensitive match?
	 * @param bool   $dry_run        True = preview only, False = backup & apply.
	 * @return array List of match results per post.
	 */
	public static function find_and_replace( array $post_ids, $find, $replace, array $scopes, $case_sensitive = false, $dry_run = true ) {
		$results = array();
		if ( '' === $find ) {
			return $results;
		}

		$replace_fn = static function ( $haystack, &$count ) use ( $find, $replace, $case_sensitive ) {
			if ( ! is_string( $haystack ) || '' === $haystack ) {
				$count = 0;
				return $haystack;
			}
			if ( $case_sensitive ) {
				return str_replace( $find, $replace, $haystack, $count );
			}
			return str_ireplace( $find, $replace, $haystack, $count );
		};

		foreach ( $post_ids as $pid ) {
			$pid  = (int) $pid;
			$post = get_post( $pid );
			if ( ! $post || ! current_user_can( 'edit_post', $pid ) ) {
				continue;
			}

			$total_hits = 0;
			$locations  = array();

			// 1. Post Title.
			$new_title = $post->post_title;
			if ( in_array( 'title', $scopes, true ) ) {
				$c         = 0;
				$new_title = $replace_fn( $post->post_title, $c );
				if ( $c > 0 ) {
					$total_hits += $c;
					$locations[] = 'Title (' . $c . ')';
				}
			}

			// 2. Post Content (Divi/Gutenberg/HTML).
			$new_content = $post->post_content;
			if ( in_array( 'content', $scopes, true ) ) {
				$c           = 0;
				$new_content = $replace_fn( $post->post_content, $c );
				if ( $c > 0 ) {
					$total_hits += $c;
					$locations[] = 'Content (' . $c . ')';
				}
			}

			// 3. Elementor JSON (recursive node string walk so JSON stays valid).
			$el_changed = false;
			$new_els    = null;
			if ( in_array( 'content', $scopes, true ) ) {
				$el_raw = (string) get_post_meta( $pid, '_elementor_data', true );
				$els    = '' !== $el_raw ? json_decode( $el_raw, true ) : null;
				if ( is_array( $els ) ) {
					$el_hits = 0;
					$walk_fr = static function ( &$val ) use ( &$walk_fr, $replace_fn, &$el_hits ) {
						if ( is_array( $val ) ) {
							foreach ( $val as &$sub ) {
								$walk_fr( $sub );
							}
							unset( $sub );
						} elseif ( is_string( $val ) ) {
							$c   = 0;
							$val = $replace_fn( $val, $c );
							$el_hits += $c;
						}
					};
					$walk_fr( $els );
					if ( $el_hits > 0 ) {
						$total_hits += $el_hits;
						$locations[] = 'Elementor (' . $el_hits . ')';
						$el_changed  = true;
						$new_els     = $els;
					}
				}
			}

			// 4. ACF / Custom Fields (all non-internal text + button URL meta).
			$acf_updates = array();
			if ( in_array( 'acf', $scopes, true ) ) {
				$all_meta = get_post_meta( $pid );
				if ( is_array( $all_meta ) ) {
					foreach ( $all_meta as $mk => $vals ) {
						if ( '' === $mk || '_' === $mk[0] ) {
							continue;
						}
						if ( isset( $vals[0] ) && is_string( $vals[0] ) ) {
							$c   = 0;
							$new = $replace_fn( $vals[0], $c );
							if ( $c > 0 ) {
								$total_hits += $c;
								$acf_updates[ $mk ] = $new;
								$locations[]        = 'ACF:' . $mk . ' (' . $c . ')';
							}
						}
					}
				}
			}

			// 5. SEO Meta.
			$seo_updates = array();
			if ( in_array( 'seo', $scopes, true ) ) {
				foreach ( array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', 'seo_title', 'meta_desc' ) as $smk ) {
					$val = get_post_meta( $pid, $smk, true );
					if ( is_string( $val ) && '' !== $val ) {
						$c   = 0;
						$new = $replace_fn( $val, $c );
						if ( $c > 0 ) {
							$total_hits += $c;
							$seo_updates[ $smk ] = $new;
							$locations[]         = 'SEO:' . $smk . ' (' . $c . ')';
						}
					}
				}
			}

			if ( $total_hits > 0 ) {
				if ( ! $dry_run ) {
					SEOB_Backup_Manager::create_snapshot( $pid, true );

					if ( $new_title !== $post->post_title || $new_content !== $post->post_content ) {
						wp_update_post(
							array(
								'ID'           => $pid,
								'post_title'   => wp_slash( $new_title ),
								'post_content' => wp_slash( $new_content ),
							)
						);
					}
					if ( $el_changed && is_array( $new_els ) ) {
						$encoded = wp_json_encode( $new_els, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
						if ( is_string( $encoded ) && '' !== $encoded ) {
							update_post_meta( $pid, '_elementor_data', wp_slash( $encoded ) );
						}
					}
					foreach ( $acf_updates as $mk => $mv ) {
						update_post_meta( $pid, $mk, $mv );
					}
					foreach ( $seo_updates as $smk => $sv ) {
						update_post_meta( $pid, $smk, $sv );
					}
					self::clear_builder_caches( $pid );
					update_post_meta( $pid, '_seob_cu_updated', current_time( 'mysql' ) );
				}

				$results[] = array(
					'post_id'   => $pid,
					'title'     => $post->post_title,
					'hits'      => $total_hits,
					'locations' => $locations,
					'applied'   => ! $dry_run,
				);
			}
		}

		return $results;
	}

	/**
	 * Flush Divi & Elementor page caches so changes appear immediately.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function clear_builder_caches( $post_id ) {
		delete_post_meta( $post_id, '_elementor_css' );
		if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		if ( class_exists( 'ET_Core_PageResource' ) && method_exists( 'ET_Core_PageResource', 'remove_static_resources' ) ) {
			ET_Core_PageResource::remove_static_resources( (string) $post_id, 'all' );
		}
		clean_post_cache( $post_id );
	}
}
