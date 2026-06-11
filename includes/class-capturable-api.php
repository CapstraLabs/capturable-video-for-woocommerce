<?php
/**
 * Thin HTTP client for the Capturable Integrations API (`/v1/integrations`).
 *
 * Auth is a per-merchant API key sent as `X-Api-Key`. Every method returns a
 * decoded array on success or a WP_Error carrying the API error code so the
 * admin UI can surface actionable messages (insufficient credits, plan gates,
 * rate limits) verbatim.
 *
 * @package CapturableVideo
 */

defined( 'ABSPATH' ) || exit;

class Capturable_API {

	/** @var string */
	private $api_key;

	/** @var string */
	private $api_base;

	public function __construct( $api_key = null, $api_base = null ) {
		$this->api_key  = null !== $api_key ? $api_key : (string) get_option( 'capturable_api_key', '' );
		$base           = null !== $api_base ? $api_base : (string) get_option( 'capturable_api_base', CAPTURABLE_VIDEO_DEFAULT_API_BASE );
		$this->api_base = rtrim( $base, '/' );
	}

	/**
	 * Whether an API key has been configured.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== $this->api_key;
	}

	/**
	 * Map a raw HTTP status + body into a result array or WP_Error.
	 *
	 * Pure (no WP HTTP usage) so it is unit-testable.
	 *
	 * @param int    $status_code HTTP status.
	 * @param string $body        Raw response body.
	 * @return array|WP_Error
	 */
	public static function parse_response( $status_code, $body ) {
		$decoded = json_decode( (string) $body, true );

		if ( $status_code >= 200 && $status_code < 300 ) {
			return is_array( $decoded ) ? $decoded : array();
		}

		$code    = 'capturable_api_error';
		$message = sprintf( 'Capturable API error (HTTP %d).', $status_code );
		if ( is_array( $decoded ) ) {
			if ( ! empty( $decoded['code'] ) && is_string( $decoded['code'] ) ) {
				$code = $decoded['code'];
			}
			if ( ! empty( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
				$message = $decoded['message'];
			}
		}

		return new WP_Error( $code, $message, array( 'status' => $status_code ) );
	}

	/**
	 * Perform a request against the Integrations API.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path under /v1/integrations (leading slash).
	 * @param array|null $body   JSON body for POST requests.
	 * @return array|WP_Error
	 */
	public function request( $method, $path, $body = null ) {
		if ( ! $this->is_configured() ) {
			return new WP_Error(
				'capturable_not_configured',
				__( 'No Capturable API key configured. Add one under Capturable → Settings.', 'capturable-video' )
			);
		}

		$args = array(
			'method'  => $method,
			'timeout' => 45,
			'headers' => array(
				'X-Api-Key'    => $this->api_key,
				'Content-Type' => 'application/json',
				'User-Agent'   => 'capturable-video-for-woocommerce/' . CAPTURABLE_VIDEO_VERSION,
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $this->api_base . '/v1/integrations' . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return self::parse_response(
			(int) wp_remote_retrieve_response_code( $response ),
			wp_remote_retrieve_body( $response )
		);
	}

	/**
	 * List eligible models (also serves as the connection test — returns plan info).
	 *
	 * @return array|WP_Error
	 */
	public function get_models() {
		return $this->request( 'GET', '/models' );
	}

	/**
	 * Ingest a remote product image into a Capturable asset.
	 *
	 * @param string      $image_url  Public image URL.
	 * @param string|null $project_id Optional existing project.
	 * @param string|null $filename   Optional filename hint.
	 * @return array|WP_Error
	 */
	public function ingest_url( $image_url, $project_id = null, $filename = null ) {
		$body = array( 'imageUrl' => $image_url );
		if ( $project_id ) {
			$body['projectId'] = $project_id;
		}
		if ( $filename ) {
			$body['filename'] = $filename;
		}
		return $this->request( 'POST', '/assets/ingest-url', $body );
	}

	/**
	 * Create a product branding reference from an existing asset.
	 *
	 * @param string $name     Branding name (product title).
	 * @param string $asset_id Ingested asset id.
	 * @param string $type     Branding type.
	 * @return array|WP_Error
	 */
	public function branding_from_asset( $name, $asset_id, $type = 'product' ) {
		return $this->request(
			'POST',
			'/branding/from-image',
			array(
				'name'         => $name,
				'assetId'      => $asset_id,
				'brandingType' => $type,
			)
		);
	}

	/**
	 * Generate product placement photo(s) — the product image is used as a
	 * reference so the real product appears in the generated scene.
	 *
	 * @param array $args { prompt, assetId|imageUrl, imageCount, aspectRatio, projectId }.
	 * @return array|WP_Error
	 */
	public function product_shot( $args ) {
		return $this->request( 'POST', '/images/product-shot', $args );
	}

	/**
	 * Quick video: plan + auto-approve + render in one call. Returns 202 with
	 * a pipelineId to poll.
	 *
	 * @param array $args { prompt, title, aspectRatio, videoModel, references }.
	 * @return array|WP_Error
	 */
	public function quick_video( $args ) {
		return $this->request( 'POST', '/videos/quick', $args );
	}

	/**
	 * Poll a render pipeline.
	 *
	 * @param string $pipeline_id Pipeline id.
	 * @return array|WP_Error
	 */
	public function get_pipeline( $pipeline_id ) {
		return $this->request( 'GET', '/pipelines/' . rawurlencode( $pipeline_id ) );
	}

	/**
	 * Poll a generation job; on completion includes output.downloadUrl.
	 *
	 * @param string $job_id Generation job id.
	 * @return array|WP_Error
	 */
	public function get_job( $job_id ) {
		return $this->request( 'GET', '/jobs/' . rawurlencode( $job_id ) );
	}
}
