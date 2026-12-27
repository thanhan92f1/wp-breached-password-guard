<?php
/**
 * WooCommerce hooks, exercised the way WooCommerce calls them. WooCommerce itself is not installed.
 *
 * @package BreachedPasswordGuard
 */

// phpcs:ignoreFile

namespace BreachedPasswordGuard\Tests\Integration;

use WP_Error;

final class WooCommerceTest extends IntegrationTestCase {

	public function test_my_account_registration_is_checked(): void {
		$this->breach( 'shopping1' );
		$_POST['password'] = 'shopping1';

		$errors = apply_filters( 'woocommerce_registration_errors', new WP_Error(), 'shopper', 'shopper@example.com' );

		$this->assertSame( [ 'bpguard_breached' ], $errors->get_error_codes() );
	}

	public function test_checkout_account_creation_is_checked(): void {
		$this->breach( 'shopping1' );
		$_POST['account_password'] = 'shopping1';

		$errors = apply_filters( 'woocommerce_registration_errors', new WP_Error(), '', 'shopper@example.com' );

		$this->assertSame( [ 'bpguard_breached' ], $errors->get_error_codes() );
	}

	public function test_generated_passwords_are_not_checked(): void {
		$errors = apply_filters( 'woocommerce_registration_errors', new WP_Error(), 'shopper', 'shopper@example.com' );

		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( [], $this->api_requests );
	}

	public function test_customer_role_filter_is_honoured(): void {
		$this->set_settings( [ 'roles' => [ 'administrator' ] ] );
		$this->breach( 'shopping1' );
		$_POST['password'] = 'shopping1';

		$errors = apply_filters( 'woocommerce_registration_errors', new WP_Error(), 'shopper', 'shopper@example.com' );

		$this->assertFalse( $errors->has_errors() );
	}

	public function test_account_details_password_change_is_checked(): void {
		$user_id         = self::factory()->user->create( [ 'role' => 'subscriber' ] );
		$this->breach( 'shopping1' );
		$errors          = new WP_Error();
		$user            = new \stdClass();
		$user->ID        = $user_id;
		$user->user_pass = 'shopping1';

		do_action_ref_array( 'woocommerce_save_account_details_errors', [ &$errors, &$user ] );

		$this->assertSame( [ 'bpguard_breached' ], $errors->get_error_codes() );
	}

	public function test_woocommerce_checks_can_be_turned_off(): void {
		$this->set_settings( [ 'woocommerce' => '0' ] );
		$this->breach( 'shopping1' );
		$_POST['password'] = 'shopping1';

		$errors = apply_filters( 'woocommerce_registration_errors', new WP_Error(), 'shopper', 'shopper@example.com' );

		$this->assertFalse( $errors->has_errors() );
		$this->assertSame( [], $this->api_requests );
	}
}
