<?php
/**
 * Plugin Name:       Simple URL Redirects
 * Description:       Simple redirect manager under Tools. Redirect a path on this site to any URL or to a file from the media library.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            UIKER
 * License:           GPL-2.0-or-later
 * Text Domain:       simple-url-redirects
 * Domain Path:       /languages
 * Update URI:        false
 *
 * @package Simple_URL_Redirects
 */

defined( 'ABSPATH' ) || exit;

define( 'SUR_VERSION', '1.0.0' );
define( 'SUR_OPTION', 'sur_redirects' );
define( 'SUR_PAGE', 'simple-url-redirects' );

/* -------------------------------------------------------------------------
 * Storage
 * ---------------------------------------------------------------------- */

/**
 * All redirects, keyed by id.
 *
 * Each entry: source (normalised path), target_type ('url'|'media'),
 * target (URL), media_id, code, enabled, hits, last_hit.
 *
 * @return array<string,array>
 */
function sur_get_redirects() {
	$redirects = get_option( SUR_OPTION, array() );
	return is_array( $redirects ) ? $redirects : array();
}

/**
 * @param array<string,array> $redirects
 */
function sur_save_redirects( $redirects ) {
	update_option( SUR_OPTION, $redirects, true );
}

/** Allowed status codes => label. */
function sur_codes() {
	return array(
		302 => __( '302 – Temporary (recommended if the target may change)', 'simple-url-redirects' ),
		301 => __( '301 – Permanent (cached by browsers)', 'simple-url-redirects' ),
		307 => __( '307 – Temporary (keeps request method)', 'simple-url-redirects' ),
	);
}

/**
 * Normalise a source to a lowercase, decoded path relative to the site root,
 * with a leading slash and without trailing slash ("/" stays "/").
 * Accepts full URLs ("https://example.com/foo/") or paths ("foo", "/foo/").
 *
 * @param string $source
 * @return string Empty string if invalid.
 */
function sur_normalize_path( $source ) {
	$source = trim( (string) $source );
	if ( '' === $source ) {
		return '';
	}
	$path = wp_parse_url( $source, PHP_URL_PATH );
	if ( null === $path || false === $path ) {
		$path = '/';
	}
	$path = '/' . ltrim( rawurldecode( $path ), '/' );

	// Strip the home path for installs in a subdirectory.
	$home_path = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
	if ( '' !== $home_path && 0 === stripos( $path, $home_path . '/' ) ) {
		$path = substr( $path, strlen( $home_path ) );
	} elseif ( '' !== $home_path && 0 === strcasecmp( $path, $home_path ) ) {
		$path = '/';
	}

	$path = strtolower( $path );
	return '/' === $path ? '/' : untrailingslashit( $path );
}

/**
 * Resolve the redirect target URL of an entry.
 *
 * @param array $r
 * @return string Empty string if the target does not exist (any more).
 */
function sur_target_url( $r ) {
	if ( 'media' === $r['target_type'] ) {
		$url = $r['media_id'] ? wp_get_attachment_url( (int) $r['media_id'] ) : false;
		return $url ? $url : '';
	}
	$url = (string) $r['target'];
	if ( '' !== $url && '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
		$url = home_url( $url );
	}
	return $url;
}

/* -------------------------------------------------------------------------
 * Front end: perform the redirect
 * ---------------------------------------------------------------------- */

// Early, so manual redirects win over other redirect code (canonical, old-slug, keyword rules).
add_action( 'template_redirect', 'sur_maybe_redirect', -10 );

