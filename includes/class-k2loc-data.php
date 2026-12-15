<?php
/**
 * Storage, validation and formatting of location data.
 *
 * @package K2Locations
 */

defined( 'ABSPATH' ) || exit;

/**
 * Option access and validation helpers. Everything is stored in one option.
 */
class K2loc_Data {

	const OPTION        = 'k2loc_settings';
	const DEFAULT_COLOR = '#196BD7';
	const MAX_LOCATIONS = 100;
	const DEFAULT_HEIGHT = 'compact';

	/**
	 * Map height presets: key => label. Pixel values live in the stylesheet.
	 *
	 * @var array<string,string>
	 */
	const HEIGHTS = array(
		'compact'  => 'Compact',
		'standard' => 'Standard',
		'tall'     => 'Tall',
	);

	/**
	 * Location fields with their maximum lengths.
	 *
	 * @var array<string,int>
	 */
	const FIELDS = array(
		'name'        => 120,
		'street'      => 200,
		'city'        => 100,
		'state'       => 50,
		'zip'         => 20,
		'phone'       => 40,
		'lat'         => 20,
		'lng'         => 20,
		'profile_url' => 500,
		'page_url'    => 500,
	);

	/**
	 * Default (empty) settings. Nothing client-specific.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'version'   => 1,
			'rev'       => 0,
			'accent'    => self::DEFAULT_COLOR,
			'height'    => self::DEFAULT_HEIGHT,
			'locations' => array(),
		);
	}

	/**
	 * Current settings, normalised.
	 *
	 * @return array
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$settings = array_merge( self::defaults(), $stored );
		if ( ! is_array( $settings['locations'] ) ) {
			$settings['locations'] = array();
		}
		$color              = sanitize_hex_color( (string) $settings['accent'] );
		$settings['accent'] = $color ? $color : self::DEFAULT_COLOR;
		$settings['rev']    = (int) $settings['rev'];
		$settings['height'] = self::validate_height( $settings['height'] ) ?? self::DEFAULT_HEIGHT;
		return $settings;
	}

	/**
	 * Save already-validated locations, accent and map height, bumping the revision.
	 *
	 * @param array       $locations Validated locations.
	 * @param string      $accent    Validated hex colour.
	 * @param string|null $height    Validated height preset, or null to keep the current one.
	 * @return array Saved settings.
	 */
	public static function save( array $locations, $accent, $height = null ) {
		$current  = self::get();
		$settings = array(
			'version'   => 1,
			'rev'       => $current['rev'] + 1,
			'accent'    => $accent,
			'height'    => null === $height ? $current['height'] : $height,
			'locations' => array_values( $locations ),
		);
		update_option( self::OPTION, $settings, true );
		return $settings;
	}

	/**
	 * Enabled locations in admin order, numbered from 1.
	 *
	 * @return array
	 */
	public static function enabled_locations() {
		$out = array();
		$n   = 0;
		foreach ( self::get()['locations'] as $loc ) {
			if ( empty( $loc['enabled'] ) || '' === ( $loc['name'] ?? '' ) ) {
				continue;
			}
			$loc['number'] = ++$n;
			$out[]         = $loc;
		}
		return $out;
	}

	/**
	 * New random location id.
	 *
	 * @return string
	 */
	public static function new_id() {
		return 'l' . strtolower( wp_generate_password( 8, false, false ) );
	}

