<?php
/**
 * WooCommerce product integration: the "Capturable AI Media" meta box on the
 * product editor, a status column on the products list, and a bulk
 * "Generate video with Capturable" action.
 *
 * @package CapturableVideo
 */

defined( 'ABSPATH' ) || exit;

class Capturable_Products {

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_box' ) );
		add_filter( 'manage_edit-product_columns', array( __CLASS__, 'add_column' ) );
		add_action( 'manage_product_posts_custom_column', array( __CLASS__, 'render_column' ), 10, 2 );
		add_filter( 'bulk_actions-edit-product', array( __CLASS__, 'register_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-product', array( __CLASS__, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'bulk_action_notice' ) );
	}

	public static function register_meta_box() {
		add_meta_box(
			'capturable-media',
			__( 'Capturable AI Media', 'capturable-video' ),
			array( __CLASS__, 'render_meta_box' ),
			'product',
			'normal',
			'default'
		);
	}

	/**
	 * Render the product editor meta box.
	 *
	 * @param WP_Post $post Product post.
	 */
	public static function render_meta_box( $post ) {
		$api = new Capturable_API();
		if ( ! $api->is_configured() ) {
			printf(
				'<p>%s <a href="%s">%s</a></p>',
				esc_html__( 'Connect your Capturable account to generate AI media.', 'capturable-video' ),
				esc_url( admin_url( 'admin.php?page=capturable-settings' ) ),
				esc_html__( 'Open settings', 'capturable-video' )
			);
			return;
		}

		$settings = Capturable_Settings::get_settings();
		$title    = get_the_title( $post );
		$photos   = get_post_meta( $post->ID, Capturable_Jobs::META_PHOTO_JOBS, true );
		$video    = get_post_meta( $post->ID, Capturable_Jobs::META_VIDEO, true );
		$summary  = Capturable_Jobs::summarize_photo_jobs( $photos );

		$photo_prompt = Capturable_Settings::render_prompt( $settings['photo_prompt'], $title );
		$video_prompt = Capturable_Settings::render_prompt( $settings['video_prompt'], $title );
		?>
		<div class="capturable-metabox" data-product-id="<?php echo esc_attr( $post->ID ); ?>">
			<div class="capturable-metabox-section">
				<h4><?php esc_html_e( 'Product placement photos', 'capturable-video' ); ?></h4>
				<?php if ( $summary['total'] > 0 ) : ?>
					<p class="capturable-status">
						<?php
						printf(
							/* translators: 1: completed count, 2: pending count, 3: failed count */
							esc_html__( '%1$d completed · %2$d in progress · %3$d failed', 'capturable-video' ),
							(int) $summary['completed'],
							(int) $summary['pending'],
							(int) $summary['failed']
						);
						?>
					</p>
				<?php endif; ?>
				<p>
					<label class="screen-reader-text" for="capturable-photo-prompt"><?php esc_html_e( 'Photo prompt', 'capturable-video' ); ?></label>
					<textarea id="capturable-photo-prompt" class="widefat" rows="2"><?php echo esc_textarea( $photo_prompt ); ?></textarea>
				</p>
				<p>
					<label for="capturable-photo-count"><?php esc_html_e( 'Count', 'capturable-video' ); ?></label>
					<input type="number" id="capturable-photo-count" min="1" max="4" value="<?php echo esc_attr( $settings['photo_count'] ); ?>" />
					<button type="button" class="button button-primary" id="capturable-generate-photos">
						<?php esc_html_e( 'Generate photos', 'capturable-video' ); ?>
					</button>
				</p>
				<p class="description"><?php esc_html_e( 'Completed photos are added to the product gallery automatically.', 'capturable-video' ); ?></p>
			</div>

			<div class="capturable-metabox-section">
				<h4><?php esc_html_e( 'Product video', 'capturable-video' ); ?></h4>
				<?php if ( is_array( $video ) && ! empty( $video['pipelineId'] ) ) : ?>
					<?php if ( ! empty( $video['attachmentId'] ) ) : ?>
						<?php $video_url = wp_get_attachment_url( (int) $video['attachmentId'] ); ?>
						<?php if ( $video_url ) : ?>
							<video class="capturable-preview" controls muted preload="metadata" src="<?php echo esc_url( $video_url ); ?>"></video>
							<p>
								<code>[capturable_video product_id="<?php echo esc_attr( $post->ID ); ?>"]</code>
							</p>
						<?php endif; ?>
					<?php elseif ( ! Capturable_Jobs::is_terminal_pipeline_status( isset( $video['status'] ) ? $video['status'] : '' ) ) : ?>
						<p class="capturable-status">
							<span class="spinner is-active" style="float:none;margin:0 4px 0 0;"></span>
							<?php esc_html_e( 'Rendering… this can take several minutes. The video attaches automatically when ready.', 'capturable-video' ); ?>
						</p>
					<?php elseif ( ! empty( $video['error'] ) ) : ?>
						<p class="capturable-error"><?php echo esc_html( $video['error'] ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
				<p>
					<label class="screen-reader-text" for="capturable-video-prompt"><?php esc_html_e( 'Video prompt', 'capturable-video' ); ?></label>
					<textarea id="capturable-video-prompt" class="widefat" rows="2"><?php echo esc_textarea( $video_prompt ); ?></textarea>
				</p>
				<p>
					<label for="capturable-aspect-ratio"><?php esc_html_e( 'Aspect ratio', 'capturable-video' ); ?></label>
					<select id="capturable-aspect-ratio">
						<?php foreach ( array( '9:16', '16:9', '1:1', '4:5' ) as $ratio ) : ?>
							<option value="<?php echo esc_attr( $ratio ); ?>" <?php selected( $settings['aspect_ratio'], $ratio ); ?>>
								<?php echo esc_html( $ratio ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<button type="button" class="button button-primary" id="capturable-generate-video">
						<?php esc_html_e( 'Generate video', 'capturable-video' ); ?>
					</button>
					<button type="button" class="button" id="capturable-refresh-status">
						<?php esc_html_e( 'Refresh status', 'capturable-video' ); ?>
					</button>
				</p>
				<p class="description">
					<?php esc_html_e( 'Generation is billed to your Capturable account in USD. Costs depend on the chosen model and duration.', 'capturable-video' ); ?>
				</p>
			</div>
			<div id="capturable-metabox-message" role="status" aria-live="polite"></div>
		</div>
		<?php
	}

	// ── Products list column ─────────────────────────────────────────────────

	/**
	 * @param array $columns Product list columns.
	 * @return array
	 */
	public static function add_column( $columns ) {
		$columns['capturable'] = __( 'Capturable', 'capturable-video' );
		return $columns;
	}

	/**
	 * @param string $column  Column key.
	 * @param int    $post_id Product id.
	 */
	public static function render_column( $column, $post_id ) {
		if ( 'capturable' !== $column ) {
			return;
		}
		$video   = get_post_meta( $post_id, Capturable_Jobs::META_VIDEO, true );
		$photos  = get_post_meta( $post_id, Capturable_Jobs::META_PHOTO_JOBS, true );
		$summary = Capturable_Jobs::summarize_photo_jobs( $photos );
		$bits    = array();

		if ( is_array( $video ) && ! empty( $video['attachmentId'] ) ) {
			$bits[] = esc_html__( 'Video ✓', 'capturable-video' );
		} elseif ( is_array( $video ) && ! empty( $video['pipelineId'] ) && ! Capturable_Jobs::is_terminal_pipeline_status( isset( $video['status'] ) ? $video['status'] : '' ) ) {
			$bits[] = esc_html__( 'Video rendering…', 'capturable-video' );
		}
		if ( $summary['completed'] > 0 ) {
			/* translators: %d: number of generated photos */
			$bits[] = sprintf( esc_html__( '%d photos', 'capturable-video' ), (int) $summary['completed'] );
		}
		if ( $summary['pending'] > 0 ) {
			$bits[] = esc_html__( 'photos in progress…', 'capturable-video' );
		}

		echo empty( $bits ) ? '<span aria-hidden="true">—</span>' : wp_kses_post( implode( '<br />', $bits ) );
	}

	// ── Bulk action ──────────────────────────────────────────────────────────

	/**
	 * @param array $actions Bulk actions.
	 * @return array
	 */
	public static function register_bulk_actions( $actions ) {
		$actions['capturable_generate_video'] = __( 'Generate video with Capturable', 'capturable-video' );
		return $actions;
	}

	/**
	 * @param string $redirect_to Redirect URL.
	 * @param string $action      Bulk action key.
	 * @param int[]  $post_ids    Selected products.
	 * @return string
	 */
	public static function handle_bulk_actions( $redirect_to, $action, $post_ids ) {
		if ( 'capturable_generate_video' !== $action || ! current_user_can( 'manage_woocommerce' ) ) {
			return $redirect_to;
		}

		$started = 0;
		$failed  = 0;
		foreach ( $post_ids as $post_id ) {
			$result = Capturable_Jobs::start_video_job( (int) $post_id );
			if ( is_wp_error( $result ) ) {
				++$failed;
			} else {
				++$started;
			}
		}

		return add_query_arg(
			array(
				'capturable_started' => $started,
				'capturable_failed'  => $failed,
			),
			$redirect_to
		);
	}

	public static function bulk_action_notice() {
		if ( ! isset( $_GET['capturable_started'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$started = absint( $_GET['capturable_started'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$failed  = isset( $_GET['capturable_failed'] ) ? absint( $_GET['capturable_failed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		printf(
			'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
			$failed > 0 ? 'warning' : 'success',
			esc_html(
				sprintf(
					/* translators: 1: started count, 2: failed count */
					__( 'Capturable: %1$d video generation(s) started, %2$d failed.', 'capturable-video' ),
					$started,
					$failed
				)
			)
		);
	}
}