function sur_maybe_redirect() {
	$redirects = sur_get_redirects();
	if ( ! $redirects || empty( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	$path = sur_normalize_path( wp_unslash( $_SERVER['REQUEST_URI'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	foreach ( $redirects as $id => $r ) {
		if ( empty( $r['enabled'] ) || $r['source'] !== $path ) {
			continue;
		}
		$url = sur_target_url( $r );
		if ( '' === $url ) {
			return; // Target is gone: let WordPress handle the request (404).
		}
		// Loop guard: never redirect a path onto itself.
		$target_host = wp_parse_url( $url, PHP_URL_HOST );
		$home_host   = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ( ! $target_host || $target_host === $home_host ) && sur_normalize_path( $url ) === $path ) {
			return;
		}

		$redirects[ $id ]['hits']     = (int) ( $r['hits'] ?? 0 ) + 1;
		$redirects[ $id ]['last_hit'] = time();
		sur_save_redirects( $redirects );

		nocache_headers();
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- targets are set by admins and may be external.
		wp_redirect( $url, (int) $r['code'], 'Simple URL Redirects' );
		exit;
	}
}

/* -------------------------------------------------------------------------
 * Admin
 * ---------------------------------------------------------------------- */

add_action( 'init', 'sur_load_textdomain' );

function sur_load_textdomain() {
	load_plugin_textdomain( 'simple-url-redirects', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}

add_action( 'admin_menu', 'sur_admin_menu' );

function sur_admin_menu() {
	$hook = add_management_page(
		__( 'Redirects', 'simple-url-redirects' ),
		__( 'Redirects', 'simple-url-redirects' ),
		'manage_options',
		SUR_PAGE,
		'sur_render_page'
	);
	add_action( 'admin_print_scripts-' . $hook, 'sur_enqueue_assets' );
}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'sur_action_links' );

function sur_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( sur_page_url() ) . '">' . esc_html__( 'Manage', 'simple-url-redirects' ) . '</a>' );
	return $links;
}

function sur_enqueue_assets() {
	wp_enqueue_media();
	wp_enqueue_script( 'sur-admin', plugins_url( 'assets/admin.js', __FILE__ ), array( 'jquery' ), SUR_VERSION, true );
	wp_localize_script(
		'sur-admin',
		'surAdmin',
		array(
			'frameTitle'  => __( 'Choose redirect target', 'simple-url-redirects' ),
			'frameButton' => __( 'Use this file', 'simple-url-redirects' ),
		)
	);
	wp_enqueue_style( 'sur-admin', plugins_url( 'assets/admin.css', __FILE__ ), array(), SUR_VERSION );
}

/** @param array $args Extra query args. */
function sur_page_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => SUR_PAGE ), $args ), admin_url( 'tools.php' ) );
}

/* --- Actions ----------------------------------------------------------- */

add_action( 'admin_post_sur_save', 'sur_handle_save' );
add_action( 'admin_post_sur_action', 'sur_handle_row_action' );

function sur_handle_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'simple-url-redirects' ), 403 );
	}
	check_admin_referer( 'sur_save' );

	// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised below.
	$id          = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
	$source      = isset( $_POST['source'] ) ? sur_normalize_path( sanitize_text_field( wp_unslash( $_POST['source'] ) ) ) : '';
	$target_type = ( isset( $_POST['target_type'] ) && 'media' === $_POST['target_type'] ) ? 'media' : 'url';
	// Absolute http(s) URLs or site-relative paths ("/contact/").
	$target      = isset( $_POST['target'] ) ? esc_url_raw( trim( wp_unslash( $_POST['target'] ) ), array( 'http', 'https' ) ) : '';
	$media_id = isset( $_POST['media_id'] ) ? absint( $_POST['media_id'] ) : 0;
	$code     = isset( $_POST['code'] ) ? absint( $_POST['code'] ) : 302;
	$enabled  = ! empty( $_POST['enabled'] );
	// phpcs:enable

	$redirects = sur_get_redirects();
	$error     = '';
	if ( '' === $source || '/' === $source ) {
		$error = 'source';
	} elseif ( 'url' === $target_type && '' === $target ) {
		$error = 'target';
	} elseif ( 'media' === $target_type && ( ! $media_id || 'attachment' !== get_post_type( $media_id ) ) ) {
		$error = 'media';
	} else {
		foreach ( $redirects as $other_id => $r ) {
			if ( $other_id !== $id && $r['source'] === $source ) {
				$error = 'duplicate';
				break;
			}
		}
	}
	if ( $error ) {
		set_transient( 'sur_form_' . get_current_user_id(), wp_unslash( $_POST ), 60 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		wp_safe_redirect( sur_page_url( array( 'sur_error' => $error, 'edit' => $id ) ) );
		exit;
	}

	if ( ! array_key_exists( (int) $code, sur_codes() ) ) {
		$code = 302;
	}
	$is_new = '' === $id || ! isset( $redirects[ $id ] );
	if ( $is_new ) {
		$id = strtolower( wp_generate_password( 8, false ) );
	}
	$redirects[ $id ] = array(
		'source'      => $source,
		'target_type' => $target_type,
		'target'      => 'url' === $target_type ? $target : '',
		'media_id'    => 'media' === $target_type ? $media_id : 0,
		'code'        => (int) $code,
		'enabled'     => $enabled,
		'hits'        => $is_new ? 0 : (int) ( $redirects[ $id ]['hits'] ?? 0 ),
		'last_hit'    => $is_new ? 0 : (int) ( $redirects[ $id ]['last_hit'] ?? 0 ),
		'created'     => $is_new ? time() : (int) ( $redirects[ $id ]['created'] ?? time() ),
	);
	sur_save_redirects( $redirects );

	wp_safe_redirect( sur_page_url( array( 'sur_msg' => $is_new ? 'added' : 'updated' ) ) );
	exit;
}

