<?php
/**
 * Settings → Locations admin screen.
 *
 * @package K2Locations
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen, save, import and export handlers.
 */
class K2loc_Admin {

	const SLUG       = 'k2-locations';
	const MAX_IMPORT = 204800; // 200 KB is far more than 100 locations need.

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	private static $hook = '';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_k2loc_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_k2loc_import', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_k2loc_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( K2LOC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Settings → Locations.
	 */
	public static function menu() {
		self::$hook = (string) add_options_page(
			__( 'Locations', 'k2-locations' ),
			__( 'Locations', 'k2-locations' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'k2-locations' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin assets, only on this screen.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'k2loc-admin', K2LOC_URL . 'assets/css/k2loc-admin.css', array(), K2LOC_VERSION );
		wp_enqueue_script( 'k2loc-admin', K2LOC_URL . 'assets/js/k2loc-admin.js', array(), K2LOC_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'k2loc-admin',
			'k2locAdmin',
			array(
				'moved'     => /* translators: 1: location name, 2: position, 3: total */ __( '%1$s moved to position %2$d of %3$d. Save changes to keep the new order.', 'k2-locations' ),
				'first'     => /* translators: %s: location name */ __( '%s is already first.', 'k2-locations' ),
				'last'      => /* translators: %s: location name */ __( '%s is already last.', 'k2-locations' ),
				'added'     => __( 'New location added at the end of the list.', 'k2-locations' ),
				'untitled'  => __( 'New location', 'k2-locations' ),
				'position'  => /* translators: 1: position, 2: total */ __( 'Position %1$d of %2$d', 'k2-locations' ),
				'shownAs'   => /* translators: %d: number shown on the site */ __( 'Shown as #%d', 'k2-locations' ),
				'hidden'    => __( 'Hidden', 'k2-locations' ),
				'deleting'  => __( 'Will be deleted on save', 'k2-locations' ),
				'moveUp'    => /* translators: %s: location name */ __( 'Move %s up', 'k2-locations' ),
				'moveDown'  => /* translators: %s: location name */ __( 'Move %s down', 'k2-locations' ),
				'copied'    => __( 'Copied', 'k2-locations' ),
				'unsaved'   => __( 'You have unsaved changes.', 'k2-locations' ),
			)
		);
	}

	/**
	 * URL of the settings page.
	 *
	 * @return string
	 */
	public static function page_url() {
		return admin_url( 'options-general.php?page=' . self::SLUG );
	}

	/* --------------------------------------------------------------------- */
	/* Handlers                                                              */
	/* --------------------------------------------------------------------- */

	/**
	 * Common capability and nonce check.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage locations.', 'k2-locations' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Save the locations form (also handles no-JS reordering).
	 */
	public static function handle_save() {
		self::guard( 'k2loc_save' );

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		$post    = isset( $_POST['k2loc'] ) && is_array( $_POST['k2loc'] ) ? wp_unslash( $_POST['k2loc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated field by field below.
		$move    = isset( $_POST['k2loc_move'] ) ? sanitize_text_field( wp_unslash( $_POST['k2loc_move'] ) ) : '';
		$rev     = isset( $_POST['k2loc_rev'] ) ? (int) $_POST['k2loc_rev'] : -1;
		$confirm = ! empty( $_POST['k2loc_overwrite'] );
		// phpcs:enable

		$current  = K2loc_Data::get();
		$errors   = array();
		$messages = array();
		$rows     = array(); // key => clean row.

		$accent_raw = isset( $post['accent'] ) && is_string( $post['accent'] ) ? $post['accent'] : '';
		$accent     = K2loc_Data::validate_color( $accent_raw );
		if ( null === $accent ) {
			$messages[] = __( 'Accent color must be a hex color such as #196BD7.', 'k2-locations' );
			$accent     = sanitize_text_field( $accent_raw );
		}
		$height = K2loc_Data::validate_height( $post['height'] ?? '' );
		if ( null === $height ) {
			$messages[] = __( 'Choose a map height.', 'k2-locations' );
			$height     = K2loc_Data::DEFAULT_HEIGHT;
		}

		$raw_rows = isset( $post['locations'] ) && is_array( $post['locations'] ) ? $post['locations'] : array();
		foreach ( $raw_rows as $key => $raw ) {
			$key = (string) $key;
			if ( ! is_array( $raw ) || ! preg_match( '/^[a-z0-9]{1,20}$/', $key ) ) {
				continue;
			}
			if ( ! empty( $raw['delete'] ) ) {
				continue;
			}
			$is_new = 0 === strpos( $key, 'new' );
			if ( $is_new && K2loc_Data::is_blank_row( $raw ) ) {
				continue;
			}
			$raw['enabled'] = ! empty( $raw['enabled'] ) ? '1' : '0';
			$raw['id']      = $is_new ? '' : $key;
			list( $clean, $row_errors ) = K2loc_Data::validate_location( $raw );
			if ( $is_new ) {
				$clean['id'] = $key; // Keep the form key until saved, so errors can be shown in place.
			}
			$rows[ $key ] = $clean;
			if ( $row_errors ) {
				$errors[ $key ] = $row_errors;
			}
		}

		if ( count( $rows ) > K2loc_Data::MAX_LOCATIONS ) {
			/* translators: %d: maximum */
			$messages[] = sprintf( __( 'A site can have at most %d locations.', 'k2-locations' ), K2loc_Data::MAX_LOCATIONS );
		}

		// Apply a no-JS move request ("key:up" / "key:down").
		$moved_key = '';
		if ( preg_match( '/^([a-z0-9]{1,20}):(up|down)$/', $move, $m ) && isset( $rows[ $m[1] ] ) ) {
			$keys = array_keys( $rows );
			$i    = array_search( $m[1], $keys, true );
			$j    = 'up' === $m[2] ? $i - 1 : $i + 1;
			if ( $j >= 0 && $j < count( $keys ) ) {
				list( $keys[ $i ], $keys[ $j ] ) = array( $keys[ $j ], $keys[ $i ] );
				$reordered                       = array();
				foreach ( $keys as $k ) {
					$reordered[ $k ] = $rows[ $k ];
				}
				$rows = $reordered;
			}
			$moved_key = $m[1];
		}

		// Someone saved or imported in another window since this form was loaded.
		$conflict = $rev !== $current['rev'] && ! $confirm;
		if ( $conflict ) {
			$messages[] = __( 'Locations were changed in another window or by another user after this page was loaded. Nothing was saved. Review the form below (it shows your edits), then tick "Overwrite the newer version" and save again, or reload the page to discard your edits.', 'k2-locations' );
		}

		if ( $errors || $messages ) {
			if ( $errors ) {
				array_unshift( $messages, __( 'Nothing was saved. Fix the highlighted fields and save again.', 'k2-locations' ) );
			}
			set_transient(
				self::form_key(),
				array(
					'accent'   => $accent,
					'height'   => $height,
					'rows'     => $rows,
					'errors'   => $errors,
					'rev'      => $current['rev'],
					'conflict' => $conflict,
				),
				15 * MINUTE_IN_SECONDS
			);
			self::notice( 'error', $messages );
			self::redirect();
		}

		$final = array();
		foreach ( $rows as $key => $row ) {
			if ( 0 === strpos( $key, 'new' ) ) {
				$row['id'] = K2loc_Data::new_id();
			}
			if ( $key === $moved_key ) {
				$moved_key = $row['id'];
			}
			$final[] = $row;
		}
		K2loc_Data::save( $final, $accent, $height );
		delete_transient( self::form_key() );

		self::notice( 'success', array( $moved_key ? __( 'Order updated and saved.', 'k2-locations' ) : __( 'Locations saved.', 'k2-locations' ) ) );
		self::redirect( $moved_key ? 'k2loc-row-' . $moved_key : '' );
	}

	/**
	 * Import locations from a JSON file or pasted JSON.
	 */
	public static function handle_import() {
		self::guard( 'k2loc_import' );

		$json = '';
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in guard().
		if ( isset( $_FILES['k2loc_file']['tmp_name'], $_FILES['k2loc_file']['error'], $_FILES['k2loc_file']['size'] )
			&& UPLOAD_ERR_OK === (int) $_FILES['k2loc_file']['error']
			&& is_uploaded_file( $_FILES['k2loc_file']['tmp_name'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		) {
			if ( (int) $_FILES['k2loc_file']['size'] > self::MAX_IMPORT ) {
				self::notice( 'error', array( __( 'Import file is too large.', 'k2-locations' ) ) );
				self::redirect( 'k2loc-import' );
			}
			$json = (string) file_get_contents( $_FILES['k2loc_file']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		} elseif ( isset( $_POST['k2loc_json'] ) ) {
			$json = (string) wp_unslash( $_POST['k2loc_json'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- decoded and validated below.
		}
		$replace = ! empty( $_POST['k2loc_replace'] );
		// phpcs:enable

		$json = trim( preg_replace( '/^\xEF\xBB\xBF/', '', $json ) );
		if ( '' === $json ) {
			self::notice( 'error', array( __( 'Choose a JSON file or paste JSON to import.', 'k2-locations' ) ) );
			self::redirect( 'k2loc-import' );
		}
		if ( strlen( $json ) > self::MAX_IMPORT ) {
			self::notice( 'error', array( __( 'Import is too large.', 'k2-locations' ) ) );
			self::redirect( 'k2loc-import' );
		}

		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			self::notice( 'error', array( __( 'That is not valid JSON. Nothing was imported.', 'k2-locations' ) ) );
			self::redirect( 'k2loc-import' );
		}
		$list = isset( $data['locations'] ) ? $data['locations'] : ( k2loc_array_is_list( $data ) ? $data : null );
		if ( ! is_array( $list ) || ! k2loc_array_is_list( $list ) || ! $list ) {
			self::notice( 'error', array( __( 'The JSON needs a non-empty "locations" list. Nothing was imported.', 'k2-locations' ) ) );
			self::redirect( 'k2loc-import' );
		}

		$current  = K2loc_Data::get();
		$messages = array();

		if ( count( $list ) > K2loc_Data::MAX_LOCATIONS ) {
			/* translators: %d: maximum */
			$messages[] = sprintf( __( 'A site can have at most %d locations.', 'k2-locations' ), K2loc_Data::MAX_LOCATIONS );
		}

		$accent = $current['accent'];
		if ( isset( $data['accent'] ) ) {
			$accent = K2loc_Data::validate_color( $data['accent'] );
			if ( null === $accent ) {
				$messages[] = __( '"accent" must be a hex color such as #196BD7.', 'k2-locations' );
			}
		}

		$height = null; // Keep the current height unless the file sets one.
		if ( isset( $data['height'] ) ) {
			$height = K2loc_Data::validate_height( $data['height'] );
			if ( null === $height ) {
				$messages[] = __( '"height" must be compact, standard or tall.', 'k2-locations' );
			}
		}

		$clean_list = array();
		$labels     = array(
			'name'        => __( 'Display name', 'k2-locations' ),
			'phone'       => __( 'Phone', 'k2-locations' ),
			'lat'         => __( 'Latitude', 'k2-locations' ),
			'lng'         => __( 'Longitude', 'k2-locations' ),
			'profile_url' => __( 'Google Business Profile URL', 'k2-locations' ),
			'page_url'    => __( 'Landing page', 'k2-locations' ),
		);
		foreach ( $list as $i => $raw ) {
			if ( ! is_array( $raw ) ) {
				/* translators: %d: item number */
				$messages[] = sprintf( __( 'Location %d is not an object.', 'k2-locations' ), $i + 1 );
				continue;
			}
			// Numbers in JSON (e.g. coordinates) are accepted, but strings are recommended for precision.
			foreach ( array( 'lat', 'lng', 'phone', 'zip' ) as $f ) {
				if ( isset( $raw[ $f ] ) && ( is_int( $raw[ $f ] ) || is_float( $raw[ $f ] ) ) ) {
					$raw[ $f ] = (string) $raw[ $f ];
				}
			}
			unset( $raw['id'] );
			list( $clean, $errs ) = K2loc_Data::validate_location( $raw );
			foreach ( $errs as $field => $msg ) {
				/* translators: 1: item number, 2: name, 3: field label, 4: message */
				$messages[] = sprintf( __( 'Location %1$d (%2$s), %3$s: %4$s', 'k2-locations' ), $i + 1, '' !== $clean['name'] ? $clean['name'] : '?', $labels[ $field ] ?? $field, $msg );
			}
			$clean_list[] = $clean;
		}

		if ( $messages ) {
			array_unshift( $messages, __( 'Import rejected. Nothing was changed.', 'k2-locations' ) );
			self::notice( 'error', $messages );
			self::redirect( 'k2loc-import' );
		}

		$existing = count( $current['locations'] );
		if ( $existing > 0 && ! $replace ) {
			self::notice(
				'error',
				array(
					/* translators: %d: number of locations */
					sprintf( _n( 'This site already has %d location. Nothing was imported. To replace it, tick "Replace all existing locations" (export first if you want a backup).', 'This site already has %d locations. Nothing was imported. To replace them, tick "Replace all existing locations" (export first if you want a backup).', $existing, 'k2-locations' ), $existing ),
				)
			);
			self::redirect( 'k2loc-import' );
		}

		K2loc_Data::save( $clean_list, $accent, $height );
		delete_transient( self::form_key() );
		self::notice(
			'success',
			array(
				/* translators: %d: number of locations */
				sprintf( _n( 'Imported %d location.', 'Imported %d locations.', count( $clean_list ), 'k2-locations' ), count( $clean_list ) ),
			)
		);
		self::redirect();
	}

	/**
	 * Download the current settings as JSON (same format the importer accepts).
	 */
	public static function handle_export() {
		self::guard( 'k2loc_export' );
		$settings  = K2loc_Data::get();
		$locations = array();
		foreach ( $settings['locations'] as $loc ) {
			$row = array( 'enabled' => ! empty( $loc['enabled'] ) );
			foreach ( array_keys( K2loc_Data::FIELDS ) as $f ) {
				$row[ $f ] = (string) ( $loc[ $f ] ?? '' );
			}
			$locations[] = $row;
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="k2-locations-' . sanitize_file_name( (string) $host ) . '-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode(
			array(
				'k2loc_version' => 1,
				'accent'        => $settings['accent'],
				'height'        => $settings['height'],
				'locations'     => $locations,
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		exit;
	}

	/* --------------------------------------------------------------------- */
	/* Helpers                                                               */
	/* --------------------------------------------------------------------- */

	/**
	 * Per-user transient key for a rejected form.
	 *
	 * @return string
	 */
	private static function form_key() {
		return 'k2loc_form_' . get_current_user_id();
	}

	/**
	 * Queue a notice for the next page load.
	 *
	 * @param string $type     success|error.
	 * @param array  $messages Messages.
	 */
	private static function notice( $type, array $messages ) {
		set_transient( 'k2loc_notice_' . get_current_user_id(), array( 'type' => $type, 'messages' => $messages ), 5 * MINUTE_IN_SECONDS );
	}

	/**
	 * Redirect back to the settings page and stop.
	 *
	 * @param string $anchor Optional fragment.
	 */
	private static function redirect( $anchor = '' ) {
		wp_safe_redirect( self::page_url() . ( $anchor ? '#' . $anchor : '' ) );
		exit;
	}

	/* --------------------------------------------------------------------- */
	/* Screen                                                                */
	/* --------------------------------------------------------------------- */

	/**
	 * Render Settings → Locations.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = K2loc_Data::get();
		$form     = get_transient( self::form_key() );
		$notice   = get_transient( 'k2loc_notice_' . get_current_user_id() );
		delete_transient( 'k2loc_notice_' . get_current_user_id() );
		delete_transient( self::form_key() );

		if ( is_array( $form ) ) {
			$accent   = (string) $form['accent'];
			$height   = (string) ( $form['height'] ?? $settings['height'] );
			$rows     = (array) $form['rows'];
			$errors   = (array) $form['errors'];
			$rev      = (int) $form['rev'];
			$conflict = ! empty( $form['conflict'] );
		} else {
			$accent   = $settings['accent'];
			$height   = $settings['height'];
			$rows     = array();
			foreach ( $settings['locations'] as $loc ) {
				$rows[ $loc['id'] ] = $loc;
			}
			$errors   = array();
			$rev      = $settings['rev'];
			$conflict = false;
		}

		$total   = count( $rows );
		$shown   = 0;
		$color_ok = K2loc_Data::validate_color( $accent );
		?>
		<div class="wrap k2loc-admin">
			<h1><?php esc_html_e( 'Locations', 'k2-locations' ); ?></h1>

			<?php if ( is_array( $notice ) && ! empty( $notice['messages'] ) ) : ?>
				<div class="notice notice-<?php echo 'success' === $notice['type'] ? 'success' : 'error'; ?>" role="<?php echo 'success' === $notice['type'] ? 'status' : 'alert'; ?>">
					<?php foreach ( (array) $notice['messages'] as $msg ) : ?>
						<p><?php echo esc_html( $msg ); ?></p>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<p class="k2loc-admin__intro"><?php esc_html_e( 'One ordered list of offices for this site. Enabled locations are numbered in this order everywhere the shortcode appears.', 'k2-locations' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="k2loc-form" novalidate>
				<input type="hidden" name="action" value="k2loc_save">
				<input type="hidden" name="k2loc_rev" value="<?php echo esc_attr( (string) $rev ); ?>">
				<?php wp_nonce_field( 'k2loc_save' ); ?>

				<h2><?php esc_html_e( 'Appearance', 'k2-locations' ); ?></h2>
				<p class="k2loc-field k2loc-field--color">
					<label for="k2loc-accent"><?php esc_html_e( 'Accent color', 'k2-locations' ); ?></label>
					<span class="k2loc-color-wrap">
						<input type="color" class="k2loc-color-swatch" value="<?php echo esc_attr( $color_ok ? $color_ok : K2loc_Data::DEFAULT_COLOR ); ?>" aria-label="<?php esc_attr_e( 'Pick accent color', 'k2-locations' ); ?>" tabindex="-1" hidden>
						<input type="text" id="k2loc-accent" name="k2loc[accent]" value="<?php echo esc_attr( $accent ); ?>" class="regular-text code k2loc-color-text" pattern="#[0-9A-Fa-f]{3}([0-9A-Fa-f]{3})?" aria-describedby="k2loc-accent-help" <?php echo $color_ok ? '' : 'aria-invalid="true"'; ?>>
					</span>
					<span id="k2loc-accent-help" class="description"><?php esc_html_e( 'Numbered circles, pins and links. Default #196BD7.', 'k2-locations' ); ?></span>
				</p>
				<fieldset class="k2loc-field k2loc-field--height">
					<legend><?php esc_html_e( 'Map height', 'k2-locations' ); ?></legend>
					<?php
					$height_help = array(
						'compact'  => __( 'Compact: 300px on desktop, 240px on phones', 'k2-locations' ),
						'standard' => __( 'Standard: 380px on desktop, 300px on phones', 'k2-locations' ),
						'tall'     => __( 'Tall: 480px on desktop, 360px on phones', 'k2-locations' ),
					);
					foreach ( $height_help as $key => $text ) :
						?>
						<label class="k2loc-radio"><input type="radio" name="k2loc[height]" value="<?php echo esc_attr( $key ); ?>" <?php checked( $height, $key ); ?>> <?php echo esc_html( $text ); ?></label>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Site default. Beside the map, cards stretch to the same height; if the cards need more room, the map grows to match. Override per page with height="compact|standard|tall".', 'k2-locations' ); ?></p>
				</fieldset>

				<h2><?php esc_html_e( 'Locations', 'k2-locations' ); ?></h2>
				<div class="k2loc-rows" data-k2loc-rows>
					<?php
					$pos = 0;
					foreach ( $rows as $key => $loc ) {
						++$pos;
						$number = ( ! empty( $loc['enabled'] ) && '' !== ( $loc['name'] ?? '' ) ) ? ++$shown : 0;
						self::render_row( (string) $key, $loc, $errors[ $key ] ?? array(), $pos, $total, $number );
					}
					if ( ! $rows ) {
						echo '<p class="k2loc-empty" data-k2loc-empty>' . esc_html__( 'No locations yet. Add one below or import a JSON file.', 'k2-locations' ) . '</p>';
					}
					?>
				</div>

				<div class="k2loc-add" data-k2loc-nojs>
					<?php if ( ! isset( $rows['new0'] ) ) : ?>
						<details <?php echo $rows ? '' : 'open'; ?>>
							<summary><?php esc_html_e( 'Add a location', 'k2-locations' ); ?></summary>
							<?php self::render_row( 'new0', array( 'enabled' => true ), array(), $total + 1, $total + 1, 0 ); ?>
						</details>
					<?php endif; ?>
				</div>
				<p class="k2loc-add-js" hidden>
					<button type="button" class="button" data-k2loc-add><?php esc_html_e( 'Add location', 'k2-locations' ); ?></button>
				</p>
				<template id="k2loc-row-template"><?php self::render_row( '__KEY__', array( 'enabled' => true ), array(), 0, 0, 0 ); ?></template>

				<?php if ( $conflict ) : ?>
					<p class="k2loc-overwrite">
						<label><input type="checkbox" name="k2loc_overwrite" value="1"> <?php esc_html_e( 'Overwrite the newer version with this form', 'k2-locations' ); ?></label>
					</p>
				<?php endif; ?>

				<p class="submit">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save changes', 'k2-locations' ); ?></button>
					<span class="k2loc-dirty" data-k2loc-dirty hidden><?php esc_html_e( 'Unsaved changes', 'k2-locations' ); ?></span>
				</p>
				<div class="screen-reader-text" aria-live="polite" data-k2loc-live></div>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Shortcodes', 'k2-locations' ); ?></h2>
			<p><?php esc_html_e( 'Paste into a Shortcode block or a Flatsome UX Builder text element (or use the K2 Locations element). Add section titles, padding and buttons around it in the page builder.', 'k2-locations' ); ?></p>
			<table class="widefat striped k2loc-codes">
				<tbody>
				<?php
				$codes = array(
					'[k2_locations]'                 => __( 'Map on the left, cards on the right (stacks on narrow screens).', 'k2-locations' ),
					'[k2_locations layout="map"]'    => __( 'Map only.', 'k2-locations' ),
					'[k2_locations layout="list"]'   => __( 'Cards only, filling the row (no map assets).', 'k2-locations' ),
					'[k2_locations height="tall"]'   => __( 'Any layout with a different map height: compact, standard or tall.', 'k2-locations' ),
				);
				$i     = 0;
				foreach ( $codes as $code => $desc ) :
					++$i;
					?>
					<tr>
						<td><input type="text" readonly class="code k2loc-code" id="k2loc-code-<?php echo (int) $i; ?>" value="<?php echo esc_attr( $code ); ?>" aria-describedby="k2loc-code-desc-<?php echo (int) $i; ?>" size="32"></td>
						<td id="k2loc-code-desc-<?php echo (int) $i; ?>"><?php echo esc_html( $desc ); ?></td>
						<td><button type="button" class="button k2loc-copy" data-k2loc-copy="k2loc-code-<?php echo (int) $i; ?>" hidden><?php esc_html_e( 'Copy', 'k2-locations' ); ?></button></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">
				<?php esc_html_e( 'Optional: map_label="…" sets the map’s accessible name (default “Map of our locations”).', 'k2-locations' ); ?>
			</p>

			<hr>
			<h2 id="k2loc-import"><?php esc_html_e( 'Import / export', 'k2-locations' ); ?></h2>
			<p><?php esc_html_e( 'Import replaces the whole list from a K2 Locations JSON file. The import is checked in full first; if any location is invalid nothing changes.', 'k2-locations' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="k2loc-import">
				<input type="hidden" name="action" value="k2loc_import">
				<?php wp_nonce_field( 'k2loc_import' ); ?>
				<p>
					<label for="k2loc-file"><?php esc_html_e( 'JSON file', 'k2-locations' ); ?></label><br>
					<input type="file" id="k2loc-file" name="k2loc_file" accept=".json,application/json">
				</p>
				<p>
					<label for="k2loc-json"><?php esc_html_e( 'Or paste JSON', 'k2-locations' ); ?></label><br>
					<textarea id="k2loc-json" name="k2loc_json" rows="5" class="large-text code"></textarea>
				</p>
				<?php if ( count( $settings['locations'] ) > 0 ) : ?>
					<p>
						<label><input type="checkbox" name="k2loc_replace" value="1">
						<?php
						/* translators: %d: number of locations */
						echo esc_html( sprintf( _n( 'Replace all existing locations (%d will be removed)', 'Replace all existing locations (%d will be removed)', count( $settings['locations'] ), 'k2-locations' ), count( $settings['locations'] ) ) );
						?>
						</label>
					</p>
				<?php endif; ?>
				<p>
					<button type="submit" class="button"><?php esc_html_e( 'Import', 'k2-locations' ); ?></button>
					<?php if ( count( $settings['locations'] ) > 0 ) : ?>
						<a class="button button-link" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=k2loc_export' ), 'k2loc_export' ) ); ?>"><?php esc_html_e( 'Export current locations (JSON)', 'k2-locations' ); ?></a>
					<?php endif; ?>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * One location fieldset.
	 *
	 * @param string $key    Form key (location id, newN or __KEY__).
	 * @param array  $loc    Values.
	 * @param array  $errors field => message.
	 * @param int    $pos    Position (1-based).
	 * @param int    $total  Total rows.
	 * @param int    $number Number shown on the site, 0 when hidden.
	 */
	private static function render_row( $key, array $loc, array $errors, $pos, $total, $number ) {
		$base  = 'k2loc[locations][' . $key . ']';
		$idp   = 'k2loc-' . $key . '-';
		$name  = (string) ( $loc['name'] ?? '' );
		$label = '' !== $name ? $name : __( 'New location', 'k2-locations' );
		$val   = static function ( $f ) use ( $loc ) {
			return (string) ( $loc[ $f ] ?? '' );
		};
		$fields = array(
			'name'        => array( __( 'Display name', 'k2-locations' ), __( 'e.g. Summerlin', 'k2-locations' ), 'text', 'k2loc-field--wide' ),
			'street'      => array( __( 'Street and suite', 'k2-locations' ), __( 'e.g. 8687 W Sahara Ave, Ste 120', 'k2-locations' ), 'text', 'k2loc-field--wide' ),
			'city'        => array( __( 'City', 'k2-locations' ), '', 'text', '' ),
			'state'       => array( __( 'State', 'k2-locations' ), '', 'text', 'k2loc-field--short' ),
			'zip'         => array( __( 'ZIP', 'k2-locations' ), '', 'text', 'k2loc-field--short' ),
			'phone'       => array( __( 'Phone', 'k2-locations' ), __( 'Shown as typed; the call link is normalized, e.g. +17027271152.', 'k2-locations' ), 'tel', '' ),
			'lat'         => array( __( 'Latitude', 'k2-locations' ), __( 'Decimal, e.g. 36.1429246. Leave both blank to hide the pin.', 'k2-locations' ), 'text', '' ),
			'lng'         => array( __( 'Longitude', 'k2-locations' ), __( 'Decimal, e.g. -115.2821682.', 'k2-locations' ), 'text', '' ),
			'profile_url' => array( __( 'Google Business Profile URL', 'k2-locations' ), __( 'Optional. Shown as “View on Google Maps ↗”.', 'k2-locations' ), 'url', 'k2loc-field--wide' ),
			'page_url'    => array( __( 'Local landing page', 'k2-locations' ), __( 'Optional. Full URL or a path on this site, e.g. /summerlin/. Links the title.', 'k2-locations' ), 'text', 'k2loc-field--wide' ),
		);
		$status = $number
			/* translators: %d: number shown on the site */
			? sprintf( __( 'Shown as #%d', 'k2-locations' ), $number )
			: __( 'Hidden', 'k2-locations' );
		?>
		<fieldset class="k2loc-row<?php echo $errors ? ' has-error' : ''; ?>" id="k2loc-row-<?php echo esc_attr( $key ); ?>" data-k2loc-row data-key="<?php echo esc_attr( $key ); ?>">
			<legend>
				<span data-k2loc-pos><?php echo esc_html( sprintf( /* translators: 1: position, 2: total */ __( 'Position %1$d of %2$d', 'k2-locations' ), $pos, $total ) ); ?></span>:
				<strong data-k2loc-name><?php echo esc_html( $label ); ?></strong>
				<span class="k2loc-badge" data-k2loc-status><?php echo esc_html( $status ); ?></span>
			</legend>
			<div class="k2loc-row__tools">
				<button type="submit" class="button k2loc-move" name="k2loc_move" value="<?php echo esc_attr( $key . ':up' ); ?>" data-k2loc-move="up" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name */ __( 'Move %s up', 'k2-locations' ), $label ) ); ?>"><span aria-hidden="true">↑</span> <?php esc_html_e( 'Up', 'k2-locations' ); ?></button>
				<button type="submit" class="button k2loc-move" name="k2loc_move" value="<?php echo esc_attr( $key . ':down' ); ?>" data-k2loc-move="down" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: name */ __( 'Move %s down', 'k2-locations' ), $label ) ); ?>"><span aria-hidden="true">↓</span> <?php esc_html_e( 'Down', 'k2-locations' ); ?></button>
				<label class="k2loc-check"><input type="checkbox" name="<?php echo esc_attr( $base . '[enabled]' ); ?>" value="1" data-k2loc-enabled <?php checked( ! empty( $loc['enabled'] ) ); ?>> <?php esc_html_e( 'Enabled (shown on the site)', 'k2-locations' ); ?></label>
				<label class="k2loc-check k2loc-check--delete"><input type="checkbox" name="<?php echo esc_attr( $base . '[delete]' ); ?>" value="1" data-k2loc-delete> <?php esc_html_e( 'Delete on save', 'k2-locations' ); ?></label>
			</div>
			<div class="k2loc-row__fields">
				<?php
				foreach ( $fields as $f => $meta ) :
					$err  = $errors[ $f ] ?? '';
					$desc = array();
					if ( $meta[1] ) {
						$desc[] = $idp . $f . '-help';
					}
					if ( $err ) {
						$desc[] = $idp . $f . '-error';
					}
					?>
					<p class="k2loc-field <?php echo esc_attr( $meta[3] ); ?><?php echo $err ? ' has-error' : ''; ?>">
						<label for="<?php echo esc_attr( $idp . $f ); ?>"><?php echo esc_html( $meta[0] ); ?><?php echo 'name' === $f ? ' <span aria-hidden="true">*</span>' : ''; ?></label>
						<input type="<?php echo esc_attr( $meta[2] ); ?>" id="<?php echo esc_attr( $idp . $f ); ?>" name="<?php echo esc_attr( $base . '[' . $f . ']' ); ?>" value="<?php echo esc_attr( $val( $f ) ); ?>" maxlength="<?php echo (int) K2loc_Data::FIELDS[ $f ]; ?>"
							<?php echo 'name' === $f ? 'data-k2loc-name-input required aria-required="true"' : ''; ?>
							<?php echo in_array( $f, array( 'lat', 'lng' ), true ) ? 'inputmode="decimal"' : ''; ?>
							<?php echo 'url' === $meta[2] ? 'inputmode="url"' : ''; ?>
							<?php echo $desc ? 'aria-describedby="' . esc_attr( implode( ' ', $desc ) ) . '"' : ''; ?>
							<?php echo $err ? 'aria-invalid="true"' : ''; ?>
							autocomplete="off">
						<?php if ( $err ) : ?>
							<span class="k2loc-error" id="<?php echo esc_attr( $idp . $f . '-error' ); ?>"><?php echo esc_html( $err ); ?></span>
						<?php endif; ?>
						<?php if ( $meta[1] ) : ?>
							<span class="description" id="<?php echo esc_attr( $idp . $f . '-help' ); ?>"><?php echo esc_html( $meta[1] ); ?></span>
						<?php endif; ?>
					</p>
				<?php endforeach; ?>
			</div>
		</fieldset>
		<?php
	}
}

if ( ! function_exists( 'k2loc_array_is_list' ) ) {
	/**
	 * array_is_list() for PHP < 8.1.
	 *
	 * @param array $arr Array.
	 * @return bool
	 */
	function k2loc_array_is_list( array $arr ) {
		$i = 0;
		foreach ( $arr as $k => $unused ) {
			if ( $k !== $i++ ) {
				return false;
			}
		}
		return true;
	}
}
