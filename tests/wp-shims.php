<?php
/**
 * Minimal WordPress shims so pure plugin logic (API response parsing, job
 * state helpers, prompt templating) can be unit-tested with plain PHP —
 * no WordPress install required.
 *
 * @package CapturableVideo\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}
if ( ! defined( 'CAPTURABLE_VIDEO_VERSION' ) ) {
	define( 'CAPTURABLE_VIDEO_VERSION', 'test' );
}
if ( ! defined( 'CAPTURABLE_VIDEO_DEFAULT_API_BASE' ) ) {
	define( 'CAPTURABLE_VIDEO_DEFAULT_API_BASE', 'https://api.capturable.ai' );
}

$GLOBALS['__test_options'] = array();

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['__test_options'] ) ? $GLOBALS['__test_options'][ $name ] : $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value, $autoload = null ) {
		$GLOBALS['__test_options'][ $name ] = $value;
		return true;
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = null ) {
		return $text;
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $code;
		private $message;
		private $data;

		public function __construct( $code = '', $message = '', $data = null ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}

		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}
