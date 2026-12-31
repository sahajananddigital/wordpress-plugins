<?php
/**
 * Self-hosted GitHub Releases plugin updater (Misha Rudrastyh + WP 5.8+ Update URI).
 *
 * @package RestroFlow\Core
 */

declare(strict_types=1);

namespace RestroFlow\Core;

/**
 * Checks remote info.json, surfaces native WP updates & changelog modal, and clears caches on upgrade.
 */
final class Updater {

	/**
	 * Main plugin file path.
	 *
	 * @var string
	 */
	private string $file;

	/**
	 * Plugin basename (e.g. restroflow-pos/restroflow-pos.php).
	 *
	 * @var string
	 */
	private string $plugin_slug;

	/**
	 * Plugin directory slug (e.g. restroflow-pos).
	 *
	 * @var string
	 */
	private string $directory_slug;

	/**
	 * Installed plugin version.
	 *
	 * @var string
	 */
	private string $version;

	/**
	 * Remote info.json URL.
	 *
	 * @var string
	 */
	private string $update_url;

	/**
	 * WordPress 5.8+ Update URI header value.
	 *
	 * @var string
	 */
	private string $update_uri;

	/**
	 * Transient cache key.
	 *
	 * @var string
	 */
	private string $cache_key;

	/**
	 * Cache lifetime in seconds (12 hours).
	 *
	 * @var int
	 */
	private int $cache_ttl = 43200;

	/**
	 * Constructor.
	 *
	 * @param string $file       Main plugin file (__FILE__).
	 * @param string $version    Installed plugin version.
	 * @param string $update_url Remote info.json endpoint URL.
	 * @param string $update_uri Optional Update URI header value.
	 */
	public function __construct( string $file, string $version, string $update_url, string $update_uri = '' ) {
		$this->file           = $file;
		$this->plugin_slug    = plugin_basename( $file );
		$this->directory_slug = dirname( $this->plugin_slug );
		$this->version        = $version;
		$this->update_url     = $update_url;
		$this->update_uri     = '' !== $update_uri ? $update_uri : $update_url;
		$this->cache_key      = 'restroflow_upd_' . md5( $this->plugin_slug );
	}

