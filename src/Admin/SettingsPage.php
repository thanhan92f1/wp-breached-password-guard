<?php
/**
 * Settings screen.
 *
 * @package BreachedPasswordGuard
 */

namespace BreachedPasswordGuard\Admin;

use BreachedPasswordGuard\Settings;

/**
 * Settings > Breached Passwords.
 */
final class SettingsPage {

	/**
	 * Menu slug.
	 */
	public const PAGE = 'bpguard-settings';

	/**
	 * Settings group used by settings_fields().
	 */
	public const GROUP = 'bpguard_settings_group';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_init', [ $this, 'register_setting' ] );
		add_action( 'admin_menu', [ $this, 'add_page' ] );
		add_filter( 'plugin_action_links_' . plugin_basename( BPGUARD_FILE ), [ $this, 'action_links' ] );
	}

	/**
	 * Register the option and its sanitiser.
	 *
	 * @return void
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			Settings::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ Settings::class, 'sanitize' ],
				'default'           => Settings::defaults(),
				'show_in_rest'      => false,
			]
		);
	}

	/**
	 * Add the page under Settings.
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_options_page(
			__( 'Breached Password Guard', 'wp-breached-password-guard' ),
			__( 'Breached Passwords', 'wp-breached-password-guard' ),
			'manage_options',
			self::PAGE,
			[ $this, 'render' ]
		);
	}

	/**
	 * Add a "Settings" link on the Plugins screen.
	 *
	 * @param array<int|string, string> $links Existing links.
	 * @return array<int|string, string>
	 */
	public function action_links( $links ): array {
		$links   = is_array( $links ) ? $links : [];
		$links[] = sprintf(
			'<a href="%1$s">%2$s</a>',
			esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ),
			esc_html__( 'Settings', 'wp-breached-password-guard' )
		);

		return $links;
	}

	/**
	 * Render the page.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$stored = get_option( Settings::OPTION, [] );
		$values = Settings::from_array( is_array( $stored ) ? $stored : [] )->to_array();
		$roles  = wp_roles()->get_names();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<p>
				<?php esc_html_e( 'New passwords are checked against the Have I Been Pwned "Pwned Passwords" corpus. Only the first five characters of the password\'s SHA-1 hash are sent; the password itself never leaves this server.', 'wp-breached-password-guard' ); ?>
			</p>
			<form action="options.php" method="post">
				<?php settings_fields( self::GROUP ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="bpguard-mode"><?php esc_html_e( 'When a password is breached', 'wp-breached-password-guard' ); ?></label></th>
						<td>
							<select id="bpguard-mode" name="<?php echo esc_attr( $this->field( 'mode' ) ); ?>">
								<option value="<?php echo esc_attr( Settings::MODE_BLOCK ); ?>" <?php selected( $values['mode'], Settings::MODE_BLOCK ); ?>><?php esc_html_e( 'Reject it', 'wp-breached-password-guard' ); ?></option>
								<option value="<?php echo esc_attr( Settings::MODE_WARN ); ?>" <?php selected( $values['mode'], Settings::MODE_WARN ); ?>><?php esc_html_e( 'Accept it, but remind the user to change it', 'wp-breached-password-guard' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bpguard-threshold"><?php esc_html_e( 'Minimum breach count', 'wp-breached-password-guard' ); ?></label></th>
						<td>
							<input type="number" min="1" step="1" class="small-text" id="bpguard-threshold" name="<?php echo esc_attr( $this->field( 'threshold' ) ); ?>" value="<?php echo esc_attr( (string) $values['threshold'] ); ?>" />
							<p class="description"><?php esc_html_e( 'A password is treated as breached when it appears at least this many times. 1 follows NIST SP 800-63B strictly.', 'wp-breached-password-guard' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Enforce for roles', 'wp-breached-password-guard' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Enforce for roles', 'wp-breached-password-guard' ); ?></legend>
								<?php foreach ( $roles as $slug => $name ) : ?>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( $this->field( 'roles' ) ); ?>[]" value="<?php echo esc_attr( (string) $slug ); ?>" <?php checked( in_array( (string) $slug, $values['roles'], true ) ); ?> />
										<?php echo esc_html( translate_user_role( $name ) ); ?>
									</label><br />
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Leave all unchecked to enforce for every user.', 'wp-breached-password-guard' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Existing passwords', 'wp-breached-password-guard' ); ?></th>
						<td>
							<?php $this->checkbox( 'login_warning', $values['login_warning'], __( 'Check the password at login and remind users whose password is breached. Logins are never blocked.', 'wp-breached-password-guard' ) ); ?>
							<p class="description"><?php esc_html_e( 'Adds one cached API lookup to each successful login.', 'wp-breached-password-guard' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'WooCommerce', 'wp-breached-password-guard' ); ?></th>
						<td>
							<?php $this->checkbox( 'woocommerce', $values['woocommerce'], __( 'Also check passwords on WooCommerce registration, checkout account creation and the Account details form.', 'wp-breached-password-guard' ) ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'If the check is unavailable', 'wp-breached-password-guard' ); ?></th>
						<td>
							<?php $this->checkbox( 'fail_open', $values['fail_open'], __( 'Accept the password (fail open). Uncheck to reject it until the service responds again.', 'wp-breached-password-guard' ) ); ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bpguard-timeout"><?php esc_html_e( 'Request timeout (seconds)', 'wp-breached-password-guard' ); ?></label></th>
						<td>
							<input type="number" min="1" max="10" step="1" class="small-text" id="bpguard-timeout" name="<?php echo esc_attr( $this->field( 'timeout' ) ); ?>" value="<?php echo esc_attr( (string) $values['timeout'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="bpguard-cache-hours"><?php esc_html_e( 'Cache range responses (hours)', 'wp-breached-password-guard' ); ?></label></th>
						<td>
							<input type="number" min="0" max="168" step="1" class="small-text" id="bpguard-cache-hours" name="<?php echo esc_attr( $this->field( 'cache_hours' ) ); ?>" value="<?php echo esc_attr( (string) $values['cache_hours'] ); ?>" />
							<p class="description"><?php esc_html_e( '0 disables the cache. Cached data is the public range response for a hash prefix, never a password or full hash.', 'wp-breached-password-guard' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Name attribute for a setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private function field( string $key ): string {
		return Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * Print a checkbox preceded by a hidden "0" so that unchecking is saved.
	 *
	 * @param string $key     Setting key.
	 * @param bool   $checked Current value.
	 * @param string $label   Label text.
	 * @return void
	 */
	private function checkbox( string $key, bool $checked, string $label ): void {
		printf(
			'<input type="hidden" name="%1$s" value="0" /><label><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label>',
			esc_attr( $this->field( $key ) ),
			checked( $checked, true, false ),
			esc_html( $label )
		);
	}
}
