<?php
/**
 * Plain-PHP unit tests for the pure plugin logic (no WordPress install
 * needed). Run with: php tests/run-tests.php
 *
 * @package CapturableVideo\Tests
 */

require __DIR__ . '/wp-shims.php';
require dirname( __DIR__ ) . '/includes/class-capturable-api.php';
require dirname( __DIR__ ) . '/includes/class-capturable-settings.php';
require dirname( __DIR__ ) . '/includes/class-capturable-jobs.php';

$GLOBALS['__failures'] = 0;
$GLOBALS['__passes']   = 0;

function check( $label, $condition ) {
	if ( $condition ) {
		++$GLOBALS['__passes'];
		echo "  ok  - {$label}\n";
	} else {
		++$GLOBALS['__failures'];
		echo "  FAIL - {$label}\n";
	}
}

echo "Capturable_API::parse_response\n";

$ok = Capturable_API::parse_response( 200, '{"planName":"Pro","videoModels":[]}' );
check( '2xx returns decoded array', is_array( $ok ) && 'Pro' === $ok['planName'] );

$ok_empty = Capturable_API::parse_response( 202, 'not-json' );
check( '2xx with non-JSON body returns empty array', is_array( $ok_empty ) && array() === $ok_empty );

$err = Capturable_API::parse_response( 402, '{"code":"insufficient_credits","message":"Insufficient balance."}' );
check( 'error carries API code', is_wp_error( $err ) && 'insufficient_credits' === $err->get_error_code() );
check( 'error carries API message', is_wp_error( $err ) && 'Insufficient balance.' === $err->get_error_message() );
check( 'error carries HTTP status', is_wp_error( $err ) && 402 === $err->get_error_data()['status'] );

$err_plain = Capturable_API::parse_response( 500, '' );
check( 'error without body falls back to generic code', is_wp_error( $err_plain ) && 'capturable_api_error' === $err_plain->get_error_code() );

$err_plan = Capturable_API::parse_response( 403, '{"code":"plan_upgrade_required","message":"API access requires Pro."}' );
check( 'plan gate surfaces verbatim', is_wp_error( $err_plan ) && 'plan_upgrade_required' === $err_plan->get_error_code() );

echo "\nCapturable_API auth guard\n";

$GLOBALS['__test_options'] = array();
$api                       = new Capturable_API();
check( 'unconfigured client reports not configured', ! $api->is_configured() );
$guard = $api->request( 'GET', '/models' );
check( 'unconfigured request returns capturable_not_configured', is_wp_error( $guard ) && 'capturable_not_configured' === $guard->get_error_code() );

$api_with_key = new Capturable_API( 'aicl_test', 'https://api.example.com/' );
check( 'configured client reports configured', $api_with_key->is_configured() );

echo "\nCapturable_Jobs pipeline helpers\n";

check( 'completed is terminal', Capturable_Jobs::is_terminal_pipeline_status( 'completed' ) );
check( 'failed is terminal', Capturable_Jobs::is_terminal_pipeline_status( 'failed' ) );
check( 'running is not terminal', ! Capturable_Jobs::is_terminal_pipeline_status( 'running' ) );
check( 'pending job is not terminal', ! Capturable_Jobs::is_terminal_job_status( 'pending' ) );

$pipeline = array(
	'status'      => 'completed',
	'scenesState' => array(
		array( 'index' => 1, 'videoJobId' => 'gen_b', 'phase' => 'done' ),
		array( 'index' => 0, 'videoJobId' => 'gen_a', 'phase' => 'done' ),
		array( 'index' => 2, 'videoJobId' => null, 'phase' => 'failed', 'error' => 'Frame rejected.' ),
	),
);
$ids      = Capturable_Jobs::extract_video_job_ids( $pipeline );
check( 'video job ids ordered by scene index', array( 'gen_a', 'gen_b' ) === $ids );
check( 'null videoJobId skipped', 2 === count( $ids ) );
check( 'pipeline error extracted', 'Frame rejected.' === Capturable_Jobs::extract_pipeline_error( $pipeline ) );
check( 'no scenes -> no job ids', array() === Capturable_Jobs::extract_video_job_ids( array() ) );
check( 'no error -> empty string', '' === Capturable_Jobs::extract_pipeline_error( array( 'scenesState' => array( array( 'index' => 0 ) ) ) ) );

echo "\nCapturable_Jobs::summarize_photo_jobs\n";

$summary = Capturable_Jobs::summarize_photo_jobs(
	array(
		array( 'jobId' => 'a', 'status' => 'completed' ),
		array( 'jobId' => 'b', 'status' => 'pending' ),
		array( 'jobId' => 'c', 'status' => 'failed' ),
		array( 'jobId' => 'd', 'status' => 'cancelled' ),
		array( 'jobId' => 'e' ),
	)
);
check( 'total counted', 5 === $summary['total'] );
check( 'completed counted', 1 === $summary['completed'] );
check( 'pending includes missing status', 2 === $summary['pending'] );
check( 'failed includes cancelled', 2 === $summary['failed'] );
check( 'non-array input is safe', 0 === Capturable_Jobs::summarize_photo_jobs( null )['total'] );

echo "\nCapturable_Settings::render_prompt\n";

$prompt = Capturable_Settings::render_prompt(
	'Showcase {product_title}: {product_description}',
	'Acme Mug',
	"A   sturdy\nceramic mug"
);
check( 'tokens replaced + whitespace collapsed', 'Showcase Acme Mug: A sturdy ceramic mug' === $prompt );

$long = Capturable_Settings::render_prompt( str_repeat( 'x', 5000 ), 'T' );
check( 'prompt capped at 4000 chars', 4000 === strlen( $long ) );

echo "\n----------------------------------------\n";
echo sprintf( "%d passed, %d failed\n", $GLOBALS['__passes'], $GLOBALS['__failures'] );
exit( $GLOBALS['__failures'] > 0 ? 1 : 0 );
