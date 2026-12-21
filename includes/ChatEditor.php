<?php

namespace NewfoldLabs\WP\Module\EditorChat;

use NewfoldLabs\WP\Module\EditorChat\Data\BrandConfig;
use NewfoldLabs\WP\Module\EditorChat\Database\EditorChatTable;
use NewfoldLabs\WP\Module\EditorChat\RestApi\ConversationsController;

/**
 * ChatEditor main class
 *
 * Handles the registration and loading of the AI chat editor assets
 * in the WordPress block editor, and provides a config REST endpoint
 * for the CF AI Gateway Worker handshake.
 */
final class ChatEditor {
	/**
	 * Subdirectory under wp_upload_dir() for temporary chat uploads.
	 */
	const TEMP_UPLOAD_SUBDIR = 'nfd-chat-temp';

	/**
	 * Array of allowed referrers for site editor access
	 *
	 * @var array
	 */
	protected static $allowed_referrers = array(
		'nfd-editor-chat',
	);

	/**
	 * Constructor.
	 */
	public function __construct() {
		\add_action( 'init', array( __CLASS__, 'ensure_temp_upload_dir' ), 5 );
		\add_action( 'init', array( EditorChatTable::class, 'maybe_upgrade' ), 5 );
		\add_action( 'rest_api_init', array( __CLASS__, 'register_rest_routes' ) );
		\add_action( 'init', array( __CLASS__, 'load_text_domain' ), 100 );
		\add_filter( 'load_script_translation_file', array( __CLASS__, 'load_script_translation_file' ), 10, 3 );

		if ( Permissions::is_editor() ) {
			\add_action( 'load-site-editor.php', array( __CLASS__, 'maybe_redirect_classic_theme_chat_entry' ), 0 );
			\add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_site_editor_assets' ) );
			\add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar_menu' ), 99 );
			\add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_bar_assets' ) );
			\add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_admin_bar_assets' ) );
			// Editor settings build before admin_enqueue_scripts, so register here.
			\add_filter( 'block_editor_settings_all', array( __CLASS__, 'add_editor_canvas_styles' ), 10, 2 );
		}
	}

	/**
	 * Register REST API routes.
	 */
	/**
	 * Whether the Elementor plugin is active in this install.
	 *
	 * @return bool
	 */
	public static function is_elementor_active() {
		return \defined( 'ELEMENTOR_VERSION' ) || \class_exists( '\Elementor\Plugin' );
	}

	/**
	 * Elementor editing info for a post (page or post).
	 *
	 * A post counts as Elementor-built when Elementor's builder edit mode is
	 * stored on it. The edit URL targets Elementor's own editor for the same
	 * post; callers should only offer it when Elementor is active.
	 *
	 * @param int $post_id Post ID.
	 * @return array{is_elementor: bool, elementor_edit_url: string}
	 */
	public static function get_elementor_info( $post_id ) {
		$post_id      = (int) $post_id;
		$is_elementor = $post_id > 0 && 'builder' === \get_post_meta( $post_id, '_elementor_edit_mode', true );

		return array(
			'is_elementor'       => $is_elementor,
			'elementor_edit_url' => $is_elementor
				? \admin_url( 'post.php?post=' . $post_id . '&action=elementor' )
				: '',
		);
	}

	/**
	 * Whether Themify Builder is available in this install (plugin or Themify theme framework).
	 *
	 * @return bool
	 */
	public static function is_themify_builder_active() {
		return \defined( 'THEMIFY_VERSION' ) || \class_exists( 'Themify_Builder' );
	}

	/**
	 * Themify Builder editing info for a post (page or post).
	 *
	 * A post counts as Themify-built when it carries non-empty Builder data in
	 * the `_themify_builder_settings_json` post meta (the legacy
	 * `_themify_builder_settings` meta is honored too). Themify's frontend
	 * builder has no admin URL: it activates on the post permalink when the
	 * `#builder_active` hash is present ("Turn On Builder" deep link).
	 *
	 * @param int $post_id Post ID.
	 * @return array{is_themify_builder: bool, themify_edit_url: string}
	 */
	public static function get_themify_info( $post_id ) {
		$post_id = (int) $post_id;

		$is_themify = false;
		if ( $post_id > 0 ) {
			$builder_json = \get_post_meta( $post_id, '_themify_builder_settings_json', true );
			$builder_json = \is_string( $builder_json ) ? \trim( $builder_json ) : '';
			$is_themify   = '' !== $builder_json && '[]' !== $builder_json && '{}' !== $builder_json;

			if ( ! $is_themify ) {
				$is_themify = ! empty( \get_post_meta( $post_id, '_themify_builder_settings', true ) );
			}
		}

		$edit_url = '';
		if ( $is_themify ) {
			$permalink = \get_permalink( $post_id );
			$edit_url  = $permalink ? $permalink . '#builder_active' : '';
		}

		return array(
			'is_themify_builder' => $is_themify,
			'themify_edit_url'   => $edit_url,
		);
	}