function sur_handle_row_action() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do this.', 'simple-url-redirects' ), 403 );
	}
	$id = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : '';
	$do = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
	check_admin_referer( 'sur_' . $do . '_' . $id );

	$redirects = sur_get_redirects();
	$msg       = '';
	if ( isset( $redirects[ $id ] ) ) {
		if ( 'delete' === $do ) {
			unset( $redirects[ $id ] );
			$msg = 'deleted';
		} elseif ( 'toggle' === $do ) {
			$redirects[ $id ]['enabled'] = empty( $redirects[ $id ]['enabled'] );
			$msg                         = 'updated';
		} elseif ( 'reset' === $do ) {
			$redirects[ $id ]['hits']     = 0;
			$redirects[ $id ]['last_hit'] = 0;
			$msg                          = 'updated';
		}
		sur_save_redirects( $redirects );
	}
	wp_safe_redirect( sur_page_url( $msg ? array( 'sur_msg' => $msg ) : array() ) );
	exit;
}

function sur_row_action_url( $do, $id ) {
	return wp_nonce_url(
		add_query_arg(
			array(
				'action' => 'sur_action',
				'do'     => $do,
				'id'     => $id,
			),
			admin_url( 'admin-post.php' )
		),
		'sur_' . $do . '_' . $id
	);
}

/* --- Page -------------------------------------------------------------- */

