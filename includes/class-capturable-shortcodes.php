<?php
/**
 * Storefront output: `[capturable_video]` shortcode and optional auto-embed
 * on the single product page.
 *
 * @package CapturableVideo
 */

defined( 'ABSPATH' ) || exit;

class Capturable_Shortcodes {

	public static function init() {
		add_shortcode( 'capturable_video', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		$settings = Capturable_Settings::get_settings();
		if ( ! empty( $settings['auto_embed'] ) ) {
			add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'auto_embed' ), 15 );
		}
	}

	public static function enqueue_assets() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		wp_enqueue_style(
			'capturable-video',
			CAPTURABLE_VIDEO_PLUGIN_URL . 'public/css/capturable-video.css',
			array(),
			CAPTURABLE_VIDEO_VERSION
		);
	}

	/**
	 * `[capturable_video product_id="123" autoplay="false" muted="true" loop="true"]`
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'product_id' => 0,
				'autoplay'   => 'false',
				'muted'      => 'true',
				'loop'       => 'true',
			),
			$atts,
			'capturable_video'
		);

		$product_id = absint( $atts['product_id'] );
		if ( ! $product_id && function_exists( 'is_product' ) && is_product() ) {
			$product_id = get_the_ID();
		}
		if ( ! $product_id ) {
			return '';
		}

		$video = get_post_meta( $product_id, Capturable_Jobs::META_VIDEO, true );
		if ( ! is_array( $video ) || empty( $video['attachmentId'] ) ) {
			return '';
		}
		$url = wp_get_attachment_url( (int) $video['attachmentId'] );
		if ( ! $url ) {
			return '';
		}

		$autoplay = filter_var( $atts['autoplay'], FILTER_VALIDATE_BOOLEAN );
		$muted    = filter_var( $atts['muted'], FILTER_VALIDATE_BOOLEAN );
		$loop     = filter_var( $atts['loop'], FILTER_VALIDATE_BOOLEAN );

		return sprintf(
			'<div class="capturable-video-wrap"><video class="capturable-video-player" controls playsinline preload="metadata"%s%s%s src="%s" aria-label="%s"></video></div>',
			$autoplay ? ' autoplay' : '',
			$muted || $autoplay ? ' muted' : '',
			$loop ? ' loop' : '',
			esc_url( $url ),
			esc_attr(
				sprintf(
					/* translators: %s: product title */
					__( 'Product video for %s', 'capturable-video' ),
					get_the_title( $product_id )
				)
			)
		);
	}

	/**
	 * Render the product video below the single-product summary when enabled.
	 */
	public static function auto_embed() {
		// Shortcode resolves the current product and returns '' when no video exists.
		echo do_shortcode( '[capturable_video]' );
	}
}
