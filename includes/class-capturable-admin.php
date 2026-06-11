<?php
/**
 * Admin UI: menu pages (dashboard + settings) and AJAX endpoints used by the
 * product meta box and settings screen. Every AJAX action verifies a nonce
 * and the `manage_woocommerce` capability.
 *
 * @package CapturableVideo
 */

defined( 'ABSPATH' ) || exit;

class Capturable_Admin {

	const NONCE_ACTION = 'capturable_admin';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		add_action( 'wp_ajax_capturable_test_connection', array( __CLASS__, 'ajax_test_connection' ) );
		add_action( 'wp_ajax_capturable_generate_photos', array( __CLASS__, 'ajax_generate_photos' ) );
		add_action( 'wp_ajax_capturable_generate_video', array( __CLASS__, 'ajax_generate_video' ) );
		add_action( 'wp_ajax_capturable_refresh_status', array( __CLASS__, 'ajax_refresh_status' ) );
	}

	public static function register_menu() {
		add_menu_page(
			__( 'Capturable', 'capturable-video' ),
			__( 'Capturable', 'capturable-video' ),
			'manage_woocommerce',
			'capturable',
			array( __CLASS__, 'render_dashboard' ),
			'dashicons-video-alt3',
			56
		);
		add_submenu_page(
			'capturable',
			__( 'Capturable Settings', 'capturable-video' ),
			__( 'Settings', 'capturable-video' ),
			'manage_woocommerce',
			'capturable-settings',
			array( __CLASS__, 'render_settings' )
		);
	}

	/**
	 * Enqueue admin assets on our pages and the product editor.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		$screen          = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_plugin_page  = in_array( $hook, array( 'toplevel_page_capturable', 'capturable_page_capturable-settings' ), true );
		$is_product_edit = in_array( $hook, array( 'post.php', 'post-new.php' ), true ) && $screen && 'product' === $screen->post_type;
		$is_product_list = 'edit.php' === $hook && $screen && 'product' === $screen->post_type;

		if ( ! $is_plugin_page && ! $is_product_edit && ! $is_product_list ) {
			return;
		}

		wp_enqueue_style(
			'capturable-admin',
			CAPTURABLE_VIDEO_PLUGIN_URL . 'admin/css/capturable-admin.css',
			array(),
			CAPTURABLE_VIDEO_VERSION
		);
		wp_enqueue_script(
			'capturable-admin',
			CAPTURABLE_VIDEO_PLUGIN_URL . 'admin/js/capturable-admin.js',
			array( 'jquery' ),
			CAPTURABLE_VIDEO_VERSION,
			true
		);
		wp_localize_script(
			'capturable-admin',
			'capturableAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'i18n'    => array(
					'working'   => __( 'Working…', 'capturable-video' ),
					'queued'    => __( 'Generation started. Results appear automatically when ready.', 'capturable-video' ),
					'error'     => __( 'Something went wrong.', 'capturable-video' ),
					'connected' => __( 'Connected', 'capturable-video' ),
				),
			)
		);
	}

	// ── Pages ────────────────────────────────────────────────────────────────

	public static function render_dashboard() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$api        = new Capturable_API();
		$configured = $api->is_configured();
		$models     = Capturable_Settings::get_cached_models();
		$pending    = Capturable_Jobs::get_pending_products();
		?>
		<div class="wrap capturable-wrap">
			<h1><?php esc_html_e( 'Capturable', 'capturable-video' ); ?></h1>
			<p><?php esc_html_e( 'Generate AI product placement photos and product videos for your WooCommerce catalog.', 'capturable-video' ); ?></p>

			<div class="capturable-card">
				<h2><?php esc_html_e( 'Account', 'capturable-video' ); ?></h2>
				<?php if ( ! $configured ) : ?>
					<p>
						<?php esc_html_e( 'Not connected.', 'capturable-video' ); ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=capturable-settings' ) ); ?>">
							<?php esc_html_e( 'Add your Capturable API key', 'capturable-video' ); ?>
						</a>
						—
						<a href="https://capturable.ai/settings/api-keys" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'create one at capturable.ai', 'capturable-video' ); ?>
						</a>
					</p>
					<p>
						<?php esc_html_e( 'New to Capturable? Create a free account on the Capturable Connect plan — it generates photos and videos with the flagship Capturable Gen 2 models. No subscription required; you only buy generation credits.', 'capturable-video' ); ?>
						<a class="button button-primary" href="https://capturable.ai/signup?plan=connect&utm_source=woocommerce-plugin&utm_medium=plugin&utm_campaign=onboarding" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Start free with Capturable Connect', 'capturable-video' ); ?>
						</a>
					</p>
				<?php else : ?>
					<p>
						<button type="button" class="button" id="capturable-test-connection">
							<?php esc_html_e( 'Test connection', 'capturable-video' ); ?>
						</button>
						<span id="capturable-connection-result" role="status"></span>
					</p>
					<?php if ( $models && ! empty( $models['planName'] ) ) : ?>
						<p>
							<?php
							printf(
								/* translators: %s: Capturable plan name */
								esc_html__( 'Plan: %s', 'capturable-video' ),
								esc_html( $models['planName'] )
							);
							?>
						</p>
						<?php if ( isset( $models['apiAccessMode'] ) && 'gen2_only' === $models['apiAccessMode'] ) : ?>
							<p class="description">
								<?php esc_html_e( 'Your plan generates with the flagship Capturable Gen 2 models (photos and videos render on Capturable GPUs).', 'capturable-video' ); ?>
								<a href="https://capturable.ai/billing?utm_source=woocommerce-plugin" target="_blank" rel="noopener noreferrer">
									<?php esc_html_e( 'Upgrade to Pro for partner models.', 'capturable-video' ); ?>
								</a>
							</p>
						<?php endif; ?>
					<?php endif; ?>
				<?php endif; ?>
			</div>

			<div class="capturable-card">
				<h2><?php esc_html_e( 'Activity', 'capturable-video' ); ?></h2>
				<?php if ( empty( $pending ) ) : ?>
					<p><?php esc_html_e( 'No generations in progress.', 'capturable-video' ); ?></p>
				<?php else : ?>
					<ul>
						<?php foreach ( $pending as $product_id ) : ?>
							<li>
								<a href="<?php echo esc_url( get_edit_post_link( $product_id ) ); ?>">
									<?php echo esc_html( get_the_title( $product_id ) ); ?>
								</a>
								— <?php esc_html_e( 'generation in progress', 'capturable-video' ); ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<p>
					<?php esc_html_e( 'Open any product to generate photos or a video from its editor.', 'capturable-video' ); ?>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>">
						<?php esc_html_e( 'Go to products', 'capturable-video' ); ?>
					</a>
				</p>
			</div>
		</div>
		<?php
	}

	public static function render_settings() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$api_key  = (string) get_option( Capturable_Settings::OPTION_API_KEY, '' );
		$api_base = (string) get_option( Capturable_Settings::OPTION_API_BASE, CAPTURABLE_VIDEO_DEFAULT_API_BASE );
		$settings = Capturable_Settings::get_settings();
		$models   = Capturable_Settings::get_cached_models();
		$masked   = '' === $api_key ? '' : str_repeat( '*', 12 ) . substr( $api_key, -4 );
		?>
		<div class="wrap capturable-wrap">
			<h1><?php esc_html_e( 'Capturable Settings', 'capturable-video' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'capturable_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<label for="capturable_api_key"><?php esc_html_e( 'API key', 'capturable-video' ); ?></label>
						</th>
						<td>
							<input type="password" id="capturable_api_key" name="<?php echo esc_attr( Capturable_Settings::OPTION_API_KEY ); ?>"
								value="<?php echo esc_attr( $masked ); ?>" class="regular-text" autocomplete="off" />
							<p class="description">
								<?php esc_html_e( 'Create an API key at capturable.ai → Settings → API Keys. Works with the free Capturable Connect plan (Capturable Gen 2 models) and every paid plan. Leave the masked value untouched to keep the saved key.', 'capturable-video' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="capturable_api_base"><?php esc_html_e( 'API base URL', 'capturable-video' ); ?></label>
						</th>
						<td>
							<input type="url" id="capturable_api_base" name="<?php echo esc_attr( Capturable_Settings::OPTION_API_BASE ); ?>"
								value="<?php echo esc_attr( $api_base ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Only change this for staging environments.', 'capturable-video' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="capturable_video_model"><?php esc_html_e( 'Default video model', 'capturable-video' ); ?></label>
						</th>
						<td>
							<select id="capturable_video_model" name="<?php echo esc_attr( Capturable_Settings::OPTION_DEFAULTS ); ?>[video_model]">
								<option value=""><?php esc_html_e( 'Capturable recommended', 'capturable-video' ); ?></option>
								<?php if ( $models && ! empty( $models['videoModels'] ) ) : ?>
									<?php foreach ( $models['videoModels'] as $model ) : ?>
										<option value="<?php echo esc_attr( $model['id'] ); ?>" <?php selected( $settings['video_model'], $model['id'] ); ?>>
											<?php echo esc_html( $model['displayName'] ); ?>
										</option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
							<p class="description"><?php esc_html_e( 'Run "Test connection" on the dashboard to refresh the model list.', 'capturable-video' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="capturable_aspect_ratio"><?php esc_html_e( 'Default aspect ratio', 'capturable-video' ); ?></label>
						</th>
						<td>
							<select id="capturable_aspect_ratio" name="<?php echo esc_attr( Capturable_Settings::OPTION_DEFAULTS ); ?>[aspect_ratio]">
								<?php foreach ( array( '9:16', '16:9', '1:1', '4:5' ) as $ratio ) : ?>
									<option value="<?php echo esc_attr( $ratio ); ?>" <?php selected( $settings['aspect_ratio'], $ratio ); ?>>
										<?php echo esc_html( $ratio ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="capturable_photo_count"><?php esc_html_e( 'Photos per generation', 'capturable-video' ); ?></label>
						</th>
						<td>
							<input type="number" min="1" max="4" id="capturable_photo_count"
								name="<?php echo esc_attr( Capturable_Settings::OPTION_DEFAULTS ); ?>[photo_count]"
								value="<?php echo esc_attr( $settings['photo_count'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="capturable_photo_prompt"><?php esc_html_e( 'Photo prompt template', 'capturable-video' ); ?></label>
						</th>
						<td>
							<textarea id="capturable_photo_prompt" rows="3" class="large-text"
								name="<?php echo esc_attr( Capturable_Settings::OPTION_DEFAULTS ); ?>[photo_prompt]"><?php echo esc_textarea( $settings['photo_prompt'] ); ?></textarea>
							<p class="description"><?php esc_html_e( 'Available tokens: {product_title}, {product_description}.', 'capturable-video' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row">
							<label for="capturable_video_prompt"><?php esc_html_e( 'Video prompt template', 'capturable-video' ); ?></label>
						</th>
						<td>
							<textarea id="capturable_video_prompt" rows="3" class="large-text"
								name="<?php echo esc_attr( Capturable_Settings::OPTION_DEFAULTS ); ?>[video_prompt]"><?php echo esc_textarea( $settings['video_prompt'] ); ?></textarea>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Storefront', 'capturable-video' ); ?></th>
						<td>
							<label for="capturable_auto_embed">
								<input type="checkbox" id="capturable_auto_embed"
									name="<?php echo esc_attr( Capturable_Settings::OPTION_DEFAULTS ); ?>[auto_embed]"
									value="1" <?php checked( $settings['auto_embed'] ); ?> />
								<?php esc_html_e( 'Automatically embed the generated video on the single product page.', 'capturable-video' ); ?>
							</label>
							<p class="description">
								<?php
								printf(
									/* translators: %s: shortcode example */
									esc_html__( 'You can also place the video anywhere with the shortcode %s.', 'capturable-video' ),
									'<code>[capturable_video product_id="123"]</code>'
								);
								?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	// ── AJAX ─────────────────────────────────────────────────────────────────

	/**
	 * Verify nonce + capability for AJAX handlers; dies with a JSON error otherwise.
	 */
	private static function check_ajax_access() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'capturable-video' ) ), 403 );
		}
	}

	public static function ajax_test_connection() {
		self::check_ajax_access();

		$api    = new Capturable_API();
		$result = $api->get_models();
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		Capturable_Settings::cache_models( $result );
		wp_send_json_success(
			array(
				'planName'      => isset( $result['planName'] ) ? $result['planName'] : '',
				'apiAccessMode' => isset( $result['apiAccessMode'] ) ? $result['apiAccessMode'] : '',
				'videoModels'   => isset( $result['videoModels'] ) ? count( (array) $result['videoModels'] ) : 0,
			)
		);
	}

	public static function ajax_generate_photos() {
		self::check_ajax_access();

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'capturable-video' ) ), 400 );
		}

		$args = array(
			'prompt'       => isset( $_POST['prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt'] ) ) : '',
			'count'        => isset( $_POST['count'] ) ? absint( $_POST['count'] ) : 0,
			'aspect_ratio' => isset( $_POST['aspect_ratio'] ) ? sanitize_text_field( wp_unslash( $_POST['aspect_ratio'] ) ) : '',
		);

		$result = Capturable_Jobs::start_photo_jobs( $product_id, array_filter( $args ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'jobs' => count( $result ) ) );
	}

	public static function ajax_generate_video() {
		self::check_ajax_access();

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'capturable-video' ) ), 400 );
		}

		$args = array(
			'prompt'       => isset( $_POST['prompt'] ) ? sanitize_textarea_field( wp_unslash( $_POST['prompt'] ) ) : '',
			'aspect_ratio' => isset( $_POST['aspect_ratio'] ) ? sanitize_text_field( wp_unslash( $_POST['aspect_ratio'] ) ) : '',
			'video_model'  => isset( $_POST['video_model'] ) ? sanitize_text_field( wp_unslash( $_POST['video_model'] ) ) : '',
		);

		$result = Capturable_Jobs::start_video_job( $product_id, array_filter( $args ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		wp_send_json_success( array( 'pipelineId' => $result['pipelineId'] ) );
	}

	public static function ajax_refresh_status() {
		self::check_ajax_access();

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $product_id || 'product' !== get_post_type( $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'capturable-video' ) ), 400 );
		}

		$pending = Capturable_Jobs::poll_product( $product_id );

		$video  = get_post_meta( $product_id, Capturable_Jobs::META_VIDEO, true );
		$photos = get_post_meta( $product_id, Capturable_Jobs::META_PHOTO_JOBS, true );

		wp_send_json_success(
			array(
				'pending' => (bool) $pending,
				'video'   => is_array( $video ) ? array(
					'status'       => isset( $video['status'] ) ? $video['status'] : '',
					'attachmentId' => isset( $video['attachmentId'] ) ? (int) $video['attachmentId'] : 0,
					'error'        => isset( $video['error'] ) ? $video['error'] : '',
				) : null,
				'photos'  => Capturable_Jobs::summarize_photo_jobs( $photos ),
			)
		);
	}
}