	/**
	 * Register native WordPress update hooks.
	 */
	public function register(): void {
		add_filter( 'site_transient_update_plugins', array( $this, 'check_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_directory_name' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( $this, 'purge_cache' ), 10, 2 );
		add_filter( 'plugin_row_meta', array( $this, 'plugin_row_meta' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'handle_manual_check' ) );

		$host = wp_parse_url( $this->update_uri, PHP_URL_HOST );
		if ( is_string( $host ) && '' !== $host ) {
			add_filter( 'update_plugins_' . $host, array( $this, 'filter_update_plugins_host' ), 10, 4 );
		}
	}

	/**
	 * Add a one-click "Check for updates" link on the Plugins screen.
	 *
	 * @param array<int, string> $links Existing row meta links.
	 * @param string             $file  Plugin basename.
	 * @return array<int, string>
	 */
	public function plugin_row_meta( array $links, string $file ): array {
		if ( $file !== $this->plugin_slug || ! current_user_can( 'update_plugins' ) ) {
			return $links;
		}

		$check_url = wp_nonce_url(
			add_query_arg( array( 'rf_check_update' => '1' ), admin_url( 'plugins.php' ) ),
			'rf_check_update_nonce'
		);
		$links[]   = '<a href="' . esc_url( $check_url ) . '">' . esc_html__( 'Check for updates', 'restroflow' ) . '</a>';

		return $links;
	}

	/**
	 * Handle manual "Check for updates" click and force a fresh check.
	 */
	public function handle_manual_check(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['rf_check_update'] ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		check_admin_referer( 'rf_check_update_nonce' );
		delete_transient( $this->cache_key );
		delete_site_transient( 'update_plugins' );
		wp_safe_redirect( admin_url( 'update-core.php?force-check=1' ) );
		exit;
	}

	/**
	 * Fetch remote info.json manifest with transient caching.
	 *
	 * @param bool $force_check Whether to bypass transient cache.
	 * @return object|false Decoded manifest object on success, false on failure.
	 */
	public function get_remote_info( bool $force_check = false ): object|false {
		/**
		 * Filters the remote update manifest URL for RestroFlow POS.
		 *
		 * @param string $url Manifest info.json URL.
		 */
		$url = (string) apply_filters( 'restroflow_update_url', $this->update_url );
		if ( '' === $url ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $force_check && ! empty( $_GET['force-check'] ) ) {
			$force_check = true;
		}

		if ( ! $force_check ) {
			$cached = get_transient( $this->cache_key );
			if ( is_object( $cached ) && ! empty( $cached->version ) ) {
				return $cached;
			}
		}

		$allow_http = (bool) apply_filters( 'restroflow_allow_insecure_update_url', false );
		if ( ! $allow_http && ! str_starts_with( strtolower( $url ), 'https://' ) ) {
			return false;
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'            => 10,
				'reject_unsafe_urls' => true,
				'user-agent'         => 'WordPress/' . get_bloginfo( 'version' ) . '; ' . home_url( '/' ),
				'headers'            => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}

		$data = json_decode( wp_remote_retrieve_body( $response ) );
		if ( ! is_object( $data ) || empty( $data->version ) ) {
			return false;
		}

		if ( ! empty( $data->download_url ) && ! $allow_http && ! str_starts_with( strtolower( (string) $data->download_url ), 'https://' ) ) {
			$data->download_url = '';
		}

		set_transient( $this->cache_key, $data, $this->cache_ttl );

		return $data;
	}

	/**
	 * Inject update object into WordPress plugin update transient.
	 *
	 * @param mixed $transient Update transient object.
	 * @return mixed
	 */
	public function check_update( mixed $transient ): mixed {
		if ( ! is_object( $transient ) || empty( $transient->checked ) ) {
			return $transient;
		}

		$remote = $this->get_remote_info();
		if ( ! $remote ) {
			return $transient;
		}

		$is_newer = version_compare( $this->version, (string) $remote->version, '<' );
		$wp_ok    = empty( $remote->requires ) || version_compare( (string) $remote->requires, get_bloginfo( 'version' ), '<=' );
		$php_ok   = empty( $remote->requires_php ) || version_compare( (string) $remote->requires_php, PHP_VERSION, '<=' );
		$item     = $this->build_update_item( $remote, $is_newer && $wp_ok && $php_ok );

		if ( $is_newer && $wp_ok && $php_ok ) {
			$transient->response[ $this->plugin_slug ] = $item;
			unset( $transient->no_update[ $this->plugin_slug ] );
		} else {
			$transient->no_update[ $this->plugin_slug ] = $item;
			unset( $transient->response[ $this->plugin_slug ] );
		}

		return $transient;
	}

	/**
	 * Supply plugin details modal data via plugins_api.
	 *
	 * @param false|object|array<string, mixed> $res    Existing response.
	 * @param string                            $action Requested action.
	 * @param object                            $args   Request arguments.
	 * @return false|object|array<string, mixed>
	 */
	public function plugin_info( mixed $res, string $action, object $args ): mixed {
		if ( 'plugin_information' !== $action ) {
			return $res;
		}

		$slug = $args->slug ?? '';
		if ( $slug !== $this->directory_slug && $slug !== $this->plugin_slug ) {
			return $res;
		}

		$remote = $this->get_remote_info();
		if ( ! $remote ) {
			return $res;
		}

		$info                 = new \stdClass();
		$info->name           = ! empty( $remote->name ) ? (string) $remote->name : 'RestroFlow POS';
		$info->slug           = $this->directory_slug;
		$info->version        = (string) $remote->version;
		$info->author         = ! empty( $remote->author ) ? (string) $remote->author : '';
		$info->author_profile = ! empty( $remote->author_profile ) ? (string) $remote->author_profile : '';
		$info->requires       = ! empty( $remote->requires ) ? (string) $remote->requires : '';
		$info->tested         = ! empty( $remote->tested ) ? (string) $remote->tested : '';
		$info->requires_php   = ! empty( $remote->requires_php ) ? (string) $remote->requires_php : '';
		$info->homepage       = ! empty( $remote->homepage ) ? (string) $remote->homepage : '';
		$info->download_link  = ! empty( $remote->download_url ) ? (string) $remote->download_url : '';
		$info->trunk          = $info->download_link;
		$info->last_updated   = ! empty( $remote->last_updated ) ? (string) $remote->last_updated : '';
		$info->sections       = ! empty( $remote->sections ) ? (array) $remote->sections : array();

		return $info;
	}

	/**
	 * WordPress 5.8+ Update URI hostname callback.
	 *
	 * @param array<string, mixed>|false $update      Current update payload.
	 * @param array<string, mixed>       $plugin_data Plugin headers.
	 * @param string                     $plugin_file Relative plugin file path.
	 * @param array<int, string>         $locales     Installed locales.
	 * @return array<string, mixed>|false
	 */
	public function filter_update_plugins_host( mixed $update, array $plugin_data, string $plugin_file, array $locales = array() ): mixed {
		unset( $locales );
		if ( $plugin_file !== $this->plugin_slug ) {
			return $update;
		}

		$remote = $this->get_remote_info();
		if ( ! $remote ) {
			return $update;
		}

		$is_newer = version_compare( $this->version, (string) $remote->version, '<' );
		$wp_ok    = empty( $remote->requires ) || version_compare( (string) $remote->requires, get_bloginfo( 'version' ), '<=' );
		$php_ok   = empty( $remote->requires_php ) || version_compare( (string) $remote->requires_php, PHP_VERSION, '<=' );

		if ( ! $is_newer || ! $wp_ok || ! $php_ok ) {
			return $update;
		}

		return array(
			'id'           => ! empty( $plugin_data['UpdateURI'] ) ? (string) $plugin_data['UpdateURI'] : $this->update_uri,
			'slug'         => $this->directory_slug,
			'version'      => (string) $remote->version,
			'url'          => ! empty( $remote->homepage ) ? (string) $remote->homepage : '',
			'package'      => ! empty( $remote->download_url ) ? (string) $remote->download_url : '',
			'tested'       => ! empty( $remote->tested ) ? (string) $remote->tested : '',
			'requires_php' => ! empty( $remote->requires_php ) ? (string) $remote->requires_php : '',
		);
	}

	/**
	 * Rename extracted ZIP directory to match the plugin slug if mismatched.
	 *
	 * @param string               $source        Extracted folder path.
	 * @param string               $remote_source Parent extraction folder.
	 * @param object               $upgrader      Upgrader instance.
	 * @param array<string, mixed> $hook_extra    Extra hook metadata.
	 */
	public function fix_directory_name( string $source, string $remote_source, object $upgrader, array $hook_extra = array() ): string {
		unset( $upgrader );
		global $wp_filesystem;

		if ( ! isset( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $this->plugin_slug ) {
			return $source;
		}

		$correct = trailingslashit( $remote_source ) . $this->directory_slug . '/';
		if ( $source !== $correct && ! empty( $wp_filesystem ) ) {
			$wp_filesystem->move( $source, $correct );
			return $correct;
		}

		return $source;
	}

	/**
	 * Purge update cache after upgrade completes.
	 *
	 * @param object               $upgrader Upgrader instance.
	 * @param array<string, mixed> $options  Upgrade options.
	 */
	public function purge_cache( object $upgrader, array $options ): void {
		unset( $upgrader );
		if (
			isset( $options['action'], $options['type'] )
			&& 'update' === $options['action']
			&& 'plugin' === $options['type']
		) {
			delete_transient( $this->cache_key );
		}
	}

	/**
	 * Build update object for transient response / no_update maps.
	 *
	 * @param object $remote     Decoded manifest object.
	 * @param bool   $has_update Whether a compatible update is available.
	 */
	private function build_update_item( object $remote, bool $has_update ): \stdClass {
		$item               = new \stdClass();
		$item->id           = $this->update_uri;
		$item->slug         = ! empty( $remote->slug ) ? (string) $remote->slug : $this->directory_slug;
		$item->plugin       = $this->plugin_slug;
		$item->new_version  = $has_update ? (string) $remote->version : $this->version;
		$item->url          = ! empty( $remote->homepage ) ? (string) $remote->homepage : '';
		$item->package      = $has_update && ! empty( $remote->download_url ) ? (string) $remote->download_url : '';
		$item->tested       = ! empty( $remote->tested ) ? (string) $remote->tested : '';
		$item->requires     = ! empty( $remote->requires ) ? (string) $remote->requires : '';
		$item->requires_php = ! empty( $remote->requires_php ) ? (string) $remote->requires_php : '';

		return $item;
	}
}