function sur_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$redirects = sur_get_redirects();
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only.
	$edit_id = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : '';
	$msg     = isset( $_GET['sur_msg'] ) ? sanitize_key( wp_unslash( $_GET['sur_msg'] ) ) : '';
	$error   = isset( $_GET['sur_error'] ) ? sanitize_key( wp_unslash( $_GET['sur_error'] ) ) : '';
	// phpcs:enable

	$form = array(
		'id'          => '',
		'source'      => '',
		'target_type' => 'url',
		'target'      => '',
		'media_id'    => 0,
		'code'        => 302,
		'enabled'     => true,
	);
	if ( $edit_id && isset( $redirects[ $edit_id ] ) ) {
		$form       = array_merge( $form, $redirects[ $edit_id ] );
		$form['id'] = $edit_id;
	}
	if ( $error ) {
		$posted = get_transient( 'sur_form_' . get_current_user_id() );
		delete_transient( 'sur_form_' . get_current_user_id() );
		if ( is_array( $posted ) ) {
			$form = array_merge( $form, array_intersect_key( $posted, $form ) );
			$form['enabled'] = ! empty( $posted['enabled'] );
		}
	}

	$messages = array(
		'added'   => __( 'Redirect added.', 'simple-url-redirects' ),
		'updated' => __( 'Redirect updated.', 'simple-url-redirects' ),
		'deleted' => __( 'Redirect deleted.', 'simple-url-redirects' ),
	);
	$errors   = array(
		'source'    => __( 'Please enter a valid source path (not the home page).', 'simple-url-redirects' ),
		'target'    => __( 'Please enter a target URL.', 'simple-url-redirects' ),
		'media'     => __( 'Please choose a file from the media library.', 'simple-url-redirects' ),
		'duplicate' => __( 'A redirect for this source path already exists.', 'simple-url-redirects' ),
	);

	$media_label = '';
	if ( $form['media_id'] ) {
		$file        = get_attached_file( (int) $form['media_id'] );
		$media_label = $file ? wp_basename( $file ) : get_the_title( (int) $form['media_id'] );
	}
	$is_edit = '' !== $form['id'];
	?>
	<div class="wrap sur-wrap">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Redirects', 'simple-url-redirects' ); ?></h1>
		<?php if ( $is_edit ) : ?>
			<a href="<?php echo esc_url( sur_page_url() ); ?>" class="page-title-action"><?php esc_html_e( 'Add new', 'simple-url-redirects' ); ?></a>
		<?php endif; ?>
		<hr class="wp-header-end">

		<?php if ( isset( $messages[ $msg ] ) ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $messages[ $msg ] ); ?></p></div>
		<?php endif; ?>
		<?php if ( isset( $errors[ $error ] ) ) : ?>
			<div class="notice notice-error"><p><?php echo esc_html( $errors[ $error ] ); ?></p></div>
		<?php endif; ?>

		<div class="sur-card">
			<h2><?php echo $is_edit ? esc_html__( 'Edit redirect', 'simple-url-redirects' ) : esc_html__( 'Add redirect', 'simple-url-redirects' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="sur_save">
				<input type="hidden" name="id" value="<?php echo esc_attr( $form['id'] ); ?>">
				<?php wp_nonce_field( 'sur_save' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="sur-source"><?php esc_html_e( 'Source path', 'simple-url-redirects' ); ?></label></th>
						<td>
							<div class="sur-source">
								<code><?php echo esc_html( untrailingslashit( home_url() ) ); ?></code>
								<input type="text" id="sur-source" name="source" class="regular-text" required placeholder="/catalogue" value="<?php echo esc_attr( $form['source'] ); ?>">
							</div>
							<p class="description"><?php esc_html_e( 'Path on this site, e.g. /catalogue or /fr/catalogue. Case and trailing slash are ignored. Query strings are not part of the match.', 'simple-url-redirects' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Target', 'simple-url-redirects' ); ?></th>
						<td>
							<fieldset class="sur-target-type">
								<label><input type="radio" name="target_type" value="url" <?php checked( 'url', $form['target_type'] ); ?>> <?php esc_html_e( 'URL', 'simple-url-redirects' ); ?></label>
								<label><input type="radio" name="target_type" value="media" <?php checked( 'media', $form['target_type'] ); ?>> <?php esc_html_e( 'Media file', 'simple-url-redirects' ); ?></label>
							</fieldset>
							<div class="sur-target sur-target-url">
								<input type="text" name="target" class="large-text" placeholder="https://… <?php esc_attr_e( 'or', 'simple-url-redirects' ); ?> /contact/" value="<?php echo esc_attr( $form['target'] ); ?>">
							</div>
							<div class="sur-target sur-target-media">
								<input type="hidden" name="media_id" id="sur-media-id" value="<?php echo esc_attr( (int) $form['media_id'] ); ?>">
								<button type="button" class="button" id="sur-media-pick"><?php esc_html_e( 'Choose file…', 'simple-url-redirects' ); ?></button>
								<span id="sur-media-label" class="sur-media-label"><?php echo esc_html( $media_label ); ?></span>
								<p class="description"><?php esc_html_e( 'The link always points to the current file of this attachment, so replacing the file keeps the redirect working.', 'simple-url-redirects' ); ?></p>
							</div>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="sur-code"><?php esc_html_e( 'Type', 'simple-url-redirects' ); ?></label></th>
						<td>
							<select name="code" id="sur-code">
								<?php foreach ( sur_codes() as $code => $label ) : ?>
									<option value="<?php echo esc_attr( $code ); ?>" <?php selected( (int) $form['code'], $code ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Status', 'simple-url-redirects' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $form['enabled'] ) ); ?>> <?php esc_html_e( 'Active', 'simple-url-redirects' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button( $is_edit ? __( 'Save redirect', 'simple-url-redirects' ) : __( 'Add redirect', 'simple-url-redirects' ), 'primary', 'submit', false ); ?>
				<?php if ( $is_edit ) : ?>
					<a href="<?php echo esc_url( sur_page_url() ); ?>" class="button"><?php esc_html_e( 'Cancel', 'simple-url-redirects' ); ?></a>
				<?php endif; ?>
			</form>
		</div>

		<h2><?php esc_html_e( 'All redirects', 'simple-url-redirects' ); ?></h2>
		<table class="widefat striped sur-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Source', 'simple-url-redirects' ); ?></th>
					<th><?php esc_html_e( 'Target', 'simple-url-redirects' ); ?></th>
					<th><?php esc_html_e( 'Type', 'simple-url-redirects' ); ?></th>
					<th><?php esc_html_e( 'Hits', 'simple-url-redirects' ); ?></th>
					<th><?php esc_html_e( 'Last hit', 'simple-url-redirects' ); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php if ( ! $redirects ) : ?>
				<tr><td colspan="5"><?php esc_html_e( 'No redirects yet.', 'simple-url-redirects' ); ?></td></tr>
			<?php endif; ?>
			<?php
			uasort(
				$redirects,
				static function ( $a, $b ) {
					return strcmp( $a['source'], $b['source'] );
				}
			);
			foreach ( $redirects as $id => $r ) :
				$url = sur_target_url( $r );
				?>
				<tr class="<?php echo empty( $r['enabled'] ) ? 'sur-inactive' : ''; ?>">
					<td>
						<strong><a href="<?php echo esc_url( sur_page_url( array( 'edit' => $id ) ) ); ?>"><?php echo esc_html( $r['source'] ); ?></a></strong>
						<?php if ( empty( $r['enabled'] ) ) : ?>
							— <span class="post-state"><?php esc_html_e( 'Inactive', 'simple-url-redirects' ); ?></span>
						<?php endif; ?>
						<div class="row-actions">
							<span><a href="<?php echo esc_url( sur_page_url( array( 'edit' => $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'simple-url-redirects' ); ?></a> | </span>
							<span><a href="<?php echo esc_url( home_url( $r['source'] ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Test', 'simple-url-redirects' ); ?></a> | </span>
							<span><a href="<?php echo esc_url( sur_row_action_url( 'toggle', $id ) ); ?>"><?php echo empty( $r['enabled'] ) ? esc_html__( 'Activate', 'simple-url-redirects' ) : esc_html__( 'Deactivate', 'simple-url-redirects' ); ?></a> | </span>
							<span><a href="<?php echo esc_url( sur_row_action_url( 'reset', $id ) ); ?>"><?php esc_html_e( 'Reset hits', 'simple-url-redirects' ); ?></a> | </span>
							<span class="trash"><a href="<?php echo esc_url( sur_row_action_url( 'delete', $id ) ); ?>" class="sur-delete" data-confirm="<?php esc_attr_e( 'Delete this redirect?', 'simple-url-redirects' ); ?>"><?php esc_html_e( 'Delete', 'simple-url-redirects' ); ?></a></span>
						</div>
					</td>
					<td class="sur-target-cell">
						<?php if ( 'media' === $r['target_type'] ) : ?>
							<span class="dashicons dashicons-media-default" title="<?php esc_attr_e( 'Media file', 'simple-url-redirects' ); ?>"></span>
						<?php endif; ?>
						<?php if ( '' === $url ) : ?>
							<span class="sur-missing"><?php esc_html_e( 'Target missing – redirect inactive', 'simple-url-redirects' ); ?></span>
						<?php else : ?>
							<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( (int) $r['code'] ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) ( $r['hits'] ?? 0 ) ) ); ?></td>
					<td><?php echo ! empty( $r['last_hit'] ) ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $r['last_hit'] ) ) : '–'; ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="description"><?php esc_html_e( 'Note: redirects only apply to requests handled by WordPress. Paths of files that physically exist on the server (e.g. /wp-content/uploads/…) are served directly and cannot be redirected here.', 'simple-url-redirects' ); ?></p>
	</div>
	<?php
}
