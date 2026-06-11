<?php
/**
 * Generation job orchestration for products.
 *
 * Owns the per-product job state (post meta), starts photo/video generations
 * against the Capturable Integrations API, and finalizes completed jobs by
 * sideloading outputs into the media library and attaching them to products.
 *
 * State:
 *  - `_capturable_asset`      { assetId, projectId, sourceAttachmentId }
 *  - `_capturable_branding`   { brandingId, assetId }
 *  - `_capturable_photo_jobs` [ { jobId, status, attachmentId, error, createdAt } ]
 *  - `_capturable_video`      { pipelineId, status, attachmentId, error, videoJobIds, ... }
 *
 * @package CapturableVideo
 */

defined( 'ABSPATH' ) || exit;

class Capturable_Jobs {

	const META_ASSET      = '_capturable_asset';
	const META_BRANDING   = '_capturable_branding';
	const META_PHOTO_JOBS = '_capturable_photo_jobs';
	const META_VIDEO      = '_capturable_video';

	const OPTION_PENDING = 'capturable_pending_products';

	// ── Pure helpers (unit-tested without WordPress) ─────────────────────────

	/**
	 * Whether a pipeline status is terminal.
	 *
	 * @param string $status Pipeline status from the API.
	 * @return bool
	 */
	public static function is_terminal_pipeline_status( $status ) {
		return in_array( (string) $status, array( 'completed', 'failed', 'cancelled' ), true );
	}

	/**
	 * Whether a generation job status is terminal.
	 *
	 * @param string $status Job status from the API.
	 * @return bool
	 */
	public static function is_terminal_job_status( $status ) {
		return in_array( (string) $status, array( 'completed', 'failed', 'cancelled' ), true );
	}

	/**
	 * Extract per-scene video generation job ids from a pipeline status payload.
	 *
	 * @param array $pipeline Pipeline payload from GET /pipelines/{id}.
	 * @return string[] Ordered by scene index.
	 */
	public static function extract_video_job_ids( $pipeline ) {
		if ( empty( $pipeline['scenesState'] ) || ! is_array( $pipeline['scenesState'] ) ) {
			return array();
		}
		$scenes = $pipeline['scenesState'];
		usort(
			$scenes,
			static function ( $a, $b ) {
				return ( isset( $a['index'] ) ? (int) $a['index'] : 0 ) <=> ( isset( $b['index'] ) ? (int) $b['index'] : 0 );
			}
		);
		$ids = array();
		foreach ( $scenes as $scene ) {
			if ( ! empty( $scene['videoJobId'] ) && is_string( $scene['videoJobId'] ) ) {
				$ids[] = $scene['videoJobId'];
			}
		}
		return $ids;
	}

	/**
	 * First human-readable scene error from a pipeline payload, if any.
	 *
	 * @param array $pipeline Pipeline payload.
	 * @return string
	 */
	public static function extract_pipeline_error( $pipeline ) {
		if ( ! empty( $pipeline['scenesState'] ) && is_array( $pipeline['scenesState'] ) ) {
			foreach ( $pipeline['scenesState'] as $scene ) {
				if ( ! empty( $scene['error'] ) && is_string( $scene['error'] ) ) {
					return $scene['error'];
				}
			}
		}
		return '';
	}

	/**
	 * Summarize photo jobs into status counts.
	 *
	 * @param array $jobs Photo job rows.
	 * @return array { total, pending, completed, failed }
	 */
	public static function summarize_photo_jobs( $jobs ) {
		$summary = array(
			'total'     => 0,
			'pending'   => 0,
			'completed' => 0,
			'failed'    => 0,
		);
		if ( ! is_array( $jobs ) ) {
			return $summary;
		}
		foreach ( $jobs as $job ) {
			++$summary['total'];
			$status = isset( $job['status'] ) ? (string) $job['status'] : 'pending';
			if ( 'completed' === $status ) {
				++$summary['completed'];
			} elseif ( in_array( $status, array( 'failed', 'cancelled' ), true ) ) {
				++$summary['failed'];
			} else {
				++$summary['pending'];
			}
		}
		return $summary;
	}

	// ── Asset / branding bootstrap ───────────────────────────────────────────

