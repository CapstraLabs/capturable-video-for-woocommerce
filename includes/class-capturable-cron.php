<?php
/**
 * WP-Cron poller. The Integrations API has no outbound webhooks, so a
 * once-a-minute event polls every product with in-flight generations and
 * finalizes completed jobs. The event unschedules itself when nothing is
 * pending, so idle stores incur zero cron overhead.
 *
 * @package CapturableVideo
 */

defined( 'ABSPATH' ) || exit;

class Capturable_Cron {

	const HOOK     = 'capturable_poll_jobs';
	const INTERVAL = 'capturable_minutely';

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'register_interval' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::HOOK, array( __CLASS__, 'poll_all' ) );
	}

	/**
	 * Register a 60-second interval. Polling is a single cheap GET per
	 * in-flight generation and only runs while work is pending.
	 *
	 * @param array $schedules Cron schedules.
	 * @return array
	 */
	public static function register_interval( $schedules ) {
		$schedules[ self::INTERVAL ] = array(
			'interval' => 60,
			'display'  => __( 'Every minute (Capturable polling)', 'capturable-video' ),
		);
		return $schedules;
	}

	/**
	 * Ensure the polling event is scheduled.
	 */
	public static function ensure_scheduled() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 30, self::INTERVAL, self::HOOK );
		}
	}

	/**
	 * Remove the polling event (deactivation / nothing pending).
	 */
	public static function clear() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Poll every product with pending generations.
	 */
	public static function poll_all() {
		$pending      = Capturable_Jobs::get_pending_products();
		$any_pending  = false;

		foreach ( $pending as $product_id ) {
			if ( Capturable_Jobs::poll_product( $product_id ) ) {
				$any_pending = true;
			}
		}

		if ( ! $any_pending ) {
			self::clear();
		}
	}
}