	/**
	 * Whether a raw row has no meaningful content (e.g. the blank "add" row).
	 *
	 * @param array $raw Raw row.
	 * @return bool
	 */
	public static function is_blank_row( array $raw ) {
		foreach ( array_keys( self::FIELDS ) as $field ) {
			if ( isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) && '' !== trim( (string) $raw[ $field ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Validate and sanitise one location.
	 *
	 * @param array $raw Raw, already unslashed input (form row or JSON object).
	 * @return array{0:array,1:array<string,string>} Clean row (raw-ish values kept for redisplay on error) and field => message errors.
	 */
	public static function validate_location( array $raw ) {
		$errors = array();
		$clean  = array();

		foreach ( self::FIELDS as $field => $max ) {
			$value = isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) ? (string) $raw[ $field ] : '';
			if ( 'profile_url' === $field || 'page_url' === $field ) {
				// sanitize_text_field() would strip %xx octets from URLs, so only drop tags and whitespace.
				$value = preg_replace( '/[\s\x00-\x1F\x7F]+/', '', wp_strip_all_tags( $value ) );
			} else {
				$value = trim( sanitize_text_field( $value ) );
			}
			if ( function_exists( 'mb_substr' ) ) {
				$value = mb_substr( $value, 0, $max );
			} else {
				$value = substr( $value, 0, $max );
			}
			$clean[ $field ] = $value;
		}

		$id          = isset( $raw['id'] ) && is_string( $raw['id'] ) ? $raw['id'] : '';
		$clean['id'] = preg_match( '/^[a-z0-9]{1,20}$/', $id ) ? $id : self::new_id();

		$enabled          = $raw['enabled'] ?? true;
		$clean['enabled'] = ( true === $enabled || 1 === $enabled || '1' === $enabled || 'on' === $enabled || 'true' === $enabled );

		if ( '' === $clean['name'] ) {
			$errors['name'] = __( 'Display name is required.', 'k2-locations' );
		}

		if ( '' !== $clean['phone'] && null === self::tel( $clean['phone'] ) ) {
			$errors['phone'] = __( 'Phone needs 7 to 15 digits, e.g. (702) 727-1152 or +1 702 727 1152.', 'k2-locations' );
		}

		// Coordinates: both or neither, numeric, in range. Kept as strings to preserve precision.
		$lat_set = '' !== $clean['lat'];
		$lng_set = '' !== $clean['lng'];
		$number  = '/^-?(?:\d{1,3})(?:\.\d{1,12})?$/';
		if ( $lat_set && ( ! preg_match( $number, $clean['lat'] ) || abs( (float) $clean['lat'] ) > 90 ) ) {
			$errors['lat'] = __( 'Latitude must be a decimal number between -90 and 90.', 'k2-locations' );
		}
		if ( $lng_set && ( ! preg_match( $number, $clean['lng'] ) || abs( (float) $clean['lng'] ) > 180 ) ) {
			$errors['lng'] = __( 'Longitude must be a decimal number between -180 and 180.', 'k2-locations' );
		}
		if ( $lat_set xor $lng_set ) {
			$errors[ $lat_set ? 'lng' : 'lat' ] = __( 'Enter both latitude and longitude, or leave both blank.', 'k2-locations' );
		}

		if ( '' !== $clean['profile_url'] && ! self::is_http_url( $clean['profile_url'] ) ) {
			$errors['profile_url'] = __( 'Google Business Profile URL must start with https:// or http://.', 'k2-locations' );
		}

		if ( '' !== $clean['page_url'] && ! self::is_http_url( $clean['page_url'] ) && ! self::is_site_path( $clean['page_url'] ) ) {
			$errors['page_url'] = __( 'Landing page must be a full https:// URL or a path on this site starting with /, e.g. /summerlin/.', 'k2-locations' );
		}

		return array( $clean, $errors );
	}

	/**
	 * Absolute http(s) URL with a host.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_http_url( $url ) {
		$parts = wp_parse_url( $url );
		return is_array( $parts )
			&& isset( $parts['scheme'], $parts['host'] )
			&& in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true )
			&& '' !== $parts['host']
			&& esc_url_raw( $url, array( 'http', 'https' ) ) !== '';
	}

	/**
	 * Root-relative path on this site, like /summerlin/ (not protocol-relative //host).
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_site_path( $path ) {
		return (bool) preg_match( '#^/(?!/)[^\s\\\\<>"]*$#', $path );
	}

	/**
	 * Resolve a stored landing page value to a URL.
	 *
	 * @param string $value Stored value.
	 * @return string
	 */
	public static function page_href( $value ) {
		if ( '' === $value ) {
			return '';
		}
		return self::is_site_path( $value ) ? home_url( $value ) : $value;
	}

	/**
	 * Normalised tel: URI for a phone string, or null when invalid.
	 * US/Canada 10-digit numbers get +1. Numbers written with a leading + keep their country code.
	 *
	 * @param string $phone Phone as typed.
	 * @return string|null E.g. "tel:+17027271152".
	 */
	public static function tel( $phone ) {
		$phone  = trim( (string) $phone );
		$digits = preg_replace( '/\D+/', '', $phone );
		$len    = strlen( $digits );
		if ( $len < 7 || $len > 15 ) {
			return null;
		}
		if ( '+' === substr( $phone, 0, 1 ) ) {
			return 'tel:+' . $digits;
		}
		if ( 10 === $len ) {
			return 'tel:+1' . $digits;
		}
		if ( 11 === $len && '1' === $digits[0] ) {
			return 'tel:+' . $digits;
		}
		return 'tel:' . $digits;
	}

	/**
	 * Validate a map height preset.
	 *
	 * @param mixed $value Input.
	 * @return string|null Preset key, or null when invalid. Empty input means the default.
	 */
	public static function validate_height( $value ) {
		$value = is_string( $value ) ? strtolower( trim( $value ) ) : '';
		if ( '' === $value ) {
			return self::DEFAULT_HEIGHT;
		}
		return array_key_exists( $value, self::HEIGHTS ) ? $value : null;
	}

	/**
	 * Validate an accent colour.
	 *
	 * @param mixed $value Input.
	 * @return string|null Hex colour or null when invalid.
	 */
	public static function validate_color( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		if ( '' === $value ) {
			return self::DEFAULT_COLOR;
		}
		$color = sanitize_hex_color( $value );
		return $color ? $color : null;
	}
}
