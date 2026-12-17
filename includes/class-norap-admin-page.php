<?php
/**
 * wp-admin settings screen for Nora AI Publisher: subjects, language, tone,
 * keywords, publishing mode, schedule, usage, recent posts, a "Generate Now"
 * trigger, and connection status/retry.
 *
 * Deliberately thin. The automated publishing runs entirely server-side (the
 * backend's own cron calls the WordPress REST API directly). This page only
 * reads/writes settings and fires manual actions.
 *
 * @package Nora_AI_Publisher
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Norap_Admin_Page {

	const AVAILABLE_TONES = array(
		'casual', 'professional', 'spiritual', 'clinical', 'poetic', 'friendly', 'academic', 'inspirational',
	);

	/**
	 * Languages the backend can publish in, shown under their own names.
	 */
	const AVAILABLE_LANGUAGES = array(
		'en' => 'English',
		'fr' => 'Français',
		'es' => 'Español',
		'de' => 'Deutsch',
		'pt' => 'Português',
		'it' => 'Italiano',
		'nl' => 'Nederlands',
		'pl' => 'Polski',
		'tr' => 'Türkçe',
		'ru' => 'Русский',
		'ja' => '日本語',
		'he' => 'עברית',
		'zh' => '中文（简体）',
		'zh-tw' => '中文（繁體）',
		'ar' => 'العربية',
		'hi' => 'हिन्दी',
		'id' => 'Bahasa Indonesia',
		'vi' => 'Tiếng Việt',
		'ko' => '한국어',
		'fa' => 'فارسی',
		'th' => 'ไทย',
		'uk' => 'Українська',
		'bn' => 'বাংলা',
		'ur' => 'اردو',
		'ms' => 'Bahasa Melayu',
		'tl' => 'Filipino',
		'sw' => 'Kiswahili',
		'cs' => 'Čeština',
		'sv' => 'Svenska',
		'da' => 'Dansk',
		'no' => 'Norsk',
		'fi' => 'Suomi',
		'el' => 'Ελληνικά',
		'ro' => 'Română',
		'hu' => 'Magyar',
		'bg' => 'Български',
		'hr' => 'Hrvatski',
		'sr' => 'Српски',
		'sk' => 'Slovenčina',
		'ca' => 'Català',
	);

	const DAY_KEYS = array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' );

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
	 * Suggests Polylang when the site can publish in several languages but
	 * has no multilingual plugin. Hidden until a second language is ticked
	 * (see admin.js). Empty when it does not apply.
	 *
	 * @param int $max_languages Languages allowed on the current plan.
	 * @return string HTML.
	 */
	private function multilingual_tip( $max_languages ) {
		if ( $max_languages < 2 || function_exists( 'pll_languages_list' ) || defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return '';
		}

		$link = '';
		if ( current_user_can( 'install_plugins' ) ) {
			if ( file_exists( WP_PLUGIN_DIR . '/polylang/polylang.php' ) ) {
				$url   = wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=polylang/polylang.php' ), 'activate-plugin_polylang/polylang.php' );
				$label = __( 'Activate Polylang', 'nora-ai-publisher' );
			} else {
				$url   = wp_nonce_url( self_admin_url( 'update.php?action=install-plugin&plugin=polylang' ), 'install-plugin_polylang' );
				$label = __( 'Install Polylang', 'nora-ai-publisher' );
			}
			$link = ' <a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
		}

		return '<div class="notice notice-info inline" id="norap-multilingual-tip" style="display:none"><p>'
			. '<strong>' . esc_html__( 'Publishing in several languages?', 'nora-ai-publisher' ) . '</strong> '
			. esc_html__( 'Install the free Polylang plugin so each language gets its own blog and visitors can switch between translations. After installing, add your languages under Languages in the menu. Your next articles are then sorted and linked automatically.', 'nora-ai-publisher' )
			. $link . '</p></div>';
	}

	/**
	 * Day names for the schedule checkboxes, keyed like the backend's day keys.
	 */
	private static function day_labels() {
		return array(
			'mon' => __( 'Monday', 'nora-ai-publisher' ),
			'tue' => __( 'Tuesday', 'nora-ai-publisher' ),
			'wed' => __( 'Wednesday', 'nora-ai-publisher' ),
			'thu' => __( 'Thursday', 'nora-ai-publisher' ),
			'fri' => __( 'Friday', 'nora-ai-publisher' ),
			'sat' => __( 'Saturday', 'nora-ai-publisher' ),
			'sun' => __( 'Sunday', 'nora-ai-publisher' ),
		);
	}

	/**
	 * This site's current offset from UTC, in whole hours. The backend's
	 * scheduler runs hourly, so a half-hour timezone is rounded.
	 */
	private static function utc_offset_hours() {
		$offset = wp_timezone()->getOffset( new DateTime( 'now', new DateTimeZone( 'UTC' ) ) );
		return (int) round( $offset / HOUR_IN_SECONDS );
	}

	/**
	 * Move an hour and its weekdays by a number of hours, carrying the days
	 * over midnight. The backend stores the schedule in UTC; the site owner
	 * picks it in the site's own timezone.
	 *
	 * @param int   $hour  Hour of the day, 0-23.
	 * @param array $days  Day keys.
	 * @param int   $delta Hours to add (negative to subtract).
	 * @return array { hour, days }
	 */
	private static function shift_schedule( $hour, $days, $delta ) {
		$raw       = (int) $hour + (int) $delta;
		$day_shift = (int) floor( $raw / 24 );
		$shifted   = array();
		foreach ( self::DAY_KEYS as $index => $key ) {
			if ( in_array( $key, $days, true ) ) {
				$shifted[] = self::DAY_KEYS[ ( ( $index + $day_shift ) % 7 + 7 ) % 7 ];
			}
		}
		return array(
			'hour' => ( $raw % 24 + 24 ) % 24,
			'days' => array_values( array_intersect( self::DAY_KEYS, $shifted ) ),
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
			echo '</p><p>' . esc_html__( 'The plugin needs a WordPress site that is reachable on the internet. It cannot connect from a local test site or from WordPress Playground.', 'nora-ai-publisher' ) . '</p>';
			echo '<p><button type="button" class="button" id="norap-retry-registration">' . esc_html__( 'Retry Connection', 'nora-ai-publisher' ) . '</button></p></div>';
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

		$subjects = array();
		foreach ( isset( $settings['niches'] ) ? (array) $settings['niches'] : array() as $subject ) {
			$subjects[] = preg_replace( '/^custom:/', '', (string) $subject );
		}
		$selected_tone   = isset( $settings['tone'] ) ? $settings['tone'] : 'casual';
		$custom_keywords = isset( $settings['customKeywords'] ) ? implode( ', ', (array) $settings['customKeywords'] ) : '';
		$include_images  = ! empty( $settings['includeImages'] );

		$languages       = ! empty( $settings['languages'] ) ? array_values( (array) $settings['languages'] ) : array( 'en' );
		$main_language   = $languages[0];
		$extra_languages = array_slice( $languages, 1 );
		$max_languages   = max( 1, intval( $plan_limits['languages'] ?? 1 ) );

		$publish_mode = ( isset( $settings['publishMode'] ) && 'draft' === $settings['publishMode'] ) ? 'draft' : 'publish';

		$can_schedule    = ! empty( $plan_limits['auto_publish'] );
		if ( ! $can_schedule ) {
			$publish_mode = 'draft'; // Publishing straight away is a paid feature.
		}
		$stored_schedule = isset( $settings['schedule'] ) ? $settings['schedule'] : '2_month';
		$schedule_mode   = '2_month';
		if ( 'daily' === $stored_schedule ) {
			$schedule_mode = 'daily';
		} elseif ( in_array( $stored_schedule, array( '2x_week', '4x_week' ), true ) ) {
			$schedule_mode = 'days';
		}
		$local = self::shift_schedule(
			isset( $settings['scheduledHour'] ) ? intval( $settings['scheduledHour'] ) : 9,
			isset( $settings['scheduledDays'] ) ? (array) $settings['scheduledDays'] : array(),
			self::utc_offset_hours()
		);

		// Nothing saved yet: offer the site's own tagline as a starting point.
		// It is only a suggestion in the box, and takes effect when saved.
		$subject_value = implode( ', ', $subjects );
		if ( empty( $subjects ) ) {
			$tagline = trim( get_bloginfo( 'description' ) );
			if ( '' !== $tagline && false === stripos( $tagline, 'just another' ) ) {
				$subject_value = $tagline;
			}
		}

		if ( empty( $subjects ) ) {
			echo '<div class="notice notice-info inline"><p><strong>' . esc_html__( 'Start here:', 'nora-ai-publisher' ) . '</strong> ' . esc_html__( 'tell us what your site is about below, then press Generate Now at the bottom of the page.', 'nora-ai-publisher' ) . '</p></div>';
		}

		?>
		<div class="norap-status-card">
			<p>
				<strong><?php esc_html_e( 'Plan:', 'nora-ai-publisher' ); ?></strong> <?php echo esc_html( ucfirst( $plan ) ); ?>
				&nbsp;·&nbsp;
				<strong><?php esc_html_e( 'Posts this month:', 'nora-ai-publisher' ); ?></strong>
				<?php echo esc_html( ( $usage['postsGenerated'] ?? 0 ) . ' / ' . ( $usage['postsLimit'] ?? 'unlimited' ) ); ?>
			</p>
		</div>

		<form id="norap-settings-form">
			<p class="description"><?php esc_html_e( 'Your changes are saved automatically.', 'nora-ai-publisher' ); ?></p>
			<h2><?php esc_html_e( 'What is your site about?', 'nora-ai-publisher' ); ?></h2>
			<p class="description">
				<?php
				printf(
					/* translators: %d: max number of subjects allowed on the current plan */
					esc_html__( 'Describe your subjects in a few words, separated by commas. Your plan allows up to %d.', 'nora-ai-publisher' ),
					intval( $plan_limits['niches'] ?? 1 )
				);
				?>
			</p>
			<input type="text" name="subjects" class="large-text" value="<?php echo esc_attr( $subject_value ); ?>"
				placeholder="<?php esc_attr_e( 'Example: home gardening, growing vegetables, composting', 'nora-ai-publisher' ); ?>" />

			<h2><?php esc_html_e( 'Keywords', 'nora-ai-publisher' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Optional. Words you want your articles to be found for, separated by commas. A few are used in each article.', 'nora-ai-publisher' ); ?></p>
			<textarea name="customKeywords" rows="3" class="large-text"><?php echo esc_textarea( $custom_keywords ); ?></textarea>

			<h2><?php esc_html_e( 'Language', 'nora-ai-publisher' ); ?></h2>
			<p>
				<label for="norap-main-language"><?php esc_html_e( 'Main language of your articles:', 'nora-ai-publisher' ); ?></label>
				<select name="mainLanguage" id="norap-main-language">
					<?php foreach ( self::AVAILABLE_LANGUAGES as $code => $name ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $main_language, $code ); ?>><?php echo esc_html( $name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="description">
				<?php
				if ( $max_languages > 1 ) {
					printf(
						/* translators: %d: number of languages allowed on the current plan */
						esc_html__( 'Your plan publishes each article in up to %d languages. Each language becomes its own post. Tick the extra ones:', 'nora-ai-publisher' ),
						intval( $max_languages )
					);
				} else {
					esc_html_e( 'Publishing the same article in several languages is available on paid plans.', 'nora-ai-publisher' );
				}
				?>
			</p>
			<div class="norap-checkbox-grid">
				<?php foreach ( self::AVAILABLE_LANGUAGES as $code => $name ) : ?>
					<label>
						<input type="checkbox" name="extraLanguages[]" value="<?php echo esc_attr( $code ); ?>"
							<?php checked( in_array( $code, $extra_languages, true ) ); ?> <?php disabled( $max_languages < 2 ); ?> />
						<?php echo esc_html( $name ); ?>
					</label>
				<?php endforeach; ?>
			</div>
			<?php echo $this->multilingual_tip( $max_languages ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>

			<h2><?php esc_html_e( 'Tone', 'nora-ai-publisher' ); ?></h2>
			<select name="tone">
				<?php foreach ( self::AVAILABLE_TONES as $tone ) : ?>
					<option value="<?php echo esc_attr( $tone ); ?>" <?php selected( $selected_tone, $tone ); ?>>
						<?php echo esc_html( ucfirst( $tone ) ); ?>
					</option>
				<?php endforeach; ?>
			</select>

			<h2><?php esc_html_e( 'When an article is ready', 'nora-ai-publisher' ); ?></h2>
			<p>
				<label>
					<input type="radio" name="publishMode" value="publish" <?php checked( $publish_mode, 'publish' ); ?> <?php disabled( ! $can_schedule ); ?> />
					<?php esc_html_e( 'Publish it straight away', 'nora-ai-publisher' ); ?>
					<?php if ( ! $can_schedule ) : ?>
						<span class="description"><?php esc_html_e( '(paid plans)', 'nora-ai-publisher' ); ?></span>
					<?php endif; ?>
				</label><br />
				<label>
					<input type="radio" name="publishMode" value="draft" <?php checked( $publish_mode, 'draft' ); ?> />
					<?php esc_html_e( 'Save it as a draft, so I can read it first', 'nora-ai-publisher' ); ?>
				</label>
			</p>

			<h2><?php esc_html_e( 'Schedule', 'nora-ai-publisher' ); ?></h2>
			<?php if ( ! $can_schedule ) : ?>
				<p class="description"><?php esc_html_e( 'On the free plan, an article is written on the 1st and the 15th of each month. Choosing your own days is available on paid plans.', 'nora-ai-publisher' ); ?></p>
			<?php endif; ?>
			<p>
				<label>
					<input type="radio" name="scheduleMode" value="2_month" <?php checked( $schedule_mode, '2_month' ); ?> />
					<?php esc_html_e( 'Twice a month, on the 1st and the 15th', 'nora-ai-publisher' ); ?>
				</label><br />
				<label>
					<input type="radio" name="scheduleMode" value="days" <?php checked( $schedule_mode, 'days' ); ?> <?php disabled( ! $can_schedule ); ?> />
					<?php esc_html_e( 'On the days I choose', 'nora-ai-publisher' ); ?>
				</label><br />
				<label>
					<input type="radio" name="scheduleMode" value="daily" <?php checked( $schedule_mode, 'daily' ); ?> <?php disabled( ! $can_schedule ); ?> />
					<?php esc_html_e( 'Every day', 'nora-ai-publisher' ); ?>
				</label>
			</p>
			<div class="norap-checkbox-grid" id="norap-schedule-days">
				<?php foreach ( self::day_labels() as $day_key => $day_label ) : ?>
					<label>
						<input type="checkbox" name="scheduledDays[]" value="<?php echo esc_attr( $day_key ); ?>"
							<?php checked( in_array( $day_key, $local['days'], true ) ); ?> <?php disabled( ! $can_schedule ); ?> />
						<?php echo esc_html( $day_label ); ?>
					</label>
				<?php endforeach; ?>
			</div>
			<p>
				<label for="norap-scheduled-hour"><?php esc_html_e( 'Time of day:', 'nora-ai-publisher' ); ?></label>
				<select name="scheduledHour" id="norap-scheduled-hour">
					<?php for ( $hour = 0; $hour < 24; $hour++ ) : ?>
						<option value="<?php echo esc_attr( $hour ); ?>" <?php selected( $local['hour'], $hour ); ?>><?php echo esc_html( sprintf( '%02d:00', $hour ) ); ?></option>
					<?php endfor; ?>
				</select>
				<span class="description">
					<?php
					printf(
						/* translators: %s: the site's timezone, e.g. Europe/Paris */
						esc_html__( 'In your site\'s timezone (%s).', 'nora-ai-publisher' ),
						esc_html( wp_timezone_string() )
					);
					?>
				</span>
			</p>

			<h2><?php esc_html_e( 'Images', 'nora-ai-publisher' ); ?></h2>
			<label>
				<input type="checkbox" name="includeImages" value="1" <?php checked( $include_images ); ?> />
				<?php esc_html_e( 'Include a cover image with each article', 'nora-ai-publisher' ); ?>
			</label>

			<div id="norap-save-status" role="status" aria-live="polite"></div>
		</form>

		<div class="norap-status-card">
			<h2><?php esc_html_e( 'Write an article now', 'nora-ai-publisher' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Writes one article right away with the settings above, instead of waiting for the next scheduled run. This can take up to 2 minutes.', 'nora-ai-publisher' ); ?></p>
			<p>
				<button type="button" class="button button-primary" id="norap-generate-now">
					<?php esc_html_e( 'Generate Now', 'nora-ai-publisher' ); ?>
				</button>
				<span id="norap-generate-status"></span>
			</p>
		</div>

		<h2><?php esc_html_e( 'Upgrade Your Plan', 'nora-ai-publisher' ); ?></h2>
		<p class="description"><?php esc_html_e( 'More posts per month, more languages, automatic publishing, and a schedule on the days you choose.', 'nora-ai-publisher' ); ?></p>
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
							<td><?php echo esc_html( self::status_label( $post['status'] ?? '' ) ); ?></td>
							<td><?php echo esc_html( self::local_date( $post['createdAt'] ?? '' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		</div>
		<?php
	}

	/**
	 * Readable label for a post status sent by the backend.
	 *
	 * @param string $status Backend status.
	 * @return string
	 */
	private static function status_label( $status ) {
		$labels = array(
			'published' => __( 'Published', 'nora-ai-publisher' ),
			'drafted'   => __( 'Draft', 'nora-ai-publisher' ),
			'generated' => __( 'Being written', 'nora-ai-publisher' ),
			'failed'    => __( 'Not published', 'nora-ai-publisher' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * The backend sends dates in UTC. Show them in the site's own timezone
	 * and date format.
	 *
	 * @param string $utc_date ISO date from the backend.
	 * @return string
	 */
	private static function local_date( $utc_date ) {
		$timestamp = $utc_date ? strtotime( $utc_date . ' UTC' ) : false;
		if ( ! $timestamp ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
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

		$subjects_raw = isset( $_POST['subjects'] ) ? sanitize_text_field( wp_unslash( $_POST['subjects'] ) ) : '';
		$subjects     = array_filter( array_map( 'trim', explode( ',', $subjects_raw ) ) );
		if ( empty( $subjects ) ) {
			wp_send_json_error( array( 'message' => __( 'Please say what your site is about first.', 'nora-ai-publisher' ) ) );
		}

		$tone = isset( $_POST['tone'] ) ? sanitize_text_field( wp_unslash( $_POST['tone'] ) ) : 'casual';

		$keywords_raw = isset( $_POST['customKeywords'] ) ? sanitize_textarea_field( wp_unslash( $_POST['customKeywords'] ) ) : '';
		$keywords     = array_filter( array_map( 'trim', explode( ',', $keywords_raw ) ) );

		$include_images = ! empty( $_POST['includeImages'] );

		// Languages: the main one first, then the ticked extras.
		$main_language = isset( $_POST['mainLanguage'] ) ? sanitize_key( wp_unslash( $_POST['mainLanguage'] ) ) : 'en';
		if ( ! isset( self::AVAILABLE_LANGUAGES[ $main_language ] ) ) {
			$main_language = 'en';
		}
		$languages = array( $main_language );
		$extras    = isset( $_POST['extraLanguages'] ) ? array_map( 'sanitize_key', wp_unslash( (array) $_POST['extraLanguages'] ) ) : array();
		foreach ( $extras as $code ) {
			if ( isset( self::AVAILABLE_LANGUAGES[ $code ] ) && ! in_array( $code, $languages, true ) ) {
				$languages[] = $code;
			}
		}

		$publish_mode = ( isset( $_POST['publishMode'] ) && 'draft' === sanitize_key( wp_unslash( $_POST['publishMode'] ) ) ) ? 'draft' : 'publish';

		// Schedule: picked in the site's timezone, stored by the backend in UTC.
		$schedule_mode = isset( $_POST['scheduleMode'] ) ? sanitize_key( wp_unslash( $_POST['scheduleMode'] ) ) : '2_month';
		$local_days    = isset( $_POST['scheduledDays'] ) ? array_map( 'sanitize_key', wp_unslash( (array) $_POST['scheduledDays'] ) ) : array();
		$local_days    = array_values( array_intersect( self::DAY_KEYS, $local_days ) );
		$local_hour    = isset( $_POST['scheduledHour'] ) ? min( 23, max( 0, absint( wp_unslash( $_POST['scheduledHour'] ) ) ) ) : 9;

		if ( 'days' === $schedule_mode && empty( $local_days ) ) {
			wp_send_json_error( array( 'message' => __( 'Please tick at least one day for your schedule.', 'nora-ai-publisher' ) ) );
		}

		$utc = self::shift_schedule( $local_hour, $local_days, -1 * self::utc_offset_hours() );

		$schedule = '2_month';
		if ( 'daily' === $schedule_mode ) {
			$schedule = 'daily';
		} elseif ( 'days' === $schedule_mode ) {
			$schedule = count( $local_days ) > 2 ? '4x_week' : '2x_week';
		}

		$payload = array(
			'niches'         => array_values( $subjects ),
			'tone'           => $tone,
			'customKeywords' => array_values( $keywords ),
			'includeImages'  => $include_images,
			'languages'      => $languages,
			'publishMode'    => $publish_mode,
			'schedule'       => $schedule,
			'scheduledDays'  => $utc['days'],
			'scheduledHour'  => $utc['hour'],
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
	 * Plain-language text for the reasons the backend gives when a run
	 * produced no post.
	 *
	 * @param string $reason Reason code or message from the backend.
	 * @return string
	 */
	private static function reason_message( $reason ) {
		$messages = array(
			'no_subject'        => __( 'Tell us what your site is about first, save, then try again.', 'nora-ai-publisher' ),
			'limit_reached'     => __( 'You have used all the posts in your plan for this month. Upgrade for more, or wait for next month.', 'nora-ai-publisher' ),
			'no_topics'         => __( 'No new topic was found for your subjects. Try adding a few keywords, then try again.', 'nora-ai-publisher' ),
			'already_running'   => __( 'An article is already being written. Give it two minutes, then reload this page.', 'nora-ai-publisher' ),
			'already_ran_today' => __( 'An article was already written today.', 'nora-ai-publisher' ),
			'translation_unavailable' => __( 'The article could not be translated into your language right now. Please try again in a few minutes.', 'nora-ai-publisher' ),
		);
		return isset( $messages[ $reason ] ) ? $messages[ $reason ] : $reason;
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
			$reason = $result['reason'] ?? ( $result['error'] ?? __( 'The article could not be written this time. Please try again.', 'nora-ai-publisher' ) );
			wp_send_json_error( array( 'message' => self::reason_message( $reason ) ) );
		}

		$is_draft = isset( $result['published'] ) && ! $result['published'];

		wp_send_json_success(
			array(
				'message' => $is_draft
					? __( 'Article written and saved as a draft. You will find it under Posts.', 'nora-ai-publisher' )
					: __( 'Article written and published.', 'nora-ai-publisher' ),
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
