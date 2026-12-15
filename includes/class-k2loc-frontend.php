<?php
/**
 * [k2_locations] shortcode and front-end assets.
 *
 * @package K2Locations
 */

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode rendering. All contact content is rendered server-side; the map is an enhancement.
 */
class K2loc_Frontend {

	const LAYOUTS = array( 'full', 'map', 'list' );

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_shortcode( 'k2_locations', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'early_enqueue' ), 20 );
		add_action( 'ux_builder_setup', array( __CLASS__, 'ux_builder' ) );
	}

	/**
	 * Script handle for Leaflet. If another plugin already registered "leaflet",
	 * reuse it so Leaflet loads only once. Developers can force a handle with the
	 * k2loc_leaflet_handle filter (return '' to use the bundled copy).
	 *
	 * @return string
	 */
	public static function leaflet_handle() {
		$handle = wp_script_is( 'leaflet', 'registered' ) ? 'leaflet' : 'k2loc-leaflet';
		$handle = apply_filters( 'k2loc_leaflet_handle', $handle );
		return is_string( $handle ) && '' !== $handle ? $handle : 'k2loc-leaflet';
	}

	/**
	 * Register (not enqueue) assets.
	 */
	public static function register_assets() {
		$v = K2LOC_VERSION;
		wp_register_style( 'k2loc', K2LOC_URL . 'assets/css/k2loc.css', array(), $v );
		wp_register_style( 'k2loc-leaflet', K2LOC_URL . 'assets/vendor/leaflet/leaflet.css', array(), '1.9.4' );
		wp_register_script( 'k2loc-leaflet', K2LOC_URL . 'assets/vendor/leaflet/leaflet.js', array(), '1.9.4', array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}

	/**
	 * Register the map script lazily so leaflet_handle() sees other plugins' registrations.
	 */
	private static function register_map_script() {
		if ( ! wp_script_is( 'k2loc', 'registered' ) ) {
			wp_register_script( 'k2loc', K2LOC_URL . 'assets/js/k2loc.js', array( self::leaflet_handle() ), K2LOC_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}

	/**
	 * Enqueue CSS in <head> when the shortcode is in the main post content (avoids a flash of
	 * unstyled content). Shortcodes in footers, widgets or builder blocks are handled at render time.
	 */
	public static function early_enqueue() {
		if ( ! is_singular() ) {
			return;
		}
		$post = get_post();
		if ( ! $post || false === strpos( (string) $post->post_content, '[k2_locations' ) ) {
			return;
		}
		if ( ! preg_match_all( '/' . get_shortcode_regex( array( 'k2_locations' ) ) . '/', $post->post_content, $matches, PREG_SET_ORDER ) ) {
			return;
		}
		wp_enqueue_style( 'k2loc' );
		foreach ( $matches as $m ) {
			$atts   = shortcode_parse_atts( $m[3] );
			$layout = is_array( $atts ) && isset( $atts['layout'] ) ? strtolower( $atts['layout'] ) : 'full';
			if ( in_array( $layout, array( 'full', 'map' ), true ) || ! in_array( $layout, self::LAYOUTS, true ) ) {
				if ( self::has_coordinates( K2loc_Data::enabled_locations() ) ) {
					wp_enqueue_style( 'k2loc-leaflet' );
				}
				break;
			}
		}
	}

	/**
	 * Tile layer settings. Filter k2loc_tile_layer to change provider (e.g. for higher traffic).
	 *
	 * @return array{url:string,attribution:string,options:array}
	 */
	public static function tile_layer() {
		$default = array(
			'url'         => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
			'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
			'options'     => array( 'maxZoom' => 19 ),
		);
		$layer   = apply_filters( 'k2loc_tile_layer', $default );
		if ( ! is_array( $layer ) || empty( $layer['url'] ) || ! is_string( $layer['url'] ) || ! preg_match( '#^https?://[^\s"\'<>]+$#', $layer['url'] ) ) {
			$layer = $default;
		}
		$attribution = isset( $layer['attribution'] ) && is_string( $layer['attribution'] ) ? $layer['attribution'] : '';
		$attribution = wp_kses(
			$attribution,
			array(
				'a' => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
			),
			array( 'http', 'https' )
		);
		$options = array();
		$allowed = array( 'maxZoom', 'minZoom', 'maxNativeZoom', 'subdomains', 'tileSize', 'zoomOffset', 'detectRetina' );
		foreach ( $allowed as $k ) {
			if ( isset( $layer['options'][ $k ] ) && ( is_scalar( $layer['options'][ $k ] ) || is_array( $layer['options'][ $k ] ) ) ) {
				$options[ $k ] = $layer['options'][ $k ];
			}
		}
		return array(
			'url'         => $layer['url'],
			'attribution' => $attribution,
			'options'     => $options,
		);
	}

	/**
	 * Whether any location has coordinates.
	 *
	 * @param array $locations Locations.
	 * @return bool
	 */
	private static function has_coordinates( array $locations ) {
		foreach ( $locations as $loc ) {
			if ( '' !== ( $loc['lat'] ?? '' ) && '' !== ( $loc['lng'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * "Las Vegas, NV 89117".
	 *
	 * @param array $loc Location.
	 * @return string
	 */
	private static function city_line( array $loc ) {
		$state_zip = trim( ( $loc['state'] ?? '' ) . ' ' . ( $loc['zip'] ?? '' ) );
		$city      = (string) ( $loc['city'] ?? '' );
		return ( '' !== $city && '' !== $state_zip ) ? $city . ', ' . $state_zip : $city . $state_zip;
	}

	/**
	 * Shortcode callback.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$settings = K2loc_Data::get();
		$atts     = shortcode_atts(
			array(
				'layout'    => 'full',
				'height'    => '',
				'map_label' => __( 'Map of our locations', 'k2-locations' ),
			),
			$atts,
			'k2_locations'
		);

		$layout = strtolower( trim( (string) $atts['layout'] ) );
		$layout = in_array( $layout, self::LAYOUTS, true ) ? $layout : 'full';
		$height = strtolower( trim( (string) $atts['height'] ) );
		$height = array_key_exists( $height, K2loc_Data::HEIGHTS ) ? $height : $settings['height'];
		$label  = sanitize_text_field( (string) $atts['map_label'] );

		$locations = K2loc_Data::enabled_locations();
		if ( ! $locations ) {
			if ( current_user_can( 'manage_options' ) ) {
				return '<p class="k2loc-admin-note">' . esc_html__( 'K2 Locations: no enabled locations yet (Settings → Locations). Only administrators see this note.', 'k2-locations' ) . '</p>';
			}
			return '';
		}

		$style = '--k2loc-accent:' . $settings['accent'] . ';';
		$attrs = ' style="' . esc_attr( $style ) . '"';
		$h     = ' k2loc--h-' . $height;

		wp_enqueue_style( 'k2loc' );

		if ( 'list' === $layout || ( 'full' === $layout && ! self::has_coordinates( $locations ) ) ) {
			// Cards only; also used when no location has coordinates. No map assets.
			return '<div class="k2loc k2loc--list"' . $attrs . '>' . self::render_cards( $locations ) . '</div>';
		}
		if ( ! self::has_coordinates( $locations ) ) {
			return self::render_compact_list( $locations, 'k2loc k2loc--compact', $style );
		}

		self::register_map_script();
		wp_enqueue_style( 'k2loc-leaflet' );
		wp_enqueue_script( 'k2loc' );

		$map = '<div class="k2loc__map" role="region" aria-label="' . esc_attr( $label ) . '"></div>';
		$cfg = '<script type="application/json" class="k2loc__config">' . wp_json_encode( self::map_config( $locations ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . '</script>';

		if ( 'map' === $layout ) {
			return '<div class="k2loc k2loc--map k2loc--static' . $h . '"' . $attrs . ' data-k2loc-map>'
				. $map
				. self::render_compact_list( $locations, 'k2loc-fallback' )
				. $cfg
				. '</div>';
		}

		// Beside the map, up to 3 cards stack in one column; 4+ flow into a grid.
		$cols = count( $locations ) <= 3 ? ' k2loc--stack' : ' k2loc--grid';
		return '<div class="k2loc k2loc--full k2loc--static' . $h . $cols . '"' . $attrs . ' data-k2loc-map>'
			. '<div class="k2loc__inner">' . $map . self::render_cards( $locations ) . '</div>'
			. $cfg
			. '</div>';
	}

	/**
	 * Data for the map script. Only validated, stored values are passed; the script builds
	 * popups with DOM methods (textContent), never innerHTML.
	 *
	 * @param array $locations Locations.
	 * @return array
	 */
	private static function map_config( array $locations ) {
		$out = array();
		foreach ( $locations as $loc ) {
			$has = '' !== $loc['lat'] && '' !== $loc['lng'];
			$tel = '' !== $loc['phone'] ? K2loc_Data::tel( $loc['phone'] ) : null;
			$out[] = array(
				'n'       => (int) $loc['number'],
				'name'    => $loc['name'],
				'street'  => $loc['street'],
				'city'    => self::city_line( $loc ),
				'phone'   => $tel ? $loc['phone'] : '',
				'tel'     => $tel ? $tel : '',
				'profile' => '' !== $loc['profile_url'] ? esc_url_raw( $loc['profile_url'], array( 'http', 'https' ) ) : '',
				'lat'     => $has ? (float) $loc['lat'] : null,
				'lng'     => $has ? (float) $loc['lng'] : null,
			);
		}
		return array(
			'tiles'     => self::tile_layer(),
			'locations' => $out,
			'i18n'      => array(
				'show'    => /* translators: 1: number, 2: location name */ __( 'Show %1$s, %2$s, on the map', 'k2-locations' ),
				'pin'     => /* translators: 1: number, 2: location name */ __( '%1$s, %2$s', 'k2-locations' ),
				'gmaps'   => __( 'View on Google Maps', 'k2-locations' ),
				'newTab'  => __( '(opens in a new tab)', 'k2-locations' ),
				'call'    => /* translators: %s: phone */ __( 'Call %s', 'k2-locations' ),
			),
		);
	}

	/**
	 * Profile link markup.
	 *
	 * @param string $url   URL.
	 * @param string $class CSS class.
	 * @return string
	 */
	private static function profile_link( $url, $class ) {
		if ( '' === $url ) {
			return '';
		}
		return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url, array( 'http', 'https' ) ) . '" target="_blank" rel="noopener">'
			. esc_html__( 'View on Google Maps', 'k2-locations' ) . ' <span aria-hidden="true">↗</span>'
			. '<span class="k2loc-sr"> ' . esc_html__( '(opens in a new tab)', 'k2-locations' ) . '</span></a>';
	}

	/**
	 * Phone link markup.
	 *
	 * @param string $phone Phone as typed.
	 * @param string $class CSS class.
	 * @return string
	 */
	private static function phone_link( $phone, $class ) {
		$tel = '' !== $phone ? K2loc_Data::tel( $phone ) : null;
		if ( ! $tel ) {
			return '';
		}
		return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $tel, array( 'tel' ) ) . '">' . esc_html( $phone ) . '</a>';
	}

	/**
	 * Cards (server-rendered, usable without JavaScript).
	 *
	 * Card titles are h3: location names sit under the section heading the page builder provides.
	 *
	 * @param array $locations Locations.
	 * @return string
	 */
	private static function render_cards( array $locations ) {
		$html = '<ol class="k2loc-cards">';
		foreach ( $locations as $loc ) {
			$n     = (int) $loc['number'];
			$href  = K2loc_Data::page_href( $loc['page_url'] );
			$title = '' !== $href
				? '<a href="' . esc_url( $href ) . '">' . esc_html( $loc['name'] ) . '</a>'
				: esc_html( $loc['name'] );
			$city  = self::city_line( $loc );
			$addr  = '';
			if ( '' !== $loc['street'] ) {
				$addr .= '<span class="k2loc-card__line">' . esc_html( $loc['street'] ) . '</span>';
			}
			if ( '' !== $city ) {
				$addr .= '<span class="k2loc-card__line">' . esc_html( $city ) . '</span>';
			}
			$links = self::phone_link( $loc['phone'], 'k2loc-card__tel' ) . self::profile_link( $loc['profile_url'], 'k2loc-card__gmaps' );

			$html .= '<li class="k2loc-card" data-k2loc-n="' . $n . '">'
				. '<div class="k2loc-card__body">'
				. '<span class="k2loc-card__num" aria-hidden="true">' . $n . '</span>'
				. '<h3 class="k2loc-card__title">' . $title . '</h3>'
				. ( '' !== $addr ? '<address class="k2loc-card__addr">' . $addr . '</address>' : '' )
				. ( '' !== $links ? '<div class="k2loc-card__links">' . $links . '</div>' : '' )
				. '</div></li>';
		}
		return $html . '</ol>';
	}

	/**
	 * Compact text list: the no-JavaScript fallback for layout="map", and layout="map" without coordinates.
	 *
	 * @param array  $locations Locations.
	 * @param string $classes   Wrapper classes.
	 * @param string $style     Inline style for the wrapper ('' for none).
	 * @return string
	 */
	private static function render_compact_list( array $locations, $classes, $style = '' ) {
		$html  = '<ul class="' . esc_attr( $classes ) . '"' . ( '' !== $style ? ' style="' . esc_attr( $style ) . '"' : '' ) . '>';
		foreach ( $locations as $loc ) {
			$href = K2loc_Data::page_href( $loc['page_url'] );
			$name = '' !== $href
				? '<a class="k2loc-foot__name" href="' . esc_url( $href ) . '">' . esc_html( $loc['name'] ) . '</a>'
				: '<span class="k2loc-foot__name">' . esc_html( $loc['name'] ) . '</span>';
			$addr = implode( ', ', array_filter( array( $loc['street'], self::city_line( $loc ) ), 'strlen' ) );
			if ( '' !== $addr && '' !== $loc['profile_url'] ) {
				$addr = '<a class="k2loc-foot__addr" href="' . esc_url( $loc['profile_url'], array( 'http', 'https' ) ) . '" target="_blank" rel="noopener">' . esc_html( $addr )
					. '<span class="k2loc-sr"> ' . esc_html__( '(Google Maps, opens in a new tab)', 'k2-locations' ) . '</span></a>';
			} elseif ( '' !== $addr ) {
				$addr = '<span class="k2loc-foot__addr">' . esc_html( $addr ) . '</span>';
			}
			$html .= '<li class="k2loc-foot">' . $name
				. ( '' !== $addr ? ' <address class="k2loc-foot__address">' . $addr . '</address>' : '' )
				. self::phone_link( $loc['phone'], 'k2loc-foot__tel' )
				. '</li>';
		}
		return $html . '</ul>';
	}

	/**
	 * Optional native Flatsome UX Builder element (only when Flatsome provides the API).
	 * The plain shortcode also works in any text element.
	 */
	public static function ux_builder() {
		if ( ! function_exists( 'add_ux_builder_shortcode' ) ) {
			return;
		}
		add_ux_builder_shortcode(
			'k2_locations',
			array(
				'name'     => __( 'K2 Locations', 'k2-locations' ),
				'category' => __( 'Content', 'k2-locations' ),
				'options'  => array(
					'layout'  => array(
						'type'    => 'select',
						'heading' => __( 'Layout', 'k2-locations' ),
						'default' => 'full',
						'options' => array(
							'full'   => __( 'Map and cards', 'k2-locations' ),
							'map'    => __( 'Map only', 'k2-locations' ),
							'list'   => __( 'Cards only', 'k2-locations' ),
						),
					),
					'height' => array(
						'type'    => 'select',
						'heading' => __( 'Map height', 'k2-locations' ),
						'default' => '',
						'options' => array(
							''         => __( 'Site default (Settings → Locations)', 'k2-locations' ),
							'compact'  => __( 'Compact', 'k2-locations' ),
							'standard' => __( 'Standard', 'k2-locations' ),
							'tall'     => __( 'Tall', 'k2-locations' ),
						),
					),
				),
			)
		);
	}
}
