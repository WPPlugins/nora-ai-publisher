<?php
/**
 * wp-admin settings screen for Nora AI Publisher: niches/keywords/tone, usage,
 * recent posts, a "Generate Now" trigger, and connection status/retry.
 *
 * Deliberately thin. The daily automated publishing runs entirely
 * server-side (the backend's own cron calls the WordPress REST API
 * directly). This page only reads/writes settings and fires manual actions.
 *
 * @package Nora_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Norap_Admin_Page {

	const AVAILABLE_NICHES = array(
		'reiki', 'spirituality', 'psychotherapy', 'wellness', 'lightlanguage',
		'meditation', 'yoga', 'nutrition', 'fitness', 'mentalhealth', 'selfhelp', 'astrology',
	);

	const AVAILABLE_TONES = array(
		'casual', 'professional', 'spiritual', 'clinical', 'poetic', 'friendly', 'academic', 'inspirational',
	);

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_norap_save_settings', array( $this, 'ajax_save_settings' ) );
		add_action( 'wp_ajax_norap_generate_now', array( $this, 'ajax_generate_now' ) );
		add_action( 'wp_ajax_norap_retry_registration', array( $this, 'ajax_retry_registration' ) );
		add_action( 'wp_ajax_norap_create_checkout', array( $this, 'ajax_create_checkout' ) );
	}

	const PAID_PLANS = array(
		'starter' => array( 'label' => 'Starter', 'monthly' => 9.99, 'annual' => 59.90, 'posts' => 8, 'languages' => 2 ),
		'growth'  => array( 'label' => 'Growth', 'monthly' => 16.99, 'annual' => 99.90, 'posts' => 16, 'languages' => 3 ),
		'pro'     => array( 'label' => 'Pro', 'monthly' => 39.99, 'annual' => 239.90, 'posts' => 60, 'languages' => 10 ),
	);

	public function register_menu() {
		add_menu_page(
			__( 'Nora AI Publisher', 'nora-ai-publisher' ),
			__( 'Nora AI Publisher', 'nora-ai-publisher' ),
			'manage_options',
			'nora-ai-publisher',
			array( $this, 'render_page' ),
			'dashicons-admin-post',
			65
		);
	}

	public function enqueue_assets( $hook ) {
		if ( 'toplevel_page_nora-ai-publisher' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'norap-admin', plugins_url( '../assets/admin.css', __FILE__ ), array(), NORAP_VERSION );
		wp_enqueue_script( 'norap-admin', plugins_url( '../assets/admin.js', __FILE__ ), array( 'jquery' ), NORAP_VERSION, true );
		wp_localize_script(
			'norap-admin',
			'norapAdmin',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'norap_admin_nonce' ),
				'tenantId' => get_option( 'norap_tenant_id' ),
			)
		);
	}

	/**
	 * Renders the settings screen. Pulls fresh state from the backend on
	 * every page load (no local caching). This page is opened rarely
	 * enough that an extra API round-trip is not worth adding cache
	 * invalidation complexity for.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tenant_id           = get_option( 'norap_tenant_id' );
		$registration_error  = get_option( 'norap_registration_error' );

		echo '<div class="wrap norap-wrap">';
		echo '<h1>' . esc_html__( 'Nora AI Publisher', 'nora-ai-publisher' ) . '</h1>';

		if ( $registration_error ) {
			echo '<div class="notice notice-error"><p>';
			printf(
				/* translators: %s: error message from the registration attempt */
				esc_html__( 'Nora AI Publisher could not connect to its backend: %s', 'nora-ai-publisher' ),
				esc_html( $registration_error )
			);
			echo '</p><p><button type="button" class="button" id="norap-retry-registration">' . esc_html__( 'Retry Connection', 'nora-ai-publisher' ) . '</button></p></div>';
			echo '<div id="norap-retry-result"></div>';
			echo '</div>';
			return;
		}

		if ( ! $tenant_id ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Nora AI Publisher has not registered this site yet. Try deactivating and reactivating the plugin.', 'nora-ai-publisher' ) . '</p></div>';
			echo '</div>';
			return;
		}

		$data = Norap_Api_Client::get_settings( $tenant_id );

		if ( is_wp_error( $data ) || empty( $data['settings'] ) ) {
			$message = is_wp_error( $data ) ? $data->get_error_message() : __( 'Unexpected response from the Nora AI Publisher backend.', 'nora-ai-publisher' );
			echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
			echo '</div>';
			return;
		}

		$settings    = $data['settings'];
		$usage       = isset( $data['usage'] ) ? $data['usage'] : array();
		$plan_limits = isset( $data['planLimits'] ) ? $data['planLimits'] : array();
		$plan        = isset( $data['tenant']['plan'] ) ? $data['tenant']['plan'] : 'free';
		$recent      = isset( $data['recentPosts'] ) ? $data['recentPosts'] : array();

		$selected_niches   = isset( $settings['niches'] ) ? (array) $settings['niches'] : array();
		$selected_tone     = isset( $settings['tone'] ) ? $settings['tone'] : 'casual';
		$custom_keywords   = isset( $settings['customKeywords'] ) ? implode( ', ', (array) $settings['customKeywords'] ) : '';
		$include_images    = ! empty( $settings['includeImages'] );

		?>
		<div class="norap-status-card">
			<p>
				<strong><?php esc_html_e( 'Plan:', 'nora-ai-publisher' ); ?></strong> <?php echo esc_html( ucfirst( $plan ) ); ?>
				&nbsp;·&nbsp;
				<strong><?php esc_html_e( 'Posts this month:', 'nora-ai-publisher' ); ?></strong>
				<?php echo esc_html( ( $usage['postsGenerated'] ?? 0 ) . ' / ' . ( $usage['postsLimit'] ?? 'unlimited' ) ); ?>
			</p>
			<button type="button" class="button button-primary" id="norap-generate-now" data-nonce="<?php echo esc_attr( wp_create_nonce( 'norap_admin_nonce' ) ); ?>">
				<?php esc_html_e( 'Generate Now', 'nora-ai-publisher' ); ?>
			</button>
			<span id="norap-generate-status"></span>
			<p class="description"><?php esc_html_e( 'Manually run the pipeline once, instead of waiting for the next scheduled run. This can take up to 2 minutes.', 'nora-ai-publisher' ); ?></p>
		</div>

		<h2><?php esc_html_e( 'Upgrade Your Plan', 'nora-ai-publisher' ); ?></h2>
		<p class="description"><?php esc_html_e( 'More posts per month, more languages, and automatic scheduled publishing.', 'nora-ai-publisher' ); ?></p>
		<div class="norap-plans-grid">
			<?php foreach ( self::PAID_PLANS as $plan_key => $plan_info ) : ?>
				<div class="norap-plan-card<?php echo ( $plan === $plan_key ) ? ' norap-plan-current' : ''; ?>">
					<h3><?php echo esc_html( $plan_info['label'] ); ?></h3>
					<p class="norap-plan-price">$<?php echo esc_html( number_format( $plan_info['monthly'], 2 ) ); ?><span>/mo</span></p>
					<ul>
						<li><?php echo esc_html( sprintf( /* translators: %d: number of posts per month */ __( '%d posts/month', 'nora-ai-publisher' ), $plan_info['posts'] ) ); ?></li>
						<li><?php echo esc_html( sprintf( /* translators: %d: number of languages */ __( '%d languages', 'nora-ai-publisher' ), $plan_info['languages'] ) ); ?></li>
						<li><?php esc_html_e( 'AI cover images', 'nora-ai-publisher' ); ?></li>
						<li><?php esc_html_e( 'Automatic scheduling', 'nora-ai-publisher' ); ?></li>
					</ul>
					<?php if ( $plan === $plan_key ) : ?>
						<button type="button" class="button" disabled><?php esc_html_e( 'Current Plan', 'nora-ai-publisher' ); ?></button>
					<?php else : ?>
						<button type="button" class="button button-primary norap-upgrade-btn" data-plan="<?php echo esc_attr( $plan_key ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'norap_admin_nonce' ) ); ?>">
							<?php echo esc_html( sprintf( /* translators: %s: plan name */ __( 'Upgrade to %s', 'nora-ai-publisher' ), $plan_info['label'] ) ); ?>
						</button>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<span id="norap-upgrade-status"></span>

		<form id="norap-settings-form">
			<h2><?php esc_html_e( 'Niches', 'nora-ai-publisher' ); ?></h2>
			<p class="description">
				<?php
				printf(
					/* translators: %d: max number of niches allowed on the current plan */
					esc_html__( 'Your plan allows up to %d niche(s).', 'nora-ai-publisher' ),
					intval( $plan_limits['niches'] ?? 1 )
				);
				?>
			</p>
			<div class="norap-checkbox-grid">
				<?php foreach ( self::AVAILABLE_NICHES as $niche ) : ?>
					<label>
						<input type="checkbox" name="niches[]" value="<?php echo esc_attr( $niche ); ?>"
							<?php checked( in_array( $niche, $selected_niches, true ) ); ?> />
						<?php echo esc_html( ucfirst( $niche ) ); ?>
					</label>
				<?php endforeach; ?>
			</div>

			<h2><?php esc_html_e( 'Tone', 'nora-ai-publisher' ); ?></h2>
			<select name="tone">
				<?php foreach ( self::AVAILABLE_TONES as $tone ) : ?>
					<option value="<?php echo esc_attr( $tone ); ?>" <?php selected( $selected_tone, $tone ); ?>>
						<?php echo esc_html( ucfirst( $tone ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>

			<h2><?php esc_html_e( 'Custom Keywords', 'nora-ai-publisher' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Comma-separated. A random sample is used per article for variety.', 'nora-ai-publisher' ); ?></p>
			<textarea name="customKeywords" rows="3" class="large-text"><?php echo esc_textarea( $custom_keywords ); ?></textarea>

			<h2><?php esc_html_e( 'Images', 'nora-ai-publisher' ); ?></h2>
			<label>
				<input type="checkbox" name="includeImages" value="1" <?php checked( $include_images ); ?> />
				<?php esc_html_e( 'Include a cover image with each article', 'nora-ai-publisher' ); ?>
			</label>

			<p class="submit">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'nora-ai-publisher' ); ?></button>
				<span id="norap-save-status"></span>
			</p>
		</form>

		<h2><?php esc_html_e( 'Recent Posts', 'nora-ai-publisher' ); ?></h2>
		<?php if ( empty( $recent ) ) : ?>
			<p><?php esc_html_e( 'No posts yet.', 'nora-ai-publisher' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Title', 'nora-ai-publisher' ); ?></th>
						<th><?php esc_html_e( 'Status', 'nora-ai-publisher' ); ?></th>
						<th><?php esc_html_e( 'Created', 'nora-ai-publisher' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $recent as $post ) : ?>
						<tr>
							<td><?php echo esc_html( $post['title'] ?? '' ); ?></td>
							<td><?php echo esc_html( $post['status'] ?? '' ); ?></td>
							<td><?php echo esc_html( $post['createdAt'] ?? '' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		</div>
		<?php
	}

	/**
	 * AJAX: save the settings form.
	 */
	public function ajax_save_settings() {
		check_ajax_referer( 'norap_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'nora-ai-publisher' ) ), 403 );
		}

		$tenant_id = get_option( 'norap_tenant_id' );
		if ( ! $tenant_id ) {
			wp_send_json_error( array( 'message' => __( 'This site is not registered yet.', 'nora-ai-publisher' ) ), 400 );
		}

		$niches = isset( $_POST['niches'] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST['niches'] ) ) : array();
		$tone   = isset( $_POST['tone'] ) ? sanitize_text_field( wp_unslash( $_POST['tone'] ) ) : 'casual';

		$keywords_raw = isset( $_POST['customKeywords'] ) ? sanitize_textarea_field( wp_unslash( $_POST['customKeywords'] ) ) : '';
		$keywords     = array_filter( array_map( 'trim', explode( ',', $keywords_raw ) ) );

		$include_images = ! empty( $_POST['includeImages'] );

		$payload = array(
			'niches'         => array_values( $niches ),
			'tone'           => $tone,
			'customKeywords' => array_values( $keywords ),
			'includeImages'  => $include_images,
		);

		$result = Norap_Api_Client::update_settings( $tenant_id, $payload );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		if ( empty( $result['success'] ) ) {
			wp_send_json_error( array( 'message' => $result['error'] ?? __( 'Save failed.', 'nora-ai-publisher' ) ) );
		}

		wp_send_json_success(
			array(
				'message' => __( 'Settings saved.', 'nora-ai-publisher' ),
				'notes'   => $result['notes'] ?? array(),
			)
		);
	}

	/**
	 * AJAX: manual "Generate Now" trigger. Raises this request's own
	 * execution-time limit. The backend call can take 60-120+ seconds.
	 * Some hosts hard-cap execution time at the webserver/proxy level
	 * regardless of this call, in which case the browser may see a timeout
	 * even though the pipeline keeps running and completes server-side.
	 */
	public function ajax_generate_now() {
		check_ajax_referer( 'norap_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'nora-ai-publisher' ) ), 403 );
		}

		$tenant_id = get_option( 'norap_tenant_id' );
		if ( ! $tenant_id ) {
			wp_send_json_error( array( 'message' => __( 'This site is not registered yet.', 'nora-ai-publisher' ) ), 400 );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			// Best-effort only. Some hosts disable this entirely, in which
			// case the call is a silent no-op and the host's own execution
			// limit applies. Needed because a real generation run can take
			// 60-120+ seconds (topic discovery, article writing, translation,
			// image generation), well past PHP's common 30s default.
			@set_time_limit( 150 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
		}

		$result = Norap_Api_Client::generate_now( $tenant_id );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		if ( empty( $result['success'] ) ) {
			$reason = $result['reason'] ?? ( $result['error'] ?? __( 'Generation did not complete.', 'nora-ai-publisher' ) );
			wp_send_json_error( array( 'message' => $reason ) );
		}

		wp_send_json_success(
			array(
				'message' => __( 'Post generated and published.', 'nora-ai-publisher' ),
				'topic'   => $result['topic'] ?? '',
			)
		);
	}

	/**
	 * AJAX: retry registration after a failed activation attempt.
	 */
	public function ajax_retry_registration() {
		check_ajax_referer( 'norap_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'nora-ai-publisher' ) ), 403 );
		}

		norap_retry_registration();

		$error = get_option( 'norap_registration_error' );
		if ( $error ) {
			wp_send_json_error( array( 'message' => $error ) );
		}

		wp_send_json_success( array( 'message' => __( 'Connected successfully.', 'nora-ai-publisher' ) ) );
	}

	/**
	 * AJAX: create a Stripe Checkout Session for an upgrade and return its URL.
	 */
	public function ajax_create_checkout() {
		check_ajax_referer( 'norap_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'nora-ai-publisher' ) ), 403 );
		}

		$tenant_id = get_option( 'norap_tenant_id' );
		if ( ! $tenant_id ) {
			wp_send_json_error( array( 'message' => __( 'This site is not registered yet.', 'nora-ai-publisher' ) ), 400 );
		}

		$plan = isset( $_POST['plan'] ) ? sanitize_text_field( wp_unslash( $_POST['plan'] ) ) : '';
		if ( ! array_key_exists( $plan, self::PAID_PLANS ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown plan.', 'nora-ai-publisher' ) ), 400 );
		}

		$result = Norap_Api_Client::create_checkout( $tenant_id, $plan, 'monthly' );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		if ( empty( $result['success'] ) || empty( $result['url'] ) ) {
			wp_send_json_error( array( 'message' => $result['error'] ?? __( 'Could not start checkout.', 'nora-ai-publisher' ) ) );
		}

		wp_send_json_success( array( 'url' => $result['url'] ) );
	}
}
