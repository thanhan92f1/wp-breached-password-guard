<?php
/**
 * Minimal stand-ins for the core classes the plugin type-checks against.
 *
 * Only the behaviour the plugin relies on is implemented. Integration tests run against the real classes.
 *
 * @package BreachedPasswordGuard
 */

// phpcs:ignoreFile

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		/** @var array<string, list<string>> */
		public $errors = [];

		public function __construct( $code = '', $message = '', $data = '' ) {
			if ( '' !== $code ) {
				$this->add( $code, $message, $data );
			}
		}

		public function add( $code, $message, $data = '' ) {
			$this->errors[ $code ][] = $message;
		}

		public function get_error_codes() {
			return array_keys( $this->errors );
		}

		public function get_error_code() {
			$codes = $this->get_error_codes();
			return $codes[0] ?? '';
		}

		public function get_error_message( $code = '' ) {
			if ( '' === $code ) {
				$code = $this->get_error_code();
			}
			return $this->errors[ $code ][0] ?? '';
		}

		public function has_errors() {
			return [] !== $this->errors;
		}

		public function merge_from( WP_Error $error ) {
			foreach ( $error->errors as $code => $messages ) {
				foreach ( $messages as $message ) {
					$this->add( $code, $message );
				}
			}
		}
	}
}

if ( ! class_exists( 'WP_User' ) ) {
	class WP_User {
		public $ID         = 0;
		public $roles      = [];
		public $user_login = '';
		public $user_email = '';
		public $user_pass  = '';
	}
}
