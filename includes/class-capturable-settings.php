<?php
/**
 * Plugin settings: API key, API base, generation defaults, prompt templates.
 *
 * @package CapturableVideo
 */

defined( 'ABSPATH' ) || exit;

class Capturable_Settings {

	const OPTION_API_KEY  = 'capturable_api_key';
	const OPTION_API_BASE = 'capturable_api_base';
	const OPTION_DEFAULTS = 'capturable_defaults';
	const OPTION_MODELS   = 'capturable_models_cache';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	public static function register_settings() {
		register_setting(
			'capturable_settings',
			self::OPTION_API_KEY,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_api_key' ),
				'default'           => '',
			)
		);
		register_setting(
			'capturable_settings',
			self::OPTION_API_BASE,
			array(
				'type'              => 'string',
				'sanitize_callback' => 'esc_url_raw',
				'default'           => CAPTURABLE_VIDEO_DEFAULT_API_BASE,
			)
		);
		register_setting(
			'capturable_settings',
			self::OPTION_DEFAULTS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_defaults' ),
				'default'           => self::default_settings(),
			)
		);
	}

	/**
	 * Default generation settings.
	 *
	 * @return array
	 */
	public static function default_settings() {
		return array(
			'video_model'    => '',
			'aspect_ratio'   => '9:16',
			'photo_count'    => 2,
			'photo_prompt'   => __( 'Professional product placement photo of {product_title} in a bright lifestyle setting, styled scene, photorealistic, high detail.', 'capturable-video' ),
			'video_prompt'   => __( 'A short, punchy product showcase video for {product_title}. Highlight the product in real-life use with dynamic camera moves and clean lighting.', 'capturable-video' ),
			'auto_embed'     => false,
		);
	}

	/**
	 * Current settings merged over defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$saved = get_option( self::OPTION_DEFAULTS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::default_settings(), $saved );
	}

	/**
	 * Keep the previously saved key when the masked placeholder is submitted.
	 *
	 * @param string $value Submitted key.
	 * @return string
	 */
	public static function sanitize_api_key( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value || preg_match( '/^\*+$/', $value ) ) {
			return (string) get_option( self::OPTION_API_KEY, '' );
		}
		return sanitize_text_field( $value );
	}

	/**
	 * Sanitize the defaults option.
	 *
	 * @param mixed $value Raw submitted value.
	 * @return array
	 */
	public static function sanitize_defaults( $value ) {
		$defaults = self::default_settings();
		if ( ! is_array( $value ) ) {
			return $defaults;
		}
		$aspect = isset( $value['aspect_ratio'] ) ? (string) $value['aspect_ratio'] : $defaults['aspect_ratio'];
		if ( ! in_array( $aspect, array( '16:9', '9:16', '1:1', '4:5' ), true ) ) {
			$aspect = $defaults['aspect_ratio'];
		}
		return array(
			'video_model'  => isset( $value['video_model'] ) ? sanitize_text_field( $value['video_model'] ) : '',
			'aspect_ratio' => $aspect,
			'photo_count'  => isset( $value['photo_count'] ) ? max( 1, min( 4, (int) $value['photo_count'] ) ) : $defaults['photo_count'],
			'photo_prompt' => isset( $value['photo_prompt'] ) ? sanitize_textarea_field( $value['photo_prompt'] ) : $defaults['photo_prompt'],
			'video_prompt' => isset( $value['video_prompt'] ) ? sanitize_textarea_field( $value['video_prompt'] ) : $defaults['video_prompt'],
			'auto_embed'   => ! empty( $value['auto_embed'] ),
		);
	}

	/**
	 * Render a prompt template for a product. Pure helper (unit-tested).
	 *
	 * @param string $template      Template with {product_title} / {product_description} tokens.
	 * @param string $title         Product title.
	 * @param string $description   Product short description.
	 * @return string
	 */
	public static function render_prompt( $template, $title, $description = '' ) {
		$prompt = str_replace(
			array( '{product_title}', '{product_description}' ),
			array( $title, $description ),
			(string) $template
		);
		$prompt = trim( preg_replace( '/\s+/', ' ', $prompt ) );
		// Integrations API caps prompts; keep a safe margin.
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $prompt, 0, 4000 );
		}
		return substr( $prompt, 0, 4000 );
	}

	/**
	 * Cache the /models response (plan + eligible models) for the settings UI.
	 *
	 * @param array $models Models payload.
	 */
	public static function cache_models( $models ) {
		update_option( self::OPTION_MODELS, $models, false );
	}

	/**
	 * @return array|null
	 */
	public static function get_cached_models() {
		$cached = get_option( self::OPTION_MODELS, null );
		return is_array( $cached ) ? $cached : null;
	}
}