	/**
	 * Generic third-party page builder info for a post.
	 *
	 * Returns the first supported builder that built the post (Elementor takes
	 * precedence), so callers can guard Editor Chat without caring which
	 * builder it is. `builder` is empty for natively edited posts.
	 *
	 * @param int $post_id Post ID.
	 * @return array{builder: string, builder_label: string, builder_edit_url: string}
	 */
	public static function get_page_builder_info( $post_id ) {
		$elementor = self::get_elementor_info( $post_id );
		if ( $elementor['is_elementor'] ) {
			return array(
				'builder'          => 'elementor',
				'builder_label'    => 'Elementor',
				'builder_edit_url' => $elementor['elementor_edit_url'],
			);
		}

		$themify = self::get_themify_info( $post_id );
		if ( $themify['is_themify_builder'] ) {
			return array(
				'builder'          => 'themify',
				'builder_label'    => 'Themify Builder',
				'builder_edit_url' => $themify['themify_edit_url'],
			);
		}

		return array(
			'builder'          => '',
			'builder_label'    => '',
			'builder_edit_url' => '',
		);
	}

	/**
	 * Expose page builder info on page/post REST entities as `nfd_editor_chat`.
	 *
	 * The Page Selector and the chat read this field to flag content built
	 * with a third-party builder (Elementor, Themify Builder) instead of
	 * guessing from rendered markup.
	 *
	 * @return void
	 */
	public static function register_elementor_rest_fields() {
		\register_rest_field(
			array( 'page', 'post' ),
			'nfd_editor_chat',
			array(
				'get_callback' => static function ( $post ) {
					$post_id = (int) ( $post['id'] ?? 0 );

					return \array_merge(
						self::get_elementor_info( $post_id ),
						self::get_themify_info( $post_id ),
						self::get_page_builder_info( $post_id )
					);
				},
				'schema'       => array(
					'description' => 'Editor Chat page builder detection info.',
					'type'        => 'object',
					'properties'  => array(
						'is_elementor'       => array( 'type' => 'boolean' ),
						'elementor_edit_url' => array( 'type' => 'string' ),
						'is_themify_builder' => array( 'type' => 'boolean' ),
						'themify_edit_url'   => array( 'type' => 'string' ),
						'builder'            => array( 'type' => 'string' ),
						'builder_label'      => array( 'type' => 'string' ),
						'builder_edit_url'   => array( 'type' => 'string' ),
					),
				),
			)
		);
	}

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public static function register_rest_routes() {
		self::register_elementor_rest_fields();

		\register_rest_route(
			'nfd-editor-chat/v1',
			'/config',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_config' ),
				'permission_callback' => function () {
					return Permissions::is_editor();
				},
			)
		);
		\register_rest_route(
			'nfd-editor-chat/v1',
			'/upload',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'upload_temp_file' ),
				'permission_callback' => function () {
					return Permissions::is_editor();
				},
			)
		);

		\register_rest_route(
			'nfd-editor-chat/v1',
			'/upload/(?P<filename>[a-zA-Z0-9_\-\.]+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( __CLASS__, 'delete_temp_file' ),
				'permission_callback' => function () {
					return Permissions::is_editor();
				},
			)
		);

		ConversationsController::register_routes();
	}

	/**
	 * Get configuration for the editor chat frontend.
	 *
	 * Performs a server-to-server handshake with the CF Worker to exchange
	 * the Hiive auth token for a short-lived session JWT. The Hiive token
	 * never reaches the browser.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_config() {
		$worker_url = defined( 'NFD_EDITOR_CHAT_WORKER_URL' )
			? \NFD_EDITOR_CHAT_WORKER_URL
			: 'https://cf-worker-ai-chat.bluehost.workers.dev';

		if ( empty( $worker_url ) ) {
			return new \WP_Error(
				'worker_url_not_configured',
				__( 'Editor chat Worker URL is not configured. Set NFD_EDITOR_CHAT_WORKER_URL in wp-config.php.', 'nfd-editor-chat' ),
				array( 'status' => 500 )
			);
		}

		$worker_url = \untrailingslashit( $worker_url );

		// Get Hiive auth token for server-to-server handshake
		$hiive_token = '';
		if ( class_exists( '\NewfoldLabs\WP\Module\Data\HiiveConnection' ) ) {
			$hiive_token = \NewfoldLabs\WP\Module\Data\HiiveConnection::get_auth_token();
		}

		if ( empty( $hiive_token ) ) {
			return new \WP_Error(
				'hiive_token_unavailable',
				__( 'Unable to retrieve Hiive authentication token.', 'nfd-editor-chat' ),
				array( 'status' => 500 )
			);
		}

		// Server-to-server handshake with Worker
		$handshake_response = \wp_remote_post(
			$worker_url . '/handshake',
			array(
				'headers' => array(
					'X-Hiive-Token' => $hiive_token,
					'Content-Type'  => 'application/json',
				),
				'body'    => \wp_json_encode(
					array(
						'site_url' => \get_site_url(),
						'brand_id' => BrandConfig::get_editor_chat_brand_id(),
					)
				),
				'timeout' => 10,
			)
		);

		if ( \is_wp_error( $handshake_response ) ) {
			return new \WP_Error(
				'handshake_failed',
				$handshake_response->get_error_message(),
				array( 'status' => 502 )
			);
		}

		$status_code = \wp_remote_retrieve_response_code( $handshake_response );
		if ( 200 !== $status_code ) {
			return new \WP_Error(
				'handshake_failed',
				/* translators: %d: HTTP status code from the Worker handshake. */
				\sprintf( __( 'Worker handshake returned HTTP %d.', 'nfd-editor-chat' ), $status_code ),
				array( 'status' => 502 )
			);
		}

		$data = json_decode( \wp_remote_retrieve_body( $handshake_response ), true );

		if ( empty( $data['session_token'] ) ) {
			return new \WP_Error(
				'handshake_failed',
				__( 'Worker handshake did not return a session token.', 'nfd-editor-chat' ),
				array( 'status' => 502 )
			);
		}

		return new \WP_REST_Response(
			array(
				'worker_url'    => $worker_url,
				'session_token' => $data['session_token'],
				'expires_in'    => $data['expires_in'] ?? 3600,
			)
		);
	}

	/**
	 * Enqueue editor chat assets on Site Editor (referrer) or post block editor screens.
	 *
	 * @return void
	 */
	public static function enqueue_site_editor_assets() {
		global $pagenow;

		if ( self::is_site_editor_chat_screen( $pagenow ) ) {
			EditorAbilities::enqueue( true );
			self::register_assets( 'site' );
			\add_filter( 'admin_body_class', array( __CLASS__, 'add_admin_body_class' ) );
			return;
		}

		if ( self::is_post_editor_chat_screen( $pagenow ) ) {
			EditorAbilities::enqueue( true );
			self::register_assets( 'post' );
			\add_filter( 'admin_body_class', array( __CLASS__, 'add_admin_body_class' ) );
		}
	}

	/**
	 * Whether the current request is the Site Editor with an allowed referrer.
	 *
	 * @param string $pagenow Current admin page.
	 * @return bool
	 */
	private static function is_site_editor_chat_screen( $pagenow ) {
		if ( 'site-editor.php' !== $pagenow ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Referrer parameter is validated against allowed list, no data modification.
		return isset( $_GET['referrer'] ) && \in_array( $_GET['referrer'], self::$allowed_referrers, true );
	}

	/**
	 * Whether the current request is a block post editor screen (post.php / post-new.php).
	 *
	 * @param string $pagenow Current admin page.
	 * @return bool
	 */
	private static function is_post_editor_chat_screen( $pagenow ) {
		if ( ! \in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
			return false;
		}

		if ( ! Permissions::is_editor() ) {
			return false;
		}

		$screen = \get_current_screen();

		if ( $screen && \method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Referrer parameter is validated against allowed list, no data modification.
			return isset( $_GET['referrer'] ) && \in_array( $_GET['referrer'], self::$allowed_referrers, true );
		}

		return false;
	}

	/**
	 * Register and enqueue chat editor assets.
	 *
	 * @param string $editor_type `site` or `post`.
	 */
	private static function register_assets( $editor_type = 'site' ) {

		$asset_file = NFD_EDITOR_CHAT_BUILD_DIR . '/chat-editor.asset.php';

		if ( \is_readable( $asset_file ) ) {
			$asset = include_once $asset_file;

			\wp_register_script(
				'nfd-editor-chat',
				NFD_EDITOR_CHAT_BUILD_URL . '/chat-editor.js',
				array_merge( $asset['dependencies'], array() ),
				$asset['version'],
				true
			);

			// In dev, version by file mtime so CSS-only rebuilds bust the cache
			// ($asset['version'] only changes with the JS bundle).
			$style_version = $asset['version'];

			if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) {
				$style_path = NFD_EDITOR_CHAT_BUILD_DIR . '/chat-editor.css';

				if ( \is_readable( $style_path ) ) {
					$style_version = (string) \filemtime( $style_path );
				}
			}

			\wp_register_style(
				'nfd-editor-chat',
				NFD_EDITOR_CHAT_BUILD_URL . '/chat-editor.css',
				array(),
				$style_version
			);

			$args = array(
				'nonce'                => \wp_create_nonce( 'wp_rest' ),
				'nfdRestURL'           => \get_home_url() . '/index.php?rest_route=/nfd-editor-chat/v1',
				'mcpUrl'               => \esc_url_raw( \rest_url( 'blu/mcp' ) ),
				'configEndpoint'       => \esc_url_raw( \rest_url( 'nfd-editor-chat/v1/config' ) ),
				'homeUrl'              => \esc_url( \get_home_url() ),
				'wpVer'                => \esc_html( \get_bloginfo( 'version' ) ),
				'nfdChatVersion'       => \esc_html( NFD_EDITOR_CHAT_VERSION ),
				'model'                => defined( 'NFD_EDITOR_CHAT_MODEL' ) ? \NFD_EDITOR_CHAT_MODEL : '',
				'site'                 => self::get_site_context(),
				'pagesCount'           => \array_sum( (array) \wp_count_posts( 'page' ) ),
				'editorType'           => $editor_type,
				'brand'                => BrandConfig::get_brand_for_editor_chat_js(),
				'elementorActive'      => self::is_elementor_active(),
				'themifyBuilderActive' => self::is_themify_builder_active(),
				'isEditor'             => Permissions::is_editor(),
				'canEditThemeOptions'  => \current_user_can( 'edit_theme_options' ),
			);

			$upgrade_banner_data = self::get_plan_upgrade_banner_data();
			if ( $upgrade_banner_data ) {
				$args['planUpgradeBanner'] = $upgrade_banner_data;
			}

			\wp_localize_script( 'nfd-editor-chat', 'nfdEditorChat', $args );

			\wp_set_script_translations(
				'nfd-editor-chat',
				'nfd-editor-chat',
				NFD_EDITOR_CHAT_DIR . '/languages'
			);

			\wp_enqueue_script( 'nfd-editor-chat' );
			\wp_enqueue_style( 'nfd-editor-chat' );
		}
	}

	/**
	 * Retrieve the upgrade banner data.
	 *
	 * @return array
	 */
	private static function get_plan_upgrade_banner_data() {
		static $data = null;

		if ( is_null( $data ) ) {
			$data      = array();
			$plan_data = \get_option( 'wvc_plan_data', '{}' );
			$plan_data = (bool) $plan_data && \is_string( $plan_data ) ? \json_decode( $plan_data, true ) : array();

			if ( $plan_data ) {
				$plan_data   = \is_array( $plan_data ) ? $plan_data : array();
				$message     = \sanitize_text_field( $plan_data['infoBannerText'] ?? '' );
				$upgrade_url = \esc_url_raw( $plan_data['upgrade_url'] ?? '' );

				if ( $message && $upgrade_url ) {
					$data = array(
						'message'    => $message,
						'upgradeUrl' => $upgrade_url,
					);
				}
			}
		}

		return $data;
	}

	/**
	 * Filter default WP script translations file to load the correct one
	 *
	 * @param string $file   The translations file.
	 * @param string $handle Script handle.
	 * @param string $domain The strings textdomain.
	 *
	 * @return string
	 */
	public static function load_script_translation_file( $file, $handle, $domain ) {

		if ( 'nfd-editor-chat' === $handle ) {
			$locale = \determine_locale();
			$key    = \md5( 'build/' . NFD_EDITOR_CHAT_VERSION . '/chat-editor.js' );
			$file   = NFD_EDITOR_CHAT_DIR . "/languages/{$domain}-{$locale}-{$key}.json";
		}

		return $file;
	}

	/**
	 * Add custom admin class on block editor pages.
	 *
	 * @param string $classes Body classes.
	 *
	 * @return string
	 */
	public static function add_admin_body_class( $classes ) {
		global $pagenow;
		$current_screen = \get_current_screen();

		if ( $current_screen && \method_exists( $current_screen, 'is_block_editor' ) && $current_screen->is_block_editor() ) {
			$classes .= ' nfd-editor-chat-enabled';

			if ( \in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
				$classes .= ' nfd-editor-chat--post-editor';
			}

			if ( self::get_plan_upgrade_banner_data() ) {
				$classes .= ' nfd-editor-chat--has-plan-upgrade-banner';
			}
		}

		return $classes;
	}

	/**
	 * Round the top block's selection outline to match the framed canvas corner
	 * (the outline is drawn inside the iframe, out of reach of our stylesheet).
	 *
	 * @param array                    $settings Block editor settings.
	 * @param \WP_Block_Editor_Context $context  Editor context.
	 *
	 * @return array
	 */
	public static function add_editor_canvas_styles( $settings, $context ) {
		if ( ! isset( $context->name ) || 'core/edit-site' !== $context->name ) {
			return $settings;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Referrer parameter is validated against allowed list, no data modification.
		if ( ! isset( $_GET['referrer'] ) || ! \in_array( $_GET['referrer'], self::$allowed_referrers, true ) ) {
			return $settings;
		}

		// 12px matches $radius in _main.scss.
		$css = '.is-root-container > .block-editor-block-list__block:first-child,'
			. '.is-root-container > .block-editor-block-list__block:first-child::before,'
			. '.is-root-container > .block-editor-block-list__block:first-child::after'
			. '{border-start-start-radius:12px;}';

		$settings['styles'][] = array( 'css' => $css );

		return $settings;
	}


	/**
	 * Get site context data for the AI assistant.
	 *
	 * @return array
	 */
	private static function get_site_context() {
		$site_type  = \get_option( 'nfd_module_onboarding_sitegen_site_type', '' );
		$prompt     = \get_option( 'nfd_module_onboarding_sitegen_enhanced_prompt', '' );
		$onboarding = (array) \get_option( 'nfd_module_onboarding_state_input', array() );

		$prompt    = ! empty( $prompt ) ? $prompt : ( $onboarding['prompt'] ?? '' );
		$site_type = ! empty( $site_type ) ? $site_type : ( $onboarding['siteType'] ?? '' );

		return array(
			'title'          => \get_bloginfo( 'name' ),
			'description'    => ! empty( $prompt ) ? $prompt : \get_bloginfo( 'description' ),
			'siteType'       => $site_type ?? '',
			'locale'         => \get_locale(),
			'classification' => \get_option( 'nfd-ai-site-gen-siteclassification', '' ),
		);
	}

	/**
	 * Load text domain for Module
	 *
	 * @return void
	 */
	public static function load_text_domain() {

		\load_plugin_textdomain(
			'nfd-editor-chat',
			false,
			NFD_EDITOR_CHAT_DIR . '/languages'
		);

		\load_script_textdomain(
			'nfd-editor-chat',
			'nfd-editor-chat',
			NFD_EDITOR_CHAT_DIR . '/languages'
		);
	}

	/**
	 * URL that opens Editor Chat (Site Editor for block themes, post block editor for classic themes).
	 *
	 * @return string
	 */
	public static function get_editor_entry_url() {
		$referrer_args = array(
			'referrer' => 'nfd-editor-chat',
		);

		if ( \wp_is_block_theme() ) {
			return \add_query_arg(
				\array_merge(
					array(
						'canvas' => 'edit',
					),
					$referrer_args
				),
				\admin_url( 'site-editor.php' )
			);
		}

		$post_id = self::get_classic_theme_editor_post_id();
		if ( $post_id > 0 ) {
			return \add_query_arg(
				\array_merge(
					array(
						'post'   => $post_id,
						'action' => 'edit',
					),
					$referrer_args
				),
				\admin_url( 'post.php' )
			);
		}

		return \add_query_arg(
			\array_merge(
				array(
					'post_type' => 'page',
				),
				$referrer_args
			),
			\admin_url( 'post-new.php' )
		);
	}

	/**
	 * Pick a page to edit in the block editor when the active theme is not a block theme.
	 *
	 * @return int Post ID or 0 when no suitable page exists.
	 */
	private static function get_classic_theme_editor_post_id() {
		$candidate_ids = array();

		$front_page = (int) \get_option( 'page_on_front' );
		if ( $front_page > 0 ) {
			$candidate_ids[] = $front_page;
		}

		$page_ids = \get_posts(
			array(
				'post_type'              => 'page',
				'post_status'            => 'publish',
				'posts_per_page'         => 20,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
			)
		);

		foreach ( $page_ids as $page_id ) {
			$candidate_ids[] = (int) $page_id;
		}

		/**
		 * Overrides the page opened from the admin bar on classic themes.
		 *
		 * @param int $post_id Post ID, or 0 to use the default selection logic.
		 */
		$override = (int) \apply_filters( 'nfd_editor_chat_classic_theme_post_id', 0 );
		if ( $override > 0 ) {
			array_unshift( $candidate_ids, $override );
		}

		$seen = array();
		foreach ( $candidate_ids as $post_id ) {
			if ( $post_id <= 0 || isset( $seen[ $post_id ] ) ) {
				continue;
			}
			$seen[ $post_id ] = true;

			if ( ! self::is_classic_theme_editor_page_candidate( $post_id ) ) {
				continue;
			}

			return $post_id;
		}

		return 0;
	}

	/**
	 * Whether a page may be used as the classic-theme Editor Chat entry target.
	 *
	 * @param int $post_id Page ID.
	 * @return bool
	 */
	private static function is_classic_theme_editor_page_candidate( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || ! \get_post_status( $post_id ) ) {
			return false;
		}

		if ( ! \current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}

		// Third-party builder pages (Elementor, Themify Builder) cannot be edited here; never auto-open one.
		if ( '' !== self::get_page_builder_info( $post_id )['builder'] ) {
			return false;
		}

		$privacy_page_id = (int) \get_option( 'wp_page_for_privacy_policy', 0 );
		$front_page_id   = (int) \get_option( 'page_on_front' );
		if ( $privacy_page_id > 0 && $post_id === $privacy_page_id && $post_id !== $front_page_id ) {
			return false;
		}

		return true;
	}

	/**
	 * Classic themes redirect Site Editor requests into the post block editor; send users there directly.
	 *
	 * @return void
	 */
	public static function maybe_redirect_classic_theme_chat_entry() {
		if ( \wp_is_block_theme() ) {
			return;
		}

		if ( ! Permissions::is_editor() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Referrer parameter is validated against allowed list, no data modification.
		if ( ! isset( $_GET['referrer'] ) || ! \in_array( $_GET['referrer'], self::$allowed_referrers, true ) ) {
			return;
		}

		\wp_safe_redirect( self::get_editor_entry_url() );
		exit;
	}

	/**
	 * Add menu in admin bar.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar.
	 */
	public static function admin_bar_menu( $wp_admin_bar ) {
		$icon = '<svg width="14" height="13" viewBox="0 0 14 13" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M4.99937 1.85729C5.108 1.85731 5.21368 1.8902 5.3004 1.95096C5.38712 2.01173 5.45017 2.09707 5.48001 2.19408L6.02198 3.95604C6.13867 4.33549 6.35759 4.68106 6.65806 4.9601C6.95853 5.23915 7.33063 5.44246 7.73922 5.55083L9.63645 6.05416C9.74084 6.08193 9.83266 6.14051 9.89802 6.22104C9.96338 6.30157 9.99874 6.39968 9.99874 6.50053C9.99874 6.60137 9.96338 6.69948 9.89802 6.78001C9.83266 6.86054 9.74084 6.91912 9.63645 6.9469L7.73922 7.45022C7.33063 7.5586 6.95853 7.76191 6.65806 8.04095C6.35759 8.31999 6.13867 8.66556 6.02198 9.04502L5.48001 10.807C5.4501 10.9039 5.38703 10.9892 5.30031 11.0499C5.2136 11.1106 5.10796 11.1434 4.99937 11.1434C4.89078 11.1434 4.78514 11.1106 4.69843 11.0499C4.61171 10.9892 4.54863 10.9039 4.51873 10.807L3.97676 9.04502C3.86006 8.66556 3.64115 8.31999 3.34068 8.04095C3.04021 7.76191 2.66811 7.5586 2.25952 7.45022L0.362287 6.9469C0.257896 6.91912 0.166078 6.86054 0.100716 6.78001C0.0353537 6.69948 0 6.60137 0 6.50053C0 6.39968 0.0353537 6.30157 0.100716 6.22104C0.166078 6.14051 0.257896 6.08193 0.362287 6.05416L2.25952 5.55083C2.66811 5.44246 3.04021 5.23915 3.34068 4.9601C3.64115 4.68106 3.86006 4.33549 3.97676 3.95604L4.51873 2.19408C4.54857 2.09707 4.61162 2.01173 4.69834 1.95096C4.78506 1.8902 4.89073 1.85731 4.99937 1.85729ZM10.999 7.20546e-08C11.1106 -5.7614e-05 11.2189 0.0345233 11.3069 0.0982423C11.3948 0.161961 11.4573 0.251159 11.4844 0.351648L11.6563 0.993033C11.8137 1.57499 12.303 2.0294 12.9296 2.17551L13.6202 2.33524C13.7286 2.36018 13.8249 2.41811 13.8938 2.49979C13.9626 2.58148 14 2.68222 14 2.78594C14 2.88966 13.9626 2.9904 13.8938 3.07209C13.8249 3.15377 13.7286 3.21171 13.6202 3.23664L12.9296 3.39637C12.303 3.54248 11.8137 3.9969 11.6563 4.57885L11.4844 5.22023C11.4575 5.32091 11.3951 5.41035 11.3072 5.47427C11.2192 5.53819 11.1107 5.57292 10.999 5.57292C10.8874 5.57292 10.7789 5.53819 10.6909 5.47427C10.603 5.41035 10.5406 5.32091 10.5137 5.22023L10.3417 4.57885C10.2648 4.29309 10.1057 4.03212 9.88145 3.82384C9.65718 3.61556 9.37618 3.46781 9.06848 3.39637L8.37785 3.23664C8.26944 3.21171 8.17314 3.15377 8.10431 3.07209C8.03548 2.9904 7.99809 2.88966 7.99809 2.78594C7.99809 2.68222 8.03548 2.58148 8.10431 2.49979C8.17314 2.41811 8.26944 2.36018 8.37785 2.33524L9.06848 2.17551C9.37618 2.10407 9.65718 1.95632 9.88145 1.74804C10.1057 1.53976 10.2648 1.27879 10.3417 0.993033L10.5137 0.351648C10.5408 0.251159 10.6033 0.161961 10.6912 0.0982423C10.7792 0.0345233 10.8875 -5.7614e-05 10.999 7.20546e-08ZM9.9991 8.35782C10.1041 8.35776 10.2065 8.38841 10.2917 8.44542C10.3769 8.50243 10.4406 8.5829 10.4737 8.67542L10.7364 9.40781C10.8364 9.68455 11.0697 9.90247 11.3684 9.99471L12.157 10.2393C12.2563 10.2702 12.3426 10.3294 12.4038 10.4083C12.4649 10.4873 12.4978 10.5822 12.4978 10.6794C12.4978 10.7767 12.4649 10.8715 12.4038 10.9505C12.3426 11.0295 12.2563 11.0887 12.157 11.1196L11.3684 11.3642C11.0704 11.457 10.8357 11.6737 10.7364 11.9511L10.4731 12.6835C10.4397 12.7757 10.376 12.8559 10.291 12.9126C10.206 12.9694 10.1038 13 9.9991 13C9.89435 13 9.79224 12.9694 9.70719 12.9126C9.62215 12.8559 9.55846 12.7757 9.52512 12.6835L9.2618 11.9511C9.2127 11.8144 9.13004 11.6903 9.02035 11.5884C8.91067 11.4865 8.77698 11.4098 8.62984 11.3642L7.84121 11.1196C7.74191 11.0887 7.65558 11.0295 7.59443 10.9505C7.53327 10.8715 7.50037 10.7767 7.50037 10.6794C7.50037 10.5822 7.53327 10.4873 7.59443 10.4083C7.65558 10.3294 7.74191 10.2702 7.84121 10.2393L8.62984 9.99471C8.92782 9.90185 9.16248 9.68517 9.2618 9.40781L9.52512 8.67542C9.55827 8.583 9.62187 8.5026 9.70693 8.4456C9.792 8.3886 9.89421 8.35789 9.9991 8.35782Z" fill="white"/></svg>';
		// translators: %s is the brand display name and should not be translated. Example: "Bluehost AI Editor".
		$title = \sprintf( __( '%s AI Editor', 'nfd-editor-chat' ), BrandConfig::get_current_brand_name() );

		$url = self::get_editor_entry_url();

		$args = array(
			'id'     => 'nfd-editor-chat',
			'parent' => 'top-secondary',
			'title'  => $icon . $title,
			'href'   => $url,
		);

		$wp_admin_bar->add_node( $args );
	}

	/**
	 * Enqueue styles for admin-bar.
	 */
	public static function enqueue_admin_bar_assets() {
		if ( is_admin_bar_showing() ) {
			\wp_enqueue_style( 'nfd-editor-chat-admin-bar', \NFD_EDITOR_CHAT_ASSETS_URL . 'css/admin-bar.css', array(), NFD_EDITOR_CHAT_VERSION );
		}
	}

	/**
	 * Allowed MIME types for temporary chat uploads.
	 *
	 * @return string[]
	 */
	private static function get_allowed_temp_mime_types() {
		return array(
			'image/png',
			'image/jpeg',
			'image/webp',
			'image/gif',
			'application/pdf',
			'text/plain',
			'text/csv',
			'text/markdown',
		);
	}

	/**
	 * Allowed file extensions for temporary chat uploads.
	 *
	 * @return string[]
	 */
	private static function get_allowed_temp_extensions() {
		return array(
			'png',
			'jpg',
			'jpeg',
			'webp',
			'gif',
			'pdf',
			'txt',
			'csv',
			'md',
		);
	}

	/**
	 * Paths for the temporary chat upload directory.
	 *
	 * @return array{basedir: string, baseurl: string}
	 */
	private static function get_temp_upload_paths() {
		$upload_dir = \wp_upload_dir();

		return array(
			'basedir' => \trailingslashit( $upload_dir['basedir'] ) . self::TEMP_UPLOAD_SUBDIR . '/',
			'baseurl' => \trailingslashit( $upload_dir['baseurl'] ) . self::TEMP_UPLOAD_SUBDIR . '/',
		);
	}

	/**
	 * Ensure the temporary upload directory exists with a guard index.php.
	 *
	 * @return bool True when the directory exists or was created.
	 */
	public static function ensure_temp_upload_dir() {
		$paths    = self::get_temp_upload_paths();
		$temp_dir = $paths['basedir'];

		if ( \file_exists( $temp_dir ) ) {
			return true;
		}

		if ( ! \wp_mkdir_p( $temp_dir ) ) {
			return false;
		}

		// Prevent directory listing and PHP execution.
		\file_put_contents( $temp_dir . 'index.php', '<?php // Silence is golden.' );

		return true;
	}

	/**
	 * Validate a temp upload using extension and MIME (browser type is unreliable).
	 *
	 * @param array $file $_FILES-style file array.
	 * @return string|false Detected MIME type when allowed, false otherwise.
	 */
	private static function get_allowed_temp_file_type( array $file ) {
		$allowed_mimes      = self::get_allowed_temp_mime_types();
		$allowed_extensions = self::get_allowed_temp_extensions();
		$extension          = \strtolower( (string) \pathinfo( $file['name'], \PATHINFO_EXTENSION ) );

		if ( '' !== $extension && \in_array( $extension, $allowed_extensions, true ) ) {
			$filetype = \wp_check_filetype( $file['name'] );

			if ( ! empty( $filetype['type'] ) && \in_array( $filetype['type'], $allowed_mimes, true ) ) {
				return $filetype['type'];
			}

			if ( ! empty( $file['type'] ) && \in_array( $file['type'], $allowed_mimes, true ) ) {
				return $file['type'];
			}

			// Extension is allowlisted even when the browser sends application/octet-stream.
			return ! empty( $file['type'] ) ? $file['type'] : 'application/octet-stream';
		}

		if ( ! empty( $file['type'] ) && \in_array( $file['type'], $allowed_mimes, true ) ) {
			return $file['type'];
		}

		return false;
	}

	/**
	 * Upload a file to temporary storage (not Media Library).
	 *
	 * @param \WP_REST_Request $request The REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function upload_temp_file( \WP_REST_Request $request ) {
		$files = $request->get_file_params();

		if ( empty( $files['file'] ) || ! empty( $files['file']['error'] ) ) {
			return new \WP_Error(
				'no_file',
				__( 'No file provided or upload error.', 'nfd-editor-chat' ),
				array( 'status' => 400 )
			);
		}

		$file = $files['file'];
		$type = self::get_allowed_temp_file_type( $file );

		if ( false === $type ) {
			return new \WP_Error(
				'invalid_file_type',
				__( 'File type not allowed.', 'nfd-editor-chat' ),
				array( 'status' => 400 )
			);
		}

		if ( ! self::ensure_temp_upload_dir() ) {
			return new \WP_Error(
				'upload_dir_unavailable',
				__( 'Temporary upload directory is not available.', 'nfd-editor-chat' ),
				array( 'status' => 500 )
			);
		}

		$paths    = self::get_temp_upload_paths();
		$temp_dir = $paths['basedir'];
		$temp_url = $paths['baseurl'];

		$filename = \wp_unique_filename( $temp_dir, \sanitize_file_name( $file['name'] ) );
		$filepath = $temp_dir . $filename;

		if ( ! \move_uploaded_file( $file['tmp_name'], $filepath ) ) {
			return new \WP_Error(
				'upload_failed',
				__( 'Failed to save uploaded file.', 'nfd-editor-chat' ),
				array( 'status' => 500 )
			);
		}

		$file_url = $temp_url . $filename;

		// Track file for cleanup after 24h.
		\set_transient( 'nfd_chat_temp_' . \md5( $filename ), $filepath, \DAY_IN_SECONDS * 3 );

		return new \WP_REST_Response(
			array(
				'url'      => $file_url,
				'filename' => $filename,
				'name'     => $file['name'],
				'type'     => $type,
				'size'     => $file['size'],
			),
			201
		);
	}

	/**
	 * Delete a temporary uploaded file.
	 *
	 * @param \WP_REST_Request $request The REST request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function delete_temp_file( \WP_REST_Request $request ) {
		$filename = $request->get_param( 'filename' );

		$paths    = self::get_temp_upload_paths();
		$filepath = $paths['basedir'] . \sanitize_file_name( $filename );

		if ( ! \file_exists( $filepath ) ) {
			return new \WP_Error(
				'file_not_found',
				__( 'File not found.', 'nfd-editor-chat' ),
				array( 'status' => 404 )
			);
		}

		\wp_delete_file( $filepath );
		\delete_transient( 'nfd_chat_temp_' . \md5( $filename ) );

		return new \WP_REST_Response( null, 204 );
	}
}
