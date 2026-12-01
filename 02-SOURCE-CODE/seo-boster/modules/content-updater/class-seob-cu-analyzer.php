<?php
/**
 * Existing Pages Analyzer & Duplicate Detector.
 *
 * Scans already-published or draft pages (areas-we-serve, pages, custom post types),
 * detects how their content and images are stored (ACF, Divi, Elementor, WP Blocks/Classic),
 * computes city-normalized Duplicate Similarity % and Shared Image overlap across pages,
 * and infers Location, Service, and Focus Keyword context.
 *
 * @package SEO_Boster
 */

defined( 'ABSPATH' ) || exit;

class SEOB_CU_Analyzer {

	/**
	 * Public post types available for scanning/updating (Area Pages first).
	 *
	 * @return array post_type => label
	 */
	public static function public_post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		$out   = array();

		$area_slug = class_exists( 'SEOB_AP_Schema' ) ? SEOB_AP_Schema::POST_TYPE : 'areas-we-serve';
		if ( isset( $types[ $area_slug ] ) ) {
			$out[ $area_slug ] = $types[ $area_slug ]->labels->name . ' (' . $area_slug . ')';
		}
		if ( isset( $types['page'] ) ) {
			$out['page'] = $types['page']->labels->name . ' (page)';
		}
		foreach ( $types as $slug => $obj ) {
			if ( 'attachment' === $slug || isset( $out[ $slug ] ) ) {
				continue;
			}
			$out[ $slug ] = $obj->labels->name . ' (' . $slug . ')';
		}
		return $out;
	}

	/**
	 * Sensible default post type for initial screen load.
	 *
	 * @return string
	 */
	public static function default_post_type() {
		$types = self::public_post_types();
		$area  = class_exists( 'SEOB_AP_Schema' ) ? SEOB_AP_Schema::POST_TYPE : 'areas-we-serve';
		if ( isset( $types[ $area ] ) ) {
			$cnt = wp_count_posts( $area );
			if ( ( (int) ( $cnt->publish ?? 0 ) + (int) ( $cnt->draft ?? 0 ) ) > 0 ) {
				return $area;
			}
		}
		foreach ( array_keys( $types ) as $slug ) {
			if ( preg_match( '/(area|location|service|city)/i', $slug ) ) {
				$cnt = wp_count_posts( $slug );
				if ( ( (int) ( $cnt->publish ?? 0 ) + (int) ( $cnt->draft ?? 0 ) ) > 0 ) {
					return $slug;
				}
			}
		}
		return isset( $types['page'] ) ? 'page' : (string) key( $types );
	}

	/**
	 * Detect which builder / storage layers hold content on a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array ['primary' => string, 'label' => string, 'acf' => bool, 'divi' => bool, 'elementor' => bool, 'blocks' => bool]
	 */
	public static function detect_storage( $post_id ) {
		$post      = get_post( $post_id );
		$content   = $post ? (string) $post->post_content : '';
		$acf_texts = self::extract_acf_text_fields( $post_id );
		$has_acf   = count( $acf_texts ) > 0;
		$el_mode   = (string) get_post_meta( $post_id, '_elementor_edit_mode', true );
		$el_raw    = (string) get_post_meta( $post_id, '_elementor_data', true );
		$el_data   = ( 'builder' === $el_mode && '' !== $el_raw ) ? json_decode( $el_raw, true ) : null;
		$has_el    = is_array( $el_data ) && ! empty( $el_data );
		$has_divi  = ( false !== strpos( $content, '[et_pb_' ) );
		$has_blk   = ( false !== strpos( $content, '<!-- wp:' ) );

		if ( $has_acf && ! $has_divi && ! $has_el ) {
			$primary = 'acf';
			$label   = __( 'ACF Fields', 'seo-boster' );
		} elseif ( $has_acf && strlen( trim( wp_strip_all_tags( $content ) ) ) < 80 ) {
			$primary = 'acf';
			$label   = __( 'ACF Fields', 'seo-boster' );
		} elseif ( $has_divi ) {
			$primary = 'divi';
			$label   = $has_acf ? __( 'Divi + ACF', 'seo-boster' ) : __( 'Divi Builder', 'seo-boster' );
		} elseif ( $has_el ) {
			$primary = 'elementor';
			$label   = $has_acf ? __( 'Elementor + ACF', 'seo-boster' ) : __( 'Elementor', 'seo-boster' );
		} elseif ( $has_acf ) {
			$primary = 'acf';
			$label   = __( 'ACF Fields', 'seo-boster' );
		} elseif ( $has_blk ) {
			$primary = 'gutenberg';
			$label   = __( 'WP Blocks', 'seo-boster' );
		} else {
			$primary = 'classic';
			$label   = __( 'WP Editor', 'seo-boster' );
		}

		return array(
			'primary'   => $primary,
			'label'     => $label,
			'acf'       => $has_acf,
			'divi'      => $has_divi,
			'elementor' => $has_el,
			'blocks'    => $has_blk,
		);
	}

	/**
	 * Infer location/city for an existing page.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function infer_location( $post_id ) {
		$loc = trim( (string) get_post_meta( $post_id, 'location', true ) );
		if ( '' !== $loc ) {
			return $loc;
		}
		foreach ( array( 'location', 'locations', 'service-area', 'service_area', 'city', 'cities' ) as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				$terms = get_the_terms( $post_id, $tax );
				if ( is_array( $terms ) && ! empty( $terms ) ) {
					return trim( (string) $terms[0]->name );
				}
			}
		}
		$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
		if ( preg_match( '/\b(?:in|near|serving|around)\s+([A-Z][A-Za-z.\'\s\-]{1,45}(?:,\s*[A-Z]{2})?)\s*(?:\||$)/u', $title, $m ) ) {
			return trim( $m[1], " \t\n\r\0\x0B|-," );
		}
		if ( preg_match( '/(?:\||-|–|—)\s*([A-Z][A-Za-z.\'\s]{1,35},\s*[A-Z]{2})\s*$/u', $title, $m ) ) {
			return trim( $m[1] );
		}
		if ( preg_match( '/^\s*([A-Z][A-Za-z.\'\s]{1,35},\s*[A-Z]{2})\s*(?:\||-|–|—)/u', $title, $m ) ) {
			return trim( $m[1] );
		}
		if ( preg_match( '/(?:\||-|–|—)\s*([A-Z][A-Za-z.\']+(?:\s+[A-Z][A-Za-z.\']+)?)\s*$/u', $title, $m ) ) {
			$cand = trim( $m[1] );
			if ( ! preg_match( '/\b(?:LLC|Inc|Services?|Company|Group|Corp|Co)\b/i', $cand ) ) {
				return $cand;
			}
		}
		return '';
	}

	/**
	 * Infer service/topic name for an existing page.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $location Optional known location.
	 * @return string
	 */
	public static function infer_service( $post_id, $location = '' ) {
		$svc = trim( (string) get_post_meta( $post_id, '_seob_ap_service', true ) );
		if ( '' === $svc ) {
			$svc = trim( (string) get_post_meta( $post_id, 'service', true ) );
		}
		if ( '' !== $svc ) {
			return $svc;
		}
		$title = html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
		if ( '' !== $location ) {
			$city  = trim( strtok( $location, ',' ) );
			$title = preg_replace( '/\b(?:in|near|serving|around)\s+' . preg_quote( $location, '/' ) . '.*/iu', '', $title );
			if ( $city ) {
				$title = preg_replace( '/\b(?:in|near|serving|around)\s+' . preg_quote( $city, '/' ) . '.*/iu', '', $title );
			}
		}
		$title = preg_replace( '/^(?:best|top|top-rated|premier|affordable)\s+/iu', '', trim( $title ) );
		$title = trim( preg_replace( '/\s*(?:\||–|—).*$/', '', $title ) );
		return $title ? $title : html_entity_decode( get_the_title( $post_id ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Infer focus keyword for an existing page.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function infer_keyword( $post_id ) {
		foreach ( array( 'rank_math_focus_keyword', '_yoast_wpseo_focuskw', '_seob_ap_keyword' ) as $mk ) {
			$v = trim( (string) get_post_meta( $post_id, $mk, true ) );
			if ( '' !== $v ) {
				return $v;
			}
		}
		$loc = self::infer_location( $post_id );
		$svc = self::infer_service( $post_id, $loc );
		$city = $loc ? trim( strtok( $loc, ',' ) ) : '';
		return $city ? trim( $svc . ' in ' . $city ) : $svc;
	}

	/**
	 * Extract editable ACF text/textarea/wysiwyg fields that exist or belong to this post.
	 *
	 * @param int $post_id Post ID.
	 * @return array field_name => [ 'value' => string, 'type' => string, 'key' => string, 'label' => string ]
	 */
	public static function extract_acf_text_fields( $post_id ) {
		$fields   = array();
		$post     = get_post( $post_id );
		$skip_re  = '/^(seo_title|meta_desc|location|service|_seob_.*|.*_button|.*_url|.*_link|.*_phone|.*_tel|.*_email|.*_address|.*_zip|.*_postal|.*_lat|.*_lng|.*_iframe|.*_embed|.*_video|.*_css|.*_code|.*_shortcode)$/i';
		$schema   = class_exists( 'SEOB_AP_Schema' ) ? SEOB_AP_Schema::fields() : array();

		// 1. Live ACF field objects attached to this post.
		if ( function_exists( 'get_field_objects' ) ) {
			$objs = get_field_objects( $post_id, false );
			if ( is_array( $objs ) ) {
				foreach ( $objs as $name => $obj ) {
					$type = isset( $obj['type'] ) ? (string) $obj['type'] : '';
					if ( ! in_array( $type, array( 'text', 'textarea', 'wysiwyg' ), true ) ) {
						continue;
					}
					if ( preg_match( $skip_re, $name ) ) {
						continue;
					}
					$val = isset( $obj['value'] ) ? $obj['value'] : get_post_meta( $post_id, $name, true );
					if ( ! is_scalar( $val ) ) {
						continue;
					}
					$fields[ $name ] = array(
						'value' => (string) $val,
						'type'  => $type,
						'key'   => isset( $obj['key'] ) ? (string) $obj['key'] : '',
						'label' => isset( $obj['label'] ) ? (string) $obj['label'] : $name,
					);
				}
			}
		}

		// 2. Fallback / supplement via raw postmeta + SEO Boster Area schema (works even if ACF isn't active or custom field values exist).
		$all_meta = get_post_meta( $post_id );
		if ( is_array( $all_meta ) ) {
			foreach ( $all_meta as $mk => $vals ) {
				if ( '' === $mk || '_' === $mk[0] || isset( $fields[ $mk ] ) || preg_match( $skip_re, $mk ) ) {
					continue;
				}
				if ( preg_match( '/(_image|image_id|photo|thumbnail|gallery)$/i', $mk ) ) {
					continue;
				}
				$is_schema_text = isset( $schema[ $mk ] ) && in_array( $schema[ $mk ]['type'], array( 'text', 'textarea', 'wysiwyg' ), true );
				$is_acf_ref     = isset( $all_meta[ '_' . $mk ][0] ) && is_string( $all_meta[ '_' . $mk ][0] ) && 0 === strpos( $all_meta[ '_' . $mk ][0], 'field_' );

				if ( ! $is_schema_text && ! $is_acf_ref ) {
					continue;
				}
				$raw_val = isset( $vals[0] ) ? $vals[0] : '';
				if ( ! is_scalar( $raw_val ) || is_numeric( $raw_val ) ) {
					continue;
				}
				$str_val = (string) $raw_val;
				// Ignore pure URLs saved in non-text meta.
				if ( preg_match( '#^https?://\S+$#i', trim( $str_val ) ) ) {
					continue;
				}
				if ( $is_schema_text || strlen( trim( wp_strip_all_tags( $str_val ) ) ) > 0 ) {
					$type = $is_schema_text ? (string) $schema[ $mk ]['type'] : ( false !== strpos( $str_val, '<p>' ) ? 'wysiwyg' : 'text' );
					$fields[ $mk ] = array(
						'value' => $str_val,
						'type'  => $type,
						'key'   => $is_schema_text ? (string) $schema[ $mk ]['key'] : ( isset( $all_meta[ '_' . $mk ][0] ) ? (string) $all_meta[ '_' . $mk ][0] : '' ),
						'label' => $is_schema_text && ! empty( $schema[ $mk ]['label'] ) ? (string) $schema[ $mk ]['label'] : ucwords( str_replace( '_', ' ', $mk ) ),
					);
				}
			}
		}

		// Ensure core Area Page fields are included on areas-we-serve posts even if currently empty so thin pages can be populated cleanly.
		if ( $post && class_exists( 'SEOB_AP_Schema' ) && SEOB_AP_Schema::POST_TYPE === $post->post_type && ! empty( $fields ) ) {
			foreach ( $schema as $name => $def ) {
				if ( isset( $fields[ $name ] ) || preg_match( $skip_re, $name ) ) {
					continue;
				}
				if ( in_array( $def['type'], array( 'text', 'textarea', 'wysiwyg' ), true ) ) {
					// Include primary sections + up to 5 FAQs + boxes if any box/faq pattern exists.
					if ( preg_match( '/^(page_heading|section_[2-7]_(?:heading|main_heading|description|.*_alt_tag)|faq_[1-5]_(?:heading|description)|section_5_box_[1-6]_(?:heading|description))$/', $name ) ) {
						$fields[ $name ] = array(
							'value' => (string) get_post_meta( $post_id, $name, true ),
							'type'  => (string) $def['type'],
							'key'   => (string) $def['key'],
							'label' => ! empty( $def['label'] ) ? (string) $def['label'] : $name,
						);
					}
				}
			}
		}

		return $fields;
	}

	/**
	 * Extract ACF / postmeta image fields present on a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array field_name => ['value' => mixed, 'id' => int, 'url' => string, 'alt_field' => string, 'key' => string, 'return_format' => string, 'is_icon' => bool]
	 */
	public static function extract_acf_image_fields( $post_id ) {
		$out    = array();
		$post   = get_post( $post_id );
		$schema = class_exists( 'SEOB_AP_Schema' ) ? SEOB_AP_Schema::fields() : array();

		if ( function_exists( 'get_field_objects' ) ) {
			$objs = get_field_objects( $post_id, false );
			if ( is_array( $objs ) ) {
				foreach ( $objs as $name => $obj ) {
					if ( ! isset( $obj['type'] ) || 'image' !== $obj['type'] ) {
						continue;
					}
					$raw = get_post_meta( $post_id, $name, true );
					$id  = self::resolve_image_id( $raw );
					$url = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : ( is_string( $raw ) && preg_match( '#^https?://#i', $raw ) ? $raw : '' );
					$out[ $name ] = array(
						'value'         => $raw,
						'id'            => $id,
						'url'           => $url,
						'alt_field'     => isset( $schema[ $name . '_alt_tag' ] ) ? $name . '_alt_tag' : '',
						'key'           => isset( $obj['key'] ) ? (string) $obj['key'] : '',
						'return_format' => isset( $obj['return_format'] ) ? (string) $obj['return_format'] : 'id',
						'is_icon'       => (bool) preg_match( '/icon|logo|same_image/i', $name ),
					);
				}
			}
		}

		$all_meta = get_post_meta( $post_id );
		if ( is_array( $all_meta ) ) {
			foreach ( $all_meta as $mk => $vals ) {
				if ( '' === $mk || '_' === $mk[0] || isset( $out[ $mk ] ) ) {
					continue;
				}
				$is_schema_img = isset( $schema[ $mk ] ) && 'image' === $schema[ $mk ]['type'];
				if ( ! $is_schema_img && ! preg_match( '/(_image|photo|banner_img|hero_img)$/i', $mk ) ) {
					continue;
				}
				if ( preg_match( '/alt_tag$/i', $mk ) ) {
					continue;
				}
				$raw = isset( $vals[0] ) ? $vals[0] : '';
				$id  = self::resolve_image_id( $raw );
				$url = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : ( is_string( $raw ) && preg_match( '#^https?://#i', $raw ) ? $raw : '' );
				if ( $id || $url || $is_schema_img ) {
					$out[ $mk ] = array(
						'value'         => $raw,
						'id'            => $id,
						'url'           => $url,
						'alt_field'     => isset( $schema[ $mk . '_alt_tag' ] ) ? $mk . '_alt_tag' : '',
						'key'           => $is_schema_img ? (string) $schema[ $mk ]['key'] : ( isset( $all_meta[ '_' . $mk ][0] ) ? (string) $all_meta[ '_' . $mk ][0] : '' ),
						'return_format' => $is_schema_img && ! empty( $schema[ $mk ]['return_format'] ) ? (string) $schema[ $mk ]['return_format'] : 'id',
						'is_icon'       => (bool) preg_match( '/icon|logo|same_image/i', $mk ),
					);
				}
			}
		}

		// Include active Area Page image fields if post_type is areas-we-serve.
		if ( $post && class_exists( 'SEOB_AP_Schema' ) && SEOB_AP_Schema::POST_TYPE === $post->post_type ) {
			$used = class_exists( 'SEOB_AP_Design' ) ? SEOB_AP_Design::used_image_fields() : array_keys( SEOB_AP_Schema::image_fields() );
			foreach ( $used as $field ) {
				if ( ! isset( $out[ $field ] ) && isset( $schema[ $field ] ) ) {
					$raw          = get_post_meta( $post_id, $field, true );
					$id           = self::resolve_image_id( $raw );
					$url          = $id ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : ( is_string( $raw ) && preg_match( '#^https?://#i', $raw ) ? $raw : '' );
					$out[ $field ] = array(
						'value'         => $raw,
						'id'            => $id,
						'url'           => $url,
						'alt_field'     => isset( $schema[ $field . '_alt_tag' ] ) ? $field . '_alt_tag' : '',
						'key'           => (string) $schema[ $field ]['key'],
						'return_format' => ! empty( $schema[ $field ]['return_format'] ) ? (string) $schema[ $field ]['return_format'] : 'id',
						'is_icon'       => ( 'section_5_same_image' === $field ),
					);
				}
			}
		}

		return $out;
	}

	/**
	 * Resolve a stored meta value (ID, array, or URL) into a numeric WP attachment ID.
	 *
	 * @param mixed $val Stored meta value.
	 * @return int
	 */
	public static function resolve_image_id( $val ) {
		if ( is_numeric( $val ) && (int) $val > 0 ) {
			return (int) $val;
		}
		if ( is_array( $val ) && ! empty( $val['ID'] ) ) {
			return (int) $val['ID'];
		}
		if ( is_string( $val ) && preg_match( '#^https?://#i', trim( $val ) ) ) {
			$id = attachment_url_to_postid( trim( $val ) );
			return $id ? (int) $id : 0;
		}
		return 0;
	}

	/**
	 * Extract all human-readable plain text from a page (ACF + Elementor + Divi + WP Content).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	public static function extract_plain_text( $post_id ) {
		$chunks = array();
		$post   = get_post( $post_id );

		// 1. ACF text fields.
		foreach ( self::extract_acf_text_fields( $post_id ) as $meta ) {
			if ( '' !== trim( $meta['value'] ) ) {
				$chunks[] = wp_strip_all_tags( $meta['value'] );
			}
		}

		// 2. Elementor data.
		$el_raw = (string) get_post_meta( $post_id, '_elementor_data', true );
		if ( '' !== $el_raw ) {
			$el = json_decode( $el_raw, true );
			if ( is_array( $el ) ) {
				self::collect_elementor_text( $el, $chunks );
			}
		}

		// 3. Post content (Divi shortcodes + Gutenberg + Classic HTML).
		if ( $post && '' !== trim( (string) $post->post_content ) ) {
			$c = (string) $post->post_content;
			// Capture Divi module titles/subheads before removing shortcode brackets.
			if ( preg_match_all( '/\b(?:title|subhead)="([^"@]*)"/i', $c, $tm ) ) {
				foreach ( $tm[1] as $t ) {
					if ( '' !== trim( $t ) && false === strpos( $t, '@ET-DC@' ) ) {
						$chunks[] = wp_strip_all_tags( str_replace( array( '%22', '%91', '%93' ), array( '"', '[', ']' ), $t ) );
					}
				}
			}
			// Remove dynamic Divi markers and shortcode wrappers while preserving inner content.
			$c = preg_replace( '/@ET-DC@[^@]+@/', ' ', $c );
			$c = preg_replace( '/\[\/?(?:et_pb|dnxte)_[^\]]*\]/', ' ', $c );
			$c = preg_replace( '/<!--\s*\/?wp:[^\>]+-->/', ' ', $c );
			$plain = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $c ) ) );
			if ( '' !== $plain ) {
				$chunks[] = $plain;
			}
		}

		return trim( preg_replace( '/\s+/u', ' ', implode( ' ', $chunks ) ) );
	}

	/**
	 * Recursively extract readable text from Elementor widget tree.
	 *
	 * @param array $elements Elementor node list.
	 * @param array $chunks   Collected text strings (by ref).
	 */
	private static function collect_elementor_text( array $elements, array &$chunks ) {
		foreach ( $elements as $el ) {
			if ( ! empty( $el['elType'] ) && 'widget' === $el['elType'] && ! empty( $el['settings'] ) && is_array( $el['settings'] ) ) {
				$s = $el['settings'];
				foreach ( array( 'title', 'editor', 'title_text', 'description_text', 'description' ) as $k ) {
					if ( ! empty( $s[ $k ] ) && is_string( $s[ $k ] ) && empty( $s['__dynamic__'][ $k ] ) ) {
						$chunks[] = wp_strip_all_tags( $s[ $k ] );
					}
				}
				if ( ! empty( $s['tabs'] ) && is_array( $s['tabs'] ) ) {
					foreach ( $s['tabs'] as $tab ) {
						foreach ( array( 'tab_title', 'tab_content' ) as $tk ) {
							if ( ! empty( $tab[ $tk ] ) && is_string( $tab[ $tk ] ) ) {
								$chunks[] = wp_strip_all_tags( $tab[ $tk ] );
							}
						}
					}
				}
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				self::collect_elementor_text( $el['elements'], $chunks );
			}
		}
	}

	/**
	 * Extract active images used on a post (thumbnails + ACF + Divi + Elementor + HTML).
	 *
	 * @param int $post_id Post ID.
	 * @return array List of ['key' => string, 'id' => int, 'url' => string, 'thumb' => string]
	 */
	public static function extract_images( $post_id ) {
		$found = array();
		$seen  = array();

		$add = static function ( $id, $url ) use ( &$found, &$seen ) {
			$id  = (int) $id;
			$url = trim( (string) $url );
			if ( $id > 0 && '' === $url ) {
				$url = (string) wp_get_attachment_image_url( $id, 'medium' );
			}
			$key = $id > 0 ? 'id:' . $id : ( '' !== $url ? 'url:' . md5( $url ) : '' );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				return;
			}
			$seen[ $key ] = true;
			$thumb        = $id > 0 ? (string) wp_get_attachment_image_url( $id, 'thumbnail' ) : $url;
			if ( ! $thumb ) {
				$thumb = $url;
			}
			$found[] = array(
				'key'   => $key,
				'id'    => $id,
				'url'   => $url,
				'thumb' => $thumb,
			);
		};

		// 1. Featured image.
		$thumb_id = (int) get_post_thumbnail_id( $post_id );
		if ( $thumb_id > 0 ) {
			$add( $thumb_id, '' );
		}

		// 2. ACF image fields (skipping icons).
		foreach ( self::extract_acf_image_fields( $post_id ) as $info ) {
			if ( ! empty( $info['is_icon'] ) ) {
				continue;
			}
			if ( ! empty( $info['id'] ) || ! empty( $info['url'] ) ) {
				$add( (int) $info['id'], (string) $info['url'] );
			}
		}

		// 3. Post content (Divi shortcodes + standard HTML img).
		$post = get_post( $post_id );
		if ( $post && '' !== $post->post_content ) {
			$c = (string) $post->post_content;
			if ( preg_match_all( '/\[et_pb_(?:image|blurb)[^\]]*\b(?:src|image)="([^"@]+)"/i', $c, $dm ) ) {
				foreach ( $dm[1] as $src ) {
					if ( ! self::is_logo_or_icon_url( $src ) ) {
						$add( attachment_url_to_postid( $src ), $src );
					}
				}
			}
			if ( preg_match_all( '/\[et_pb_gallery[^\]]*\bgallery_ids="([^"]+)"/i', $c, $gm ) ) {
				foreach ( $gm[1] as $ids_str ) {
					foreach ( explode( ',', $ids_str ) as $gid ) {
						$gid = absint( trim( $gid ) );
						if ( $gid > 0 ) {
							$add( $gid, '' );
						}
					}
				}
			}
			if ( preg_match_all( '/<img\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $c, $im ) ) {
				foreach ( $im[1] as $src ) {
					if ( ! self::is_logo_or_icon_url( $src ) ) {
						$add( attachment_url_to_postid( $src ), $src );
					}
				}
			}
		}

		// 4. Elementor image widgets.
		$el_raw = (string) get_post_meta( $post_id, '_elementor_data', true );
		if ( '' !== $el_raw ) {
			$el = json_decode( $el_raw, true );
			if ( is_array( $el ) ) {
				self::collect_elementor_images( $el, $add );
			}
		}

		return $found;
	}

	/**
	 * Recursively extract non-icon image URLs/IDs from Elementor widgets.
	 *
	 * @param array    $elements Elementor tree.
	 * @param callable $add      Collector callback.
	 */
	private static function collect_elementor_images( array $elements, callable $add ) {
		foreach ( $elements as $el ) {
			if ( ! empty( $el['elType'] ) && 'widget' === $el['elType'] && ! empty( $el['settings'] ) && is_array( $el['settings'] ) ) {
				$s = $el['settings'];
				if ( ! empty( $s['image'] ) && is_array( $s['image'] ) && empty( $s['__dynamic__']['image'] ) ) {
					$id  = isset( $s['image']['id'] ) ? (int) $s['image']['id'] : 0;
					$url = isset( $s['image']['url'] ) ? (string) $s['image']['url'] : '';
					if ( ( $id > 0 || '' !== $url ) && ! self::is_logo_or_icon_url( $url ) ) {
						$add( $id, $url );
					}
				}
				if ( ! empty( $s['gallery'] ) && is_array( $s['gallery'] ) ) {
					foreach ( $s['gallery'] as $g ) {
						$id  = isset( $g['id'] ) ? (int) $g['id'] : 0;
						$url = isset( $g['url'] ) ? (string) $g['url'] : '';
						if ( $id > 0 || '' !== $url ) {
							$add( $id, $url );
						}
					}
				}
			}
			if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
				self::collect_elementor_images( $el['elements'], $add );
			}
		}
	}

	/**
	 * Heuristic check to avoid counting small UI icons / logos as content photos.
	 *
	 * @param string $url Image URL or filename.
	 * @return bool
	 */
	public static function is_logo_or_icon_url( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		$base = strtolower( basename( $path ) );
		if ( preg_match( '/\.svg$/i', $base ) ) {
			return true;
		}
		return (bool) preg_match( '/(logo|icon|favicon|badge|seal|award|arrow|spinner|placeholder)/i', $base );
	}

	/**
	 * Build normalized 5-word shingles with location masked as {city} to expose cloned city templates.
	 *
	 * @param string $plain_text Plain page text.
	 * @param string $location   City/location string.
	 * @return array Hash => true
	 */
	private static function text_shingles( $plain_text, $location ) {
		$text = strtolower( $plain_text );
		if ( '' !== $location ) {
			$city = strtolower( trim( strtok( $location, ',' ) ) );
			if ( strlen( $city ) >= 3 ) {
				$text = str_replace( array( strtolower( $location ), $city ), ' {city} ', $text );
			}
		}
		$text  = preg_replace( '/[^a-z0-9{}\s]+/', ' ', $text );
		$words = array_values( array_filter( preg_split( '/\s+/', trim( $text ) ) ) );
		$count = count( $words );
		if ( $count < 8 ) {
			return array();
		}
		$shingles = array();
		$limit    = min( $count - 4, 400 );
		for ( $i = 0; $i < $limit; $i++ ) {
			$shingles[ substr( md5( $words[ $i ] . ' ' . $words[ $i + 1 ] . ' ' . $words[ $i + 2 ] . ' ' . $words[ $i + 3 ] . ' ' . $words[ $i + 4 ] ), 0, 12 ) ] = true;
		}
		return $shingles;
	}

	/**
	 * Scan posts and enrich every row with storage type, duplicate %, shared image status, and SEO metrics.
	 *
	 * @param array $args Query filters: post_type, post_status, search, location_term, limit.
	 * @return array ['items' => array[], 'stats' => array]
	 */
	public static function scan_posts( array $args = array() ) {
		$post_type   = ! empty( $args['post_type'] ) ? sanitize_key( $args['post_type'] ) : self::default_post_type();
		$post_status = ! empty( $args['post_status'] ) ? sanitize_key( $args['post_status'] ) : 'any';
		$search      = isset( $args['search'] ) ? sanitize_text_field( $args['search'] ) : '';
		$loc_term    = isset( $args['location_term'] ) ? sanitize_key( $args['location_term'] ) : '';
		$limit       = isset( $args['limit'] ) ? min( 300, max( 10, (int) $args['limit'] ) ) : 150;

		$q_args = array(
			'post_type'      => $post_type,
			'post_status'    => 'any' === $post_status ? array( 'publish', 'draft', 'pending', 'private' ) : $post_status,
			'posts_per_page' => $limit,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);
		if ( '' !== $search ) {
			$q_args['s'] = $search;
		}
		$loc_tax = class_exists( 'SEOB_AP_Schema' ) ? SEOB_AP_Schema::TAXONOMY : 'location';
		if ( '' !== $loc_term && taxonomy_exists( $loc_tax ) ) {
			$q_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				array(
					'taxonomy' => $loc_tax,
					'field'    => 'slug',
					'terms'    => $loc_term,
				),
			);
		}

		$posts        = get_posts( $q_args );
		$items        = array();
		$shingle_map  = array();
		$image_counts = array();

		foreach ( $posts as $p ) {
			$loc      = self::infer_location( $p->ID );
			$svc      = self::infer_service( $p->ID, $loc );
			$kw       = self::infer_keyword( $p->ID );
			$storage  = self::detect_storage( $p->ID );
			$plain    = self::extract_plain_text( $p->ID );
			$words    = '' === $plain ? 0 : count( preg_split( '/\s+/u', $plain ) );
			$images   = self::extract_images( $p->ID );
			$shingles = self::text_shingles( $plain, $loc );

			$shingle_map[ $p->ID ] = $shingles;
			foreach ( $images as $img ) {
				$image_counts[ $img['key'] ] = isset( $image_counts[ $img['key'] ] ) ? $image_counts[ $img['key'] ] + 1 : 1;
			}

			$score = 0;
			if ( class_exists( 'SEOB_RankMath_Bridge' ) ) {
				$eval  = SEOB_RankMath_Bridge::evaluate_score( $p->ID, $kw );
				$score = isset( $eval['score'] ) ? (int) $eval['score'] : 0;
			}

			$items[] = array(
				'id'           => (int) $p->ID,
				'title'        => $p->post_title,
				'status'       => $p->post_status,
				'post_type'    => $p->post_type,
				'permalink'    => get_permalink( $p->ID ),
				'edit_link'    => (string) get_edit_post_link( $p->ID ),
				'location'     => $loc,
				'service'      => $svc,
				'keyword'      => $kw,
				'storage'      => $storage,
				'word_count'   => $words,
				'images'       => $images,
				'seo_score'    => $score,
				'has_snapshot' => class_exists( 'SEOB_Backup_Manager' ) && SEOB_Backup_Manager::has_snapshot( $p->ID ),
				'snapshot_tip' => class_exists( 'SEOB_Backup_Manager' ) ? SEOB_Backup_Manager::get_snapshot_info( $p->ID ) : '',
				'last_updated' => (string) get_post_meta( $p->ID, '_seob_cu_updated', true ),
			);
		}

		// Pairwise duplicate comparison (capped cleanly; fastest shingle frequency check).
		$shingle_freq = array();
		foreach ( $shingle_map as $pid => $set ) {
			foreach ( $set as $h => $_ ) {
				$shingle_freq[ $h ] = isset( $shingle_freq[ $h ] ) ? $shingle_freq[ $h ] + 1 : 1;
			}
		}

		$dup_pages   = 0;
		$shared_imgs = 0;
		$thin_pages  = 0;

		foreach ( $items as &$it ) {
			$pid   = $it['id'];
			$set   = isset( $shingle_map[ $pid ] ) ? $shingle_map[ $pid ] : array();
			$total = count( $set );
			$dup   = 0;
			if ( $total > 0 ) {
				foreach ( $set as $h => $_ ) {
					if ( isset( $shingle_freq[ $h ] ) && $shingle_freq[ $h ] > 1 ) {
						++$dup;
					}
				}
				$sim = (int) round( ( $dup / $total ) * 100 );
			} else {
				$sim = 0;
			}

			$shared_count = 0;
			foreach ( $it['images'] as $img ) {
				if ( isset( $image_counts[ $img['key'] ] ) && $image_counts[ $img['key'] ] > 1 ) {
					++$shared_count;
				}
			}

			$it['similarity']        = $sim;
			$it['shared_image_cnt']  = $shared_count;

			if ( $sim >= 35 ) {
				++$dup_pages;
			}
			if ( $shared_count > 0 || empty( $it['images'] ) ) {
				++$shared_imgs;
			}
			if ( $it['word_count'] < 450 ) {
				++$thin_pages;
			}
		}
		unset( $it );

		return array(
			'items' => $items,
			'stats' => array(
				'total'              => count( $items ),
				'duplicate_pages'    => $dup_pages,
				'shared_image_pages' => $shared_imgs,
				'thin_pages'         => $thin_pages,
			),
		);
	}
}
