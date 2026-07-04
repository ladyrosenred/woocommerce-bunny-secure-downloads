<?php

namespace WCBunnySecureDownloads\Admin;

use RuntimeException;
use WCBunnySecureDownloads\Security\Encryption;
use WCBunnySecureDownloads\Security\PathSanitizer;
use WCBunnySecureDownloads\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {
	private const PAGE_SLUG = 'wcbsd-settings';

	private string $page_hook = '';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'render_configuration_notices' ) );
		add_filter( 'option_page_capability_wcbsd_settings_group', array( $this, 'settings_capability' ) );
	}

	public function settings_capability(): string {
		return 'manage_woocommerce';
	}

	public function add_menu_page(): void {
		$this->page_hook = (string) add_submenu_page(
			'woocommerce',
			__( 'Bunny Downloads', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
			__( 'Bunny Downloads', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function register_setting(): void {
		register_setting(
			'wcbsd_settings_group',
			Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * @param mixed $input
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( $input ): array {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return Settings::all();
		}

		$input    = is_array( $input ) ? $input : array();
		$existing = Settings::all();
		$output   = Settings::defaults();

		$output['enabled']             = ! empty( $input['enabled'] ) ? 'yes' : 'no';
		$output['debug']               = ! empty( $input['debug'] ) ? 'yes' : 'no';
		$output['delete_on_uninstall'] = ! empty( $input['delete_on_uninstall'] ) ? 'yes' : 'no';
		$output['expiry_seconds']      = min( DAY_IN_SECONDS, max( 30, absint( $input['expiry_seconds'] ?? 300 ) ) );
		$storage_endpoint_input        = (string) ( $input['storage_endpoint'] ?? '' );
		$storage_zone_input            = (string) ( $input['storage_zone'] ?? '' );

		if ( '' === trim( $storage_zone_input ) ) {
			$storage_zone_input = $this->extract_storage_zone_from_url( $storage_endpoint_input );
		}

		$output['storage_zone']     = $this->sanitize_storage_zone( $storage_zone_input );
		$output['storage_endpoint'] = $this->sanitize_storage_endpoint( $storage_endpoint_input );
		$output['cdn_hostname']     = $this->sanitize_cdn_hostname( (string) ( $input['cdn_hostname'] ?? '' ) );

		try {
			$output['root_path'] = PathSanitizer::normalize( (string) ( $input['root_path'] ?? '' ), true );
		} catch ( \InvalidArgumentException $exception ) {
			$output['root_path'] = (string) $existing['root_path'];
			add_settings_error(
				Settings::OPTION_NAME,
				'wcbsd_invalid_root_path',
				__( 'A Root Path érvénytelen; a korábbi érték megmaradt.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' )
			);
		}

		$output['storage_access_key'] = $this->sanitize_secret(
			'storage_access_key',
			$input,
			(string) $existing['storage_access_key']
		);
		$output['cdn_token_key'] = $this->sanitize_secret(
			'cdn_token_key',
			$input,
			(string) $existing['cdn_token_key']
		);

		return $output;
	}

	public function enqueue_assets( string $hook_suffix ): void {
		if ( $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'wcbsd-admin',
			WCBSD_URL . 'assets/admin.css',
			array(),
			WCBSD_VERSION
		);
		wp_enqueue_script(
			'wcbsd-admin',
			WCBSD_URL . 'assets/admin.js',
			array(),
			WCBSD_VERSION,
			true
		);
		wp_localize_script(
			'wcbsd-admin',
			'wcbsdAdmin',
			ProductDownloadPicker::localized_data( false, true )
		);
	}

	public function render_configuration_notices(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen            = get_current_screen();
		$is_product_screen = $screen && 'product' === $screen->post_type && in_array( $screen->base, array( 'post', 'post-new' ), true );
		if ( ! $screen || ( $this->page_hook !== $screen->id && 'plugins' !== $screen->id && ! $is_product_screen ) ) {
			return;
		}

		if ( ! defined( 'WC_BUNNY_SECRET_KEY' ) || ! is_string( WC_BUNNY_SECRET_KEY ) || strlen( WC_BUNNY_SECRET_KEY ) < 32 ) {
			?>
			<div class="notice notice-warning">
				<p>
					<?php
					echo wp_kses_post(
						__( 'Éles rendszerhez állíts be legalább 32 karakteres <code>WC_BUNNY_SECRET_KEY</code> konstanst a <code>wp-config.php</code> fájlban. Enélkül a plugin a WordPress AUTH_KEY és SECURE_AUTH_KEY értékeiből származtat kulcsot, ami backup/restore során kevésbé hordozható.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' )
					);
					?>
				</p>
			</div>
			<?php
		}

		if ( Settings::is_enabled() && ( '' === Settings::get( 'cdn_hostname' ) || ! Settings::has_secret( 'cdn_token_key' ) ) ) {
			?>
			<div class="notice notice-warning">
				<p>
					<?php esc_html_e( 'A Bunny letöltések engedélyezve vannak, de a CDN hostname vagy a Token Authentication Key hiányzik.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?>
				</p>
			</div>
			<?php
		}
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Nincs jogosultságod az oldal megtekintéséhez.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) );
		}

		$settings = Settings::all();
		?>
		<div class="wrap wcbsd-settings">
			<h1><?php esc_html_e( 'In-Spiration Bunny.net Secure Downloads for WooCommerce', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></h1>
			<p><?php esc_html_e( 'Bunny Storage fájlok biztonságos, rövid lejáratú Bunny CDN linkkel történő WooCommerce-kiszolgálása.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></p>

			<?php settings_errors(); ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'wcbsd_settings_group' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Plugin engedélyezése', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[enabled]" value="1" <?php checked( 'yes', $settings['enabled'] ); ?>> <?php esc_html_e( 'A bunny:// letöltések kezelése', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="wcbsd-storage-zone"><?php esc_html_e( 'Storage Zone Name', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></label></th>
						<td><input id="wcbsd-storage-zone" class="regular-text" type="text" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[storage_zone]" value="<?php echo esc_attr( $settings['storage_zone'] ); ?>" autocomplete="off"></td>
					</tr>
					<tr>
						<th scope="row"><label for="wcbsd-storage-endpoint"><?php esc_html_e( 'Storage Endpoint / Region', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></label></th>
						<td>
							<input id="wcbsd-storage-endpoint" class="regular-text" type="text" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[storage_endpoint]" value="<?php echo esc_attr( $settings['storage_endpoint'] ); ?>" placeholder="storage.bunnycdn.com">
							<p class="description"><?php esc_html_e( 'Hostname vagy teljes Storage Zone URL is megadható. Példa: https://storage.bunnycdn.com/inspiration-files — ebből a plugin az endpointot és az üres Storage Zone Name mezőt is automatikusan kitölti.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<?php $this->render_secret_row( 'storage_access_key', __( 'Storage Access Key', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) ); ?>
					<tr>
						<th scope="row"><label for="wcbsd-cdn-hostname"><?php esc_html_e( 'CDN Hostname', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></label></th>
						<td>
							<input id="wcbsd-cdn-hostname" class="regular-text" type="text" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[cdn_hostname]" value="<?php echo esc_attr( $settings['cdn_hostname'] ); ?>" placeholder="https://files.example.com/">
							<p class="description"><?php esc_html_e( 'Hostname és teljes HTTPS URL is elfogadott; mentéskor a plugin automatikusan csak a hostnevet tartja meg.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<?php $this->render_secret_row( 'cdn_token_key', __( 'CDN Token Authentication Key', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) ); ?>
					<tr>
						<th scope="row"><label for="wcbsd-expiry"><?php esc_html_e( 'URL lejárata (másodperc)', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></label></th>
						<td><input id="wcbsd-expiry" class="small-text" type="number" min="30" max="<?php echo esc_attr( DAY_IN_SECONDS ); ?>" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[expiry_seconds]" value="<?php echo esc_attr( $settings['expiry_seconds'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="wcbsd-root-path"><?php esc_html_e( 'Root Path / Base Folder', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></label></th>
						<td>
							<input id="wcbsd-root-path" class="regular-text" type="text" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[root_path]" value="<?php echo esc_attr( $settings['root_path'] ); ?>" placeholder="downloads">
							<p class="description"><?php esc_html_e( 'Opcionális közös mappa. A bunny:// útvonalak ehhez képest relatívak.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Debug mód', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[debug]" value="1" <?php checked( 'yes', $settings['debug'] ); ?>> <?php esc_html_e( 'Maszkolt diagnosztikai naplózás a WooCommerce logba', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Adatok törlése', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[delete_on_uninstall]" value="1" <?php checked( 'yes', $settings['delete_on_uninstall'] ); ?>> <?php esc_html_e( 'A plugin eltávolításakor törölje a beállításokat', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></label></td>
					</tr>
				</table>

				<?php submit_button( __( 'Beállítások mentése', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) ); ?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Kapcsolat és aláírás tesztelése', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></h2>
			<p class="description"><?php esc_html_e( 'A tesztek a legutóbb mentett beállításokat használják.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></p>
			<p>
				<button type="button" class="button" id="wcbsd-test-storage"><?php esc_html_e( 'Storage kapcsolat tesztelése', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></button>
				<span id="wcbsd-storage-test-result" class="wcbsd-inline-result" aria-live="polite"></span>
			</p>
			<p>
				<label for="wcbsd-test-path"><?php esc_html_e( 'Teszt útvonal:', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></label>
				<input type="text" id="wcbsd-test-path" class="regular-text" value="test.pdf">
				<button type="button" class="button" id="wcbsd-test-signed-url"><?php esc_html_e( 'Signed URL generálása', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></button>
			</p>
			<p id="wcbsd-signed-test-result" class="wcbsd-test-url" aria-live="polite"></p>
		</div>
		<?php
	}

	private function render_secret_row( string $key, string $label ): void {
		$is_set = Settings::has_secret( $key );
		?>
		<tr>
			<th scope="row"><label for="wcbsd-<?php echo esc_attr( str_replace( '_', '-', $key ) ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<input id="wcbsd-<?php echo esc_attr( str_replace( '_', '-', $key ) ); ?>" class="regular-text" type="password" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[<?php echo esc_attr( $key ); ?>]" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $is_set ? __( '•••••••• (beállítva)', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) : '' ); ?>">
				<?php if ( $is_set ) : ?>
					<span class="wcbsd-secret-set"><?php esc_html_e( 'Titkosítva tárolva', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></span>
					<label class="wcbsd-delete-secret"><input type="checkbox" name="<?php echo esc_attr( Settings::OPTION_NAME ); ?>[delete_<?php echo esc_attr( $key ); ?>]" value="1"> <?php esc_html_e( 'Kulcs törlése', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></label>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Üresen hagyva a meglévő kulcs nem változik.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * @param array<string, mixed> $input
	 */
	private function sanitize_secret( string $key, array $input, string $existing ): string {
		if ( ! empty( $input[ 'delete_' . $key ] ) ) {
			return '';
		}

		$value = trim( (string) ( $input[ $key ] ?? '' ) );
		$value = preg_replace( '/[\x00-\x1F\x7F]/', '', $value ) ?? '';
		if ( '' === $value ) {
			return $existing;
		}

		try {
			if ( Encryption::is_encrypted_value( $value ) ) {
				Encryption::decrypt( $value );
				return $value;
			}

			return Encryption::encrypt( $value );
		} catch ( RuntimeException $exception ) {
			add_settings_error(
				Settings::OPTION_NAME,
				'wcbsd_encryption_failed_' . $key,
				__( 'A kulcs titkosítása nem sikerült; a korábbi érték megmaradt. Ellenőrizd az OpenSSL vagy Sodium PHP kiterjesztést.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' )
			);

			return $existing;
		}
	}

	private function sanitize_storage_zone( string $value ): string {
		$value = trim( sanitize_text_field( $value ) );
		if ( '' !== $value && ! preg_match( '/^[A-Za-z0-9_-]+$/', $value ) ) {
			add_settings_error( Settings::OPTION_NAME, 'wcbsd_invalid_storage_zone', __( 'A Storage Zone neve csak betűt, számot, kötőjelet és aláhúzást tartalmazhat.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) );
			return '';
		}

		return $value;
	}

	private function sanitize_storage_endpoint( string $value ): string {
		$hostname = $this->extract_hostname( $value, false );
		if ( '' === $hostname || ! preg_match( '/^(?:[a-z0-9-]+\.)*storage\.bunnycdn\.com$/', $hostname ) ) {
			add_settings_error( Settings::OPTION_NAME, 'wcbsd_invalid_storage_endpoint', __( 'Érvénytelen Bunny Storage endpoint; az alapértelmezett endpoint lett beállítva.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) );
			return 'storage.bunnycdn.com';
		}

		return $hostname;
	}

	private function sanitize_cdn_hostname( string $value ): string {
		$hostname = $this->extract_hostname( $value, true );
		if ( '' !== trim( $value ) && '' === $hostname ) {
			add_settings_error( Settings::OPTION_NAME, 'wcbsd_invalid_cdn_hostname', __( 'A CDN hostname vagy URL érvénytelen.', 'in-spiration-bunny-net-secure-downloads-for-woocommerce' ) );
			return '';
		}

		return $hostname;
	}

	private function extract_storage_zone_from_url( string $value ): string {
		$value = trim( sanitize_text_field( $value ) );
		if ( '' === $value ) {
			return '';
		}

		$has_scheme = 1 === preg_match( '#^[a-z][a-z0-9+.-]*://#i', $value );
		$url        = $has_scheme ? $value : 'https://' . ltrim( $value, '/' );
		$parsed     = wp_parse_url( $url );
		if ( ! is_array( $parsed ) || empty( $parsed['path'] ) ) {
			return '';
		}

		$segments = array_values( array_filter( explode( '/', trim( (string) $parsed['path'], '/' ) ), 'strlen' ) );
		return isset( $segments[0] ) ? rawurldecode( (string) $segments[0] ) : '';
	}

	private function extract_hostname( string $value, bool $allow_port ): string {
		$value = trim( sanitize_text_field( $value ) );
		if ( '' === $value ) {
			return '';
		}

		$has_scheme = 1 === preg_match( '#^[a-z][a-z0-9+.-]*://#i', $value );
		$url        = $has_scheme ? $value : 'https://' . ltrim( $value, '/' );
		$parsed     = wp_parse_url( $url );

		if ( ! is_array( $parsed )
			|| empty( $parsed['host'] )
			|| ! in_array( strtolower( (string) ( $parsed['scheme'] ?? '' ) ), array( 'http', 'https' ), true )
			|| isset( $parsed['user'] )
			|| isset( $parsed['pass'] )
		) {
			return '';
		}

		$hostname = strtolower( rtrim( (string) $parsed['host'], '.' ) );
		if ( ! preg_match( '/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $hostname ) ) {
			return '';
		}

		if ( $allow_port && isset( $parsed['port'] ) && $parsed['port'] >= 1 && $parsed['port'] <= 65535 ) {
			$hostname .= ':' . (int) $parsed['port'];
		}

		return $hostname;
	}
}