	/**
	 * Ensure the product's featured image is ingested as a Capturable asset.
	 * Re-ingests when the featured image changed.
	 *
	 * @param int            $product_id Product id.
	 * @param Capturable_API $api        API client.
	 * @return array|WP_Error { assetId, projectId }
	 */
	public static function ensure_product_asset( $product_id, Capturable_API $api ) {
		$thumb_id = (int) get_post_thumbnail_id( $product_id );
		if ( ! $thumb_id ) {
			return new WP_Error(
				'capturable_no_image',
				__( 'This product has no featured image. Set a product image first — it is used as the AI reference.', 'capturable-video' )
			);
		}

		$existing = get_post_meta( $product_id, self::META_ASSET, true );
		if (
			is_array( $existing )
			&& ! empty( $existing['assetId'] )
			&& isset( $existing['sourceAttachmentId'] )
			&& (int) $existing['sourceAttachmentId'] === $thumb_id
		) {
			return $existing;
		}

		$image_url = wp_get_attachment_url( $thumb_id );
		if ( ! $image_url ) {
			return new WP_Error( 'capturable_no_image', __( 'Could not resolve the product image URL.', 'capturable-video' ) );
		}

		$result = $api->ingest_url( $image_url, null, sanitize_file_name( get_the_title( $product_id ) . '.jpg' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( empty( $result['assetId'] ) ) {
			return new WP_Error( 'capturable_ingest_failed', __( 'Capturable did not return an asset id for the product image.', 'capturable-video' ) );
		}

		$asset = array(
			'assetId'            => (string) $result['assetId'],
			'projectId'          => isset( $result['projectId'] ) ? (string) $result['projectId'] : '',
			'sourceAttachmentId' => $thumb_id,
		);
		update_post_meta( $product_id, self::META_ASSET, $asset );
		// Branding belongs to the previous asset — reset so it is recreated.
		delete_post_meta( $product_id, self::META_BRANDING );

		return $asset;
	}

	/**
	 * Ensure a product branding reference exists for the product image.
	 *
	 * @param int            $product_id Product id.
	 * @param Capturable_API $api        API client.
	 * @return array|WP_Error { brandingId, assetId }
	 */
	public static function ensure_product_branding( $product_id, Capturable_API $api ) {
		$asset = self::ensure_product_asset( $product_id, $api );
		if ( is_wp_error( $asset ) ) {
			return $asset;
		}

		$existing = get_post_meta( $product_id, self::META_BRANDING, true );
		if ( is_array( $existing ) && ! empty( $existing['brandingId'] ) && $existing['assetId'] === $asset['assetId'] ) {
			return $existing;
		}

		$result = $api->branding_from_asset( get_the_title( $product_id ), $asset['assetId'], 'product' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( empty( $result['brandingId'] ) ) {
			return new WP_Error( 'capturable_branding_failed', __( 'Capturable did not return a branding id.', 'capturable-video' ) );
		}

		$branding = array(
			'brandingId' => (string) $result['brandingId'],
			'assetId'    => $asset['assetId'],
		);
		update_post_meta( $product_id, self::META_BRANDING, $branding );

		return $branding;
	}

	// ── Start generations ────────────────────────────────────────────────────

	/**
	 * Start product placement photo jobs for a product.
	 *
	 * @param int   $product_id Product id.
	 * @param array $args       { prompt, count, aspect_ratio }.
	 * @return array|WP_Error Photo job rows added.
	 */
	public static function start_photo_jobs( $product_id, $args = array() ) {
		$api      = new Capturable_API();
		$settings = Capturable_Settings::get_settings();

		$asset = self::ensure_product_asset( $product_id, $api );
		if ( is_wp_error( $asset ) ) {
			return $asset;
		}

		$prompt = ! empty( $args['prompt'] )
			? (string) $args['prompt']
			: Capturable_Settings::render_prompt( $settings['photo_prompt'], get_the_title( $product_id ) );
		$count  = isset( $args['count'] ) ? max( 1, min( 4, (int) $args['count'] ) ) : (int) $settings['photo_count'];
		$aspect = ! empty( $args['aspect_ratio'] ) ? (string) $args['aspect_ratio'] : (string) $settings['aspect_ratio'];

		$result = $api->product_shot(
			array(
				'prompt'      => $prompt,
				'assetId'     => $asset['assetId'],
				'imageCount'  => $count,
				'aspectRatio' => $aspect,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( empty( $result['jobs'] ) || ! is_array( $result['jobs'] ) ) {
			return new WP_Error( 'capturable_no_jobs', __( 'Capturable accepted the request but returned no jobs.', 'capturable-video' ) );
		}

		$rows = get_post_meta( $product_id, self::META_PHOTO_JOBS, true );
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}
		$added = array();
		foreach ( $result['jobs'] as $job ) {
			if ( empty( $job['jobId'] ) ) {
				continue;
			}
			$row = array(
				'jobId'        => (string) $job['jobId'],
				'status'       => 'pending',
				'attachmentId' => 0,
				'error'        => '',
				'createdAt'    => time(),
			);
			$rows[]  = $row;
			$added[] = $row;
		}
		update_post_meta( $product_id, self::META_PHOTO_JOBS, $rows );

		self::mark_pending( $product_id );

		return $added;
	}

	/**
	 * Start a quick product video for a product.
	 *
	 * @param int   $product_id Product id.
	 * @param array $args       { prompt, aspect_ratio, video_model }.
	 * @return array|WP_Error Video state row.
	 */
	public static function start_video_job( $product_id, $args = array() ) {
		$api      = new Capturable_API();
		$settings = Capturable_Settings::get_settings();

		$existing = get_post_meta( $product_id, self::META_VIDEO, true );
		if ( is_array( $existing ) && ! empty( $existing['pipelineId'] ) && ! self::is_terminal_pipeline_status( $existing['status'] ) ) {
			return new WP_Error(
				'capturable_video_in_progress',
				__( 'A video is already being generated for this product. Wait for it to finish.', 'capturable-video' )
			);
		}

		$branding = self::ensure_product_branding( $product_id, $api );
		if ( is_wp_error( $branding ) ) {
			return $branding;
		}

		$title  = get_the_title( $product_id );
		$prompt = ! empty( $args['prompt'] )
			? (string) $args['prompt']
			: Capturable_Settings::render_prompt( $settings['video_prompt'], $title );
		$aspect = ! empty( $args['aspect_ratio'] ) ? (string) $args['aspect_ratio'] : (string) $settings['aspect_ratio'];

		$body = array(
			'prompt'      => $prompt,
			'title'       => sprintf( '%s — product video', $title ),
			'aspectRatio' => $aspect,
			'references'  => array(
				array(
					'kind'  => 'branding',
					'id'    => $branding['brandingId'],
					'label' => $title,
				),
			),
		);
		$video_model = ! empty( $args['video_model'] ) ? (string) $args['video_model'] : (string) $settings['video_model'];
		if ( '' !== $video_model ) {
			$body['videoModel'] = $video_model;
		}

		$result = $api->quick_video( $body );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( empty( $result['pipelineId'] ) ) {
			return new WP_Error( 'capturable_no_pipeline', __( 'Capturable accepted the request but returned no pipeline id.', 'capturable-video' ) );
		}

		$video = array(
			'pipelineId'   => (string) $result['pipelineId'],
			'projectId'    => isset( $result['projectId'] ) ? (string) $result['projectId'] : '',
			'status'       => 'running',
			'prompt'       => $prompt,
			'aspectRatio'  => $aspect,
			'videoModel'   => $video_model,
			'attachmentId' => 0,
			'videoJobIds'  => array(),
			'error'        => '',
			'createdAt'    => time(),
		);
		update_post_meta( $product_id, self::META_VIDEO, $video );

		self::mark_pending( $product_id );

		return $video;
	}

	// ── Polling / finalization ───────────────────────────────────────────────

	/**
	 * Poll all pending work for a product. Called by cron and "Refresh".
	 *
	 * @param int $product_id Product id.
	 * @return bool Whether anything is still pending.
	 */
	public static function poll_product( $product_id ) {
		$api     = new Capturable_API();
		$pending = false;

		if ( ! $api->is_configured() ) {
			return false;
		}

		$pending = self::poll_photo_jobs( $product_id, $api ) || $pending;
		$pending = self::poll_video( $product_id, $api ) || $pending;

		if ( ! $pending ) {
			self::unmark_pending( $product_id );
		}

		return $pending;
	}

	/**
	 * Poll pending photo jobs; sideload completed outputs into the gallery.
	 *
	 * @param int            $product_id Product id.
	 * @param Capturable_API $api        API client.
	 * @return bool Whether photo jobs are still pending.
	 */
	private static function poll_photo_jobs( $product_id, Capturable_API $api ) {
		$rows = get_post_meta( $product_id, self::META_PHOTO_JOBS, true );
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return false;
		}

		$pending = false;
		$changed = false;

		foreach ( $rows as $i => $row ) {
			if ( empty( $row['jobId'] ) || self::is_terminal_job_status( isset( $row['status'] ) ? $row['status'] : '' ) ) {
				continue;
			}
			$result = $api->get_job( $row['jobId'] );
			if ( is_wp_error( $result ) || empty( $result['job'] ) ) {
				$pending = true; // transient — retry next tick
				continue;
			}
			$job    = $result['job'];
			$status = isset( $job['status'] ) ? (string) $job['status'] : 'pending';

			if ( 'completed' === $status && ! empty( $job['output']['downloadUrl'] ) ) {
				$attachment_id = self::sideload_media(
					(string) $job['output']['downloadUrl'],
					$product_id,
					sanitize_file_name( get_the_title( $product_id ) . '-capturable-photo-' . $row['jobId'] . '.png' ),
					sprintf(
						/* translators: %s: product title */
						__( 'AI product photo for %s (Capturable)', 'capturable-video' ),
						get_the_title( $product_id )
					)
				);
				if ( is_wp_error( $attachment_id ) ) {
					$rows[ $i ]['status'] = 'failed';
					$rows[ $i ]['error']  = $attachment_id->get_error_message();
				} else {
					$rows[ $i ]['status']       = 'completed';
					$rows[ $i ]['attachmentId'] = (int) $attachment_id;
					self::append_to_gallery( $product_id, (int) $attachment_id );
				}
				$changed = true;
			} elseif ( self::is_terminal_job_status( $status ) ) {
				$rows[ $i ]['status'] = $status;
				$rows[ $i ]['error']  = ! empty( $job['errorCode'] ) ? (string) $job['errorCode'] : __( 'Generation failed.', 'capturable-video' );
				$changed              = true;
			} else {
				$pending = true;
			}
		}

		if ( $changed ) {
			update_post_meta( $product_id, self::META_PHOTO_JOBS, $rows );
		}

		return $pending;
	}

	/**
	 * Poll the product's video pipeline; sideload the finished clip.
	 *
	 * @param int            $product_id Product id.
	 * @param Capturable_API $api        API client.
	 * @return bool Whether the video is still pending.
	 */
	private static function poll_video( $product_id, Capturable_API $api ) {
		$video = get_post_meta( $product_id, self::META_VIDEO, true );
		if ( ! is_array( $video ) || empty( $video['pipelineId'] ) ) {
			return false;
		}
		if ( self::is_terminal_pipeline_status( isset( $video['status'] ) ? $video['status'] : '' ) && ! empty( $video['attachmentId'] ) ) {
			return false;
		}
		if ( in_array( isset( $video['status'] ) ? $video['status'] : '', array( 'failed', 'cancelled' ), true ) ) {
			return false;
		}

		$result = $api->get_pipeline( $video['pipelineId'] );
		if ( is_wp_error( $result ) ) {
			return true; // transient — retry next tick
		}

		$status          = isset( $result['status'] ) ? (string) $result['status'] : 'running';
		$video['status'] = $status;

		if ( 'completed' === $status ) {
			$job_ids              = self::extract_video_job_ids( $result );
			$video['videoJobIds'] = $job_ids;

			$attachment_id = 0;
			foreach ( $job_ids as $job_id ) {
				$job_result = $api->get_job( $job_id );
				if ( is_wp_error( $job_result ) || empty( $job_result['job']['output']['downloadUrl'] ) ) {
					continue;
				}
				$sideloaded = self::sideload_media(
					(string) $job_result['job']['output']['downloadUrl'],
					$product_id,
					sanitize_file_name( get_the_title( $product_id ) . '-capturable-video-' . $job_id . '.mp4' ),
					sprintf(
						/* translators: %s: product title */
						__( 'AI product video for %s (Capturable)', 'capturable-video' ),
						get_the_title( $product_id )
					)
				);
				if ( ! is_wp_error( $sideloaded ) ) {
					$attachment_id = (int) $sideloaded;
					break; // First (hero) scene clip is the product video.
				}
			}

			if ( $attachment_id ) {
				$video['attachmentId'] = $attachment_id;
			} else {
				$video['status'] = 'failed';
				$video['error']  = __( 'The render finished but the video file could not be downloaded.', 'capturable-video' );
			}
			update_post_meta( $product_id, self::META_VIDEO, $video );
			return false;
		}

		if ( in_array( $status, array( 'failed', 'cancelled' ), true ) ) {
			$error          = self::extract_pipeline_error( $result );
			$video['error'] = '' !== $error ? $error : __( 'The video render failed.', 'capturable-video' );
			update_post_meta( $product_id, self::META_VIDEO, $video );
			return false;
		}

		update_post_meta( $product_id, self::META_VIDEO, $video );
		return true;
	}

	/**
	 * Download a signed Capturable output URL into the media library.
	 *
	 * @param string $url        Signed download URL.
	 * @param int    $product_id Parent product.
	 * @param string $filename   Target filename.
	 * @param string $title      Attachment title/alt.
	 * @return int|WP_Error Attachment id.
	 */
	private static function sideload_media( $url, $product_id, $filename, $title ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 120 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $tmp,
		);

		$attachment_id = media_handle_sideload( $file_array, $product_id, $title );
		if ( is_wp_error( $attachment_id ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return $attachment_id;
		}

		update_post_meta( (int) $attachment_id, '_capturable_generated', 1 );
		if ( false !== strpos( $filename, '.png' ) || false !== strpos( $filename, '.jpg' ) ) {
			update_post_meta( (int) $attachment_id, '_wp_attachment_image_alt', $title );
		}

		return (int) $attachment_id;
	}

	/**
	 * Append an image attachment to the WooCommerce product gallery.
	 *
	 * @param int $product_id    Product id.
	 * @param int $attachment_id Image attachment id.
	 */
	private static function append_to_gallery( $product_id, $attachment_id ) {
		$gallery = (string) get_post_meta( $product_id, '_product_image_gallery', true );
		$ids     = array_filter( array_map( 'absint', '' === $gallery ? array() : explode( ',', $gallery ) ) );
		if ( in_array( $attachment_id, $ids, true ) ) {
			return;
		}
		$ids[] = $attachment_id;
		update_post_meta( $product_id, '_product_image_gallery', implode( ',', $ids ) );
	}

	// ── Pending index ────────────────────────────────────────────────────────

	/**
	 * Track the product as having in-flight generations and ensure the poller runs.
	 *
	 * @param int $product_id Product id.
	 */
	public static function mark_pending( $product_id ) {
		$pending = get_option( self::OPTION_PENDING, array() );
		if ( ! is_array( $pending ) ) {
			$pending = array();
		}
		if ( ! in_array( (int) $product_id, $pending, true ) ) {
			$pending[] = (int) $product_id;
			update_option( self::OPTION_PENDING, $pending, false );
		}
		Capturable_Cron::ensure_scheduled();
	}

	/**
	 * Remove the product from the pending index.
	 *
	 * @param int $product_id Product id.
	 */
	public static function unmark_pending( $product_id ) {
		$pending = get_option( self::OPTION_PENDING, array() );
		if ( ! is_array( $pending ) ) {
			return;
		}
		$filtered = array_values( array_diff( array_map( 'intval', $pending ), array( (int) $product_id ) ) );
		update_option( self::OPTION_PENDING, $filtered, false );
	}

	/**
	 * @return int[] Pending product ids.
	 */
	public static function get_pending_products() {
		$pending = get_option( self::OPTION_PENDING, array() );
		return is_array( $pending ) ? array_map( 'intval', $pending ) : array();
	}
}
