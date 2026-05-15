<?php
/**
 * Templating functions.
 */

namespace HtmxPress\Template;

use const HtmxPress\Endpoint\HTMX_ENDPOINT;

/**
 * Bootstrap.
 *
 * @return void
 */
function bootstrap() : void {
	add_action( 'template_redirect', __NAMESPACE__ . '\\render' );
}

/**
 * Render a template.
 *
 * @return void
 */
function render() : void {
	global $wp_query;
	if ( ! isset( $wp_query->query_vars[ HTMX_ENDPOINT ] ) ) {
		return;
	}

	// POST nonce protection
	$request_method = strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) );
	if ( $request_method === 'POST' && ! is_nonced() ) {
		return;
	}
	$template_name = get_template_name();
	$template_loaded = load_htmx_template( $template_name );
	maybe_set_404( $template_loaded );
	exit;
}

/**
 * Set 404 status if the template wasn't loaded.
 *
 * @param bool $template_loaded Whether a template was loaded.
 *
 * @return void
 */
function maybe_set_404( bool $template_loaded ) : void {
	global $wp_query;
	if ( ! $template_loaded ) {
		$wp_query->set_404();
		status_header( 404 );
	}
}

/**
 * Check if the request is nonced.
 *
 * @return bool
 */
function is_nonced() : bool {
	$nonce = null;

	if ( isset( $_REQUEST['_wpnonce'] ) ) {
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
	} elseif ( isset( $_SERVER['HTTP_X_WP_NONCE'] ) ) {
		$nonce = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_WP_NONCE'] ) );
	}

	if ( null === $nonce ) {
		// No nonce at all, so act as if it's an unauthenticated request.
		wp_set_current_user( 0 );

		return false;
	}

	// Check the nonce is not false.
	return (bool) wp_verify_nonce( $nonce, 'htmx' );
}

/**
 * Get the template name. Defaults to 'root' if no query var is set.
 *
 * Supports sub-directory paths (e.g. 'lists/list-acquisti').
 * Each path segment is sanitized individually to preserve '/' separators
 * while still rejecting dangerous characters.
 *
 * Returns an empty string (→ 404) if any segment is invalid.
 *
 * @return string
 */
function get_template_name() : string {
	$template_name = 'root';
	$query_var     = get_query_var( HTMX_ENDPOINT );

	if ( ! empty( $query_var ) ) {
		$segments = explode( '/', $query_var );
		$clean    = [];

		foreach ( $segments as $segment ) {
			$segment = sanitize_file_name( $segment );

			// Reject empty segments and explicit traversal components.
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				return ''; // load_htmx_template() will return false → 404.
			}

			$clean[] = $segment;
		}

		$template_name = implode( '/', $clean );
	}

	return $template_name;
}

/**
 * Load a template or return 404 if it's not found. This is a copy of the WordPress `load_template` function, but with
 * 404 handling.
 *
 * @param string $template_name Name of the template to load.
 *
 * @return bool Whether a template was loaded
 */
function load_htmx_template( string $template_name ) : bool {
	// Allow adding to the template paths.
	// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Established filter.
	$paths = apply_filters( 'htmx.template_paths', [] );
	
	if ( empty( $paths ) ) {
		// Demo template registration
		$paths[] = dirname( __FILE__, 2 ) . "/templates/";
	}
	array_walk( $paths, static function ( &$path ) {
		$path = trailingslashit( $path );
	} );

	// Walk through the paths to find the first matching template.
	$template_loaded = false;
	foreach ( $paths as $base_path ) {
		$full_path      = $base_path . $template_name . '.php';
		$real_full_path = realpath( $full_path );
		$real_base_path = realpath( $base_path );

		// File must exist and resolve to a real path.
		if ( false === $real_full_path || false === $real_base_path ) {
			continue;
		}

		// Defense-in-depth: ensure the resolved path stays within the
		// allowed base directory (guards against symlink tricks).
		if ( strpos( $real_full_path, $real_base_path ) !== 0 ) {
			continue;
		}

		$template_loaded = true;
		load_template( $real_full_path );
		break;
	}

	return $template_loaded;
}
