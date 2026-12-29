<?php

namespace NewfoldLabs\WP\Module\EditorChat;

/**
 * ChatEditor wpunit tests (static properties and methods).
 *
 * @coversDefaultClass \NewfoldLabs\WP\Module\EditorChat\ChatEditor
 */
class ChatEditorWPUnitTest extends \lucatume\WPBrowser\TestCase\WPTestCase {

	private const CLASSIC_TEST_THEME = 'editor-chat-classic';

	private const BLOCK_TEST_THEME = 'editor-chat-block';

	/**
	 * Ensure editor capabilities for classic-theme URL tests.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		\wp_set_current_user( $admin_id );
	}

	/**
	 * Clean up globals between tests.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		unset( $_GET['referrer'], $_GET['post'], $_GET['p'] );
		$GLOBALS['pagenow'] = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulates the request.
		\set_current_screen( 'front' );
		parent::tearDown();
	}

	/**
	 * Allowed referrers include nfd-editor-chat.
	 *
	 * @return void
	 */
	public function test_allowed_referrers() {
		$ref  = new \ReflectionClass( ChatEditor::class );
		$prop = $ref->getProperty( 'allowed_referrers' );
		$prop->setAccessible( true );
		$allowed = $prop->getValue();
		$this->assertIsArray( $allowed );
		$this->assertContains( 'nfd-editor-chat', $allowed );
	}

	/**
	 * Returns custom path for nfd-editor-chat handle from load_script_translation_file.
	 *
	 * @return void
	 */
	public function test_load_script_translation_file_for_module_handle() {
		$file = ChatEditor::load_script_translation_file( '/default/path.json', 'nfd-editor-chat', 'nfd-editor-chat' );
		$this->assertStringContainsString( NFD_EDITOR_CHAT_DIR, $file );
		$this->assertStringContainsString( 'nfd-editor-chat', $file );
		$this->assertStringEndsWith( '.json', $file );
	}

	/**
	 * Returns original file for other handle from load_script_translation_file.
	 *
	 * @return void
	 */
	public function test_load_script_translation_file_for_other_handle() {
		$original = '/some/path/script.json';
		$file     = ChatEditor::load_script_translation_file( $original, 'other-handle', 'other-domain' );
		$this->assertSame( $original, $file );
	}

	/**
	 * Returns input unchanged when no current screen from add_admin_body_class (WP_Screen is final, cannot mock).
	 *
	 * @return void
	 */
	public function test_add_admin_body_class_returns_input_when_no_screen() {
		unset( $GLOBALS['current_screen'] );
		$input  = 'existing-class ';
		$result = ChatEditor::add_admin_body_class( $input );
		$this->assertSame( $input, $result );
	}

	/**
	 * Returns a string containing the original classes from add_admin_body_class.
	 *
	 * @return void
	 */
	public function test_add_admin_body_class_returns_string() {
		unset( $GLOBALS['current_screen'] );
		$input  = 'admin-body ';
		$result = ChatEditor::add_admin_body_class( $input );
		$this->assertIsString( $result );
		$this->assertStringContainsString( $input, $result );
	}

	// ── Constructor hook verification ──────────────────────────────────

	/**
	 * Constructor registers admin_enqueue_scripts hook.
	 *
	 * @return void
	 */
	public function test_constructor_registers_admin_enqueue_scripts_hook() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );

		new ChatEditor();

		$this->assertIsInt(
			has_action( 'admin_enqueue_scripts', array( ChatEditor::class, 'enqueue_site_editor_assets' ) )
		);

		wp_set_current_user( 0 );
	}

	/**
	 * Constructor registers init hook for text domain at priority 100.
	 *
	 * @return void
	 */
	public function test_constructor_registers_init_hook_for_text_domain() {
		new ChatEditor();
		$this->assertSame(
			100,
			has_action( 'init', array( ChatEditor::class, 'load_text_domain' ) )
		);
	}

	/**
	 * Constructor registers load_script_translation_file filter.
	 *
	 * @return void
	 */
	public function test_constructor_registers_load_script_translation_file_filter() {
		new ChatEditor();
		$this->assertIsInt(
			has_filter( 'load_script_translation_file', array( ChatEditor::class, 'load_script_translation_file' ) )
		);
	}

	/**
	 * Constructor registers classic-theme Site Editor redirect hook.
	 *
	 * @return void
	 */
	public function test_constructor_registers_classic_theme_redirect_hook() {
		new ChatEditor();
		$this->assertNotFalse(
			\has_action( 'load-site-editor.php', array( ChatEditor::class, 'maybe_redirect_classic_theme_chat_entry' ) )
		);
	}

	// ── enqueue_site_editor_assets guards ──────────────────────────────

	/**
	 * Does not enqueue on unrelated admin pages (e.g. post.php without a block editor screen).
	 *
	 * @return void
	 */
	public function test_enqueue_site_editor_assets_returns_early_when_not_site_editor() {
		global $pagenow;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow = 'post.php';

		ChatEditor::enqueue_site_editor_assets();

		$this->assertFalse(
			has_filter( 'admin_body_class', array( ChatEditor::class, 'add_admin_body_class' ) )
		);

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow = null;
	}

	/**
	 * Returns early when no referrer param is set.
	 *
	 * @return void
	 */
	public function test_enqueue_site_editor_assets_returns_early_when_no_referrer() {
		global $pagenow;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow = 'site-editor.php';
		unset( $_GET['referrer'] );

		// Remove any pre-existing filter so we can test cleanly.
		remove_all_filters( 'admin_body_class' );

		ChatEditor::enqueue_site_editor_assets();

		$this->assertFalse(
			has_filter( 'admin_body_class', array( ChatEditor::class, 'add_admin_body_class' ) )
		);

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow = null;
	}

	/**
	 * Returns early when referrer is not in the allowed list.
	 *
	 * @return void
	 */
	public function test_enqueue_site_editor_assets_returns_early_when_wrong_referrer() {
		global $pagenow;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow          = 'site-editor.php';
		$_GET['referrer'] = 'some-other-referrer';

		remove_all_filters( 'admin_body_class' );

		ChatEditor::enqueue_site_editor_assets();

		$this->assertFalse(
			has_filter( 'admin_body_class', array( ChatEditor::class, 'add_admin_body_class' ) )
		);

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow = null;
	}

	/**
	 * Registers admin_body_class filter when conditions are valid.
	 *
	 * @return void
	 */
	public function test_enqueue_site_editor_assets_proceeds_with_valid_conditions() {
		global $pagenow;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow          = 'site-editor.php';
		$_GET['referrer'] = 'nfd-editor-chat';

		remove_all_filters( 'admin_body_class' );

		ChatEditor::enqueue_site_editor_assets();

		$this->assertIsInt(
			has_filter( 'admin_body_class', array( ChatEditor::class, 'add_admin_body_class' ) )
		);

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow = null;
	}

	/**
	 * Adds the post-editor body class modifier on post.php block editor screens.
	 *
	 * @return void
	 */
	public function test_add_admin_body_class_adds_post_editor_modifier_on_post_screen() {
		global $pagenow;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow = 'post.php';

		$screen = \WP_Screen::get( 'post' );
		set_current_screen( $screen );

		if ( ! $screen->is_block_editor() ) {
			$this->markTestSkipped( 'Post screen is not a block editor in this WordPress version.' );
		}

		$result = ChatEditor::add_admin_body_class( 'admin ' );
		$this->assertStringContainsString( 'nfd-editor-chat-enabled', $result );
		$this->assertStringContainsString( 'nfd-editor-chat--post-editor', $result );

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$pagenow = null;
	}

	// ── get_site_context via Reflection ────────────────────────────────

	/**
	 * Returns the expected keys from get_site_context.
	 *
	 * @return void
	 */
	public function test_get_site_context_returns_expected_keys() {
		$ref = new \ReflectionMethod( ChatEditor::class, 'get_site_context' );
		$ref->setAccessible( true );
		$result = $ref->invoke( null );

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'title', $result );
		$this->assertArrayHasKey( 'description', $result );
		$this->assertArrayHasKey( 'siteType', $result );
		$this->assertArrayHasKey( 'locale', $result );
		$this->assertArrayHasKey( 'classification', $result );
	}

	/**
	 * Description falls back to bloginfo when no onboarding prompt.
	 *
	 * @return void
	 */
	public function test_get_site_context_description_fallback_to_bloginfo() {
		delete_option( 'nfd_module_onboarding_state_input' );

		$ref = new \ReflectionMethod( ChatEditor::class, 'get_site_context' );
		$ref->setAccessible( true );
		$result = $ref->invoke( null );

		$this->assertSame( get_bloginfo( 'description' ), $result['description'] );
	}

	/**
	 * Description uses onboarding prompt when present.
	 *
	 * @return void
	 */
	public function test_get_site_context_description_uses_onboarding_prompt() {
		update_option( 'nfd_module_onboarding_state_input', array( 'prompt' => 'My AI prompt' ) );

		$ref = new \ReflectionMethod( ChatEditor::class, 'get_site_context' );
		$ref->setAccessible( true );
		$result = $ref->invoke( null );

		$this->assertSame( 'My AI prompt', $result['description'] );

		delete_option( 'nfd_module_onboarding_state_input' );
	}

	/**
	 * Site type defaults to empty string when missing from onboarding.
	 *
	 * @return void
	 */
	public function test_get_site_context_site_type_defaults_to_empty_string() {
		update_option( 'nfd_module_onboarding_state_input', array( 'prompt' => 'test' ) );

		$ref = new \ReflectionMethod( ChatEditor::class, 'get_site_context' );
		$ref->setAccessible( true );
		$result = $ref->invoke( null );

		$this->assertSame( '', $result['siteType'] );

		delete_option( 'nfd_module_onboarding_state_input' );
	}

	// ── add_editor_canvas_styles ───────────────────────────────────────

	/**
	 * Constructor registers the block_editor_settings_all filter at priority 10.
	 *
	 * @return void
	 */
	public function test_constructor_registers_block_editor_settings_filter() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		wp_set_current_user( $user_id );

		new ChatEditor();

		$this->assertSame(
			10,
			has_filter( 'block_editor_settings_all', array( ChatEditor::class, 'add_editor_canvas_styles' ) )
		);

		wp_set_current_user( 0 );
	}

	/**
	 * Leaves settings untouched outside the Site Editor context.
	 *
	 * @return void
	 */
	public function test_add_editor_canvas_styles_skips_non_site_editor_context() {
		$_GET['referrer'] = 'nfd-editor-chat';
		$context          = new \WP_Block_Editor_Context( array( 'name' => 'core/edit-post' ) );
		$settings         = array( 'styles' => array() );

		$result = ChatEditor::add_editor_canvas_styles( $settings, $context );

		$this->assertSame( $settings, $result );
	}

	/**
	 * Leaves settings untouched in the Site Editor when no referrer is set.
	 *
	 * @return void
	 */
	public function test_add_editor_canvas_styles_skips_when_no_referrer() {
		unset( $_GET['referrer'] );
		$context  = new \WP_Block_Editor_Context( array( 'name' => 'core/edit-site' ) );
		$settings = array( 'styles' => array() );

		$result = ChatEditor::add_editor_canvas_styles( $settings, $context );

		$this->assertSame( $settings, $result );
	}

	/**
	 * Leaves settings untouched when the referrer is not in the allowed list.
	 *
	 * @return void
	 */
	public function test_add_editor_canvas_styles_skips_when_wrong_referrer() {
		$_GET['referrer'] = 'some-other-referrer';
		$context          = new \WP_Block_Editor_Context( array( 'name' => 'core/edit-site' ) );
		$settings         = array( 'styles' => array() );

		$result = ChatEditor::add_editor_canvas_styles( $settings, $context );

		$this->assertSame( $settings, $result );
	}

	/**
	 * Appends the rounded-corner canvas style for a valid Site Editor request.
	 *
	 * @return void
	 */
	public function test_add_editor_canvas_styles_appends_style_for_valid_request() {
		$_GET['referrer'] = 'nfd-editor-chat';
		$context          = new \WP_Block_Editor_Context( array( 'name' => 'core/edit-site' ) );
		$settings         = array( 'styles' => array( array( 'css' => '.existing{}' ) ) );

		$result = ChatEditor::add_editor_canvas_styles( $settings, $context );

		$this->assertCount( 2, $result['styles'] );

		$appended = end( $result['styles'] );
		$this->assertArrayHasKey( 'css', $appended );
		$this->assertStringContainsString( '.is-root-container', $appended['css'] );
		$this->assertStringContainsString( 'border-start-start-radius:12px', $appended['css'] );
	}

	// ── register_rest_routes ───────────────────────────────────────────

	/**
	 * Constructor registers the rest_api_init hook for route registration.
	 *
	 * @return void
	 */
	public function test_constructor_registers_rest_api_init_hook() {
		new ChatEditor();
		$this->assertIsInt(
			has_action( 'rest_api_init', array( ChatEditor::class, 'register_rest_routes' ) )
		);
	}

	/**
	 * Registers the config, upload and delete REST routes.
	 *
	 * @return void
	 */
	public function test_register_rest_routes_registers_upload_routes() {
		// Ensure the REST server exists so register_rest_route() targets it.
		$server = rest_get_server();
		ChatEditor::register_rest_routes();

		$routes = $server->get_routes();

		$this->assertArrayHasKey( '/nfd-editor-chat/v1/config', $routes );
		$this->assertArrayHasKey( '/nfd-editor-chat/v1/upload', $routes );
		$this->assertArrayHasKey(
			'/nfd-editor-chat/v1/upload/(?P<filename>[a-zA-Z0-9_\-\.]+)',
			$routes
		);
	}

	/**
	 * The constructor schedules the lazy table upgrade on init.
	 *
	 * @return void
	 */
	public function test_constructor_registers_table_upgrade_on_init() {
		$callback = array( \NewfoldLabs\WP\Module\EditorChat\Database\EditorChatTable::class, 'maybe_upgrade' );
		remove_action( 'init', $callback, 5 );
		$this->assertFalse( has_action( 'init', $callback ) );

		new ChatEditor();

		$this->assertSame( 5, has_action( 'init', $callback ) );
	}

	/**
	 * Conversation routes are registered alongside config and upload.
	 *
	 * @return void
	 */
	public function test_register_rest_routes_registers_conversation_routes() {
		global $wp_rest_server;
		$wp_rest_server = null;
		add_action( 'rest_api_init', array( ChatEditor::class, 'register_rest_routes' ) );

		$routes = rest_get_server()->get_routes();

		remove_action( 'rest_api_init', array( ChatEditor::class, 'register_rest_routes' ) );
		$wp_rest_server = null;

		$this->assertArrayHasKey( '/nfd-editor-chat/v1/conversations', $routes );
		$this->assertArrayHasKey( '/nfd-editor-chat/v1/conversations/(?P<id>\d+)', $routes );
	}

	// ── upload_temp_file ───────────────────────────────────────────────

	/**
	 * Build a WP_REST_Request carrying the given $_FILES-style payload.
	 *
	 * @param array $file File params, or null to send no file.
	 * @return \WP_REST_Request
	 */
	private function make_upload_request( $file ) {
		$request = new \WP_REST_Request( 'POST', '/nfd-editor-chat/v1/upload' );
		$request->set_file_params( null === $file ? array() : array( 'file' => $file ) );
		return $request;
	}

	/**
	 * Returns a 400 error when no file is provided.
	 *
	 * @return void
	 */
	public function test_upload_temp_file_errors_when_no_file() {
		$result = ChatEditor::upload_temp_file( $this->make_upload_request( null ) );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'no_file', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * Returns a 400 error when the upload reports an error code.
	 *
	 * @return void
	 */
	public function test_upload_temp_file_errors_when_upload_error() {
		$result = ChatEditor::upload_temp_file(
			$this->make_upload_request(
				array(
					'name'     => 'pic.png',
					'type'     => 'image/png',
					'tmp_name' => '',
					'error'    => UPLOAD_ERR_INI_SIZE,
					'size'     => 0,
				)
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'no_file', $result->get_error_code() );
	}

	/**
	 * Rejects disallowed mime types with a 400 error.
	 *
	 * @return void
	 */
	public function test_upload_temp_file_rejects_invalid_mime_type() {
		$result = ChatEditor::upload_temp_file(
			$this->make_upload_request(
				array(
					'name'     => 'evil.exe',
					'type'     => 'application/x-msdownload',
					'tmp_name' => '/tmp/whatever',
					'error'    => 0,
					'size'     => 10,
				)
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'invalid_file_type', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * An allowed mime type passes validation and reaches the move step, which
	 * fails for a non-HTTP-uploaded file and surfaces an upload_failed error.
	 *
	 * @return void
	 */
	public function test_upload_temp_file_fails_to_move_non_uploaded_file() {
		$tmp = \wp_tempnam( 'nfd-chat-test' );
		\file_put_contents( $tmp, 'data' );

		$result = ChatEditor::upload_temp_file(
			$this->make_upload_request(
				array(
					'name'     => 'note.txt',
					'type'     => 'text/plain',
					'tmp_name' => $tmp,
					'error'    => 0,
					'size'     => 4,
				)
			)
		);

		// move_uploaded_file() rejects files not received via HTTP POST.
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'upload_failed', $result->get_error_code() );
		$this->assertSame( 500, $result->get_error_data()['status'] );

		@\unlink( $tmp );
	}

	/**
	 * Accepts allowlisted extensions even when the browser reports octet-stream.
	 *
	 * @return void
	 */
	public function test_upload_temp_file_accepts_csv_with_octet_stream_mime() {
		$tmp = \wp_tempnam( 'nfd-chat-test' );
		\file_put_contents( $tmp, 'a,b' );

		$result = ChatEditor::upload_temp_file(
			$this->make_upload_request(
				array(
					'name'     => 'data.csv',
					'type'     => 'application/octet-stream',
					'tmp_name' => $tmp,
					'error'    => 0,
					'size'     => 3,
				)
			)
		);

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'upload_failed', $result->get_error_code() );

		@\unlink( $tmp );
	}

	/**
	 * Creates the temp upload directory with a guard index.php file.
	 *
	 * @return void
	 */
	public function test_ensure_temp_upload_dir_creates_directory() {
		$upload_dir = \wp_upload_dir();
		$temp_dir   = $upload_dir['basedir'] . '/' . ChatEditor::TEMP_UPLOAD_SUBDIR . '/';

		if ( \file_exists( $temp_dir ) ) {
			$temp_files = \glob( $temp_dir . '*' );
			if ( false !== $temp_files ) {
				\array_map( 'unlink', $temp_files );
			}
			\rmdir( $temp_dir );
		}

		$this->assertTrue( ChatEditor::ensure_temp_upload_dir() );
		$this->assertDirectoryExists( $temp_dir );
		$this->assertFileExists( $temp_dir . 'index.php' );
	}

	// ── delete_temp_file ───────────────────────────────────────────────

	/**
	 * Returns a 404 error when the target file does not exist.
	 *
	 * @return void
	 */
	public function test_delete_temp_file_errors_when_missing() {
		$request = new \WP_REST_Request( 'DELETE' );
		$request->set_param( 'filename', 'does-not-exist.png' );

		$result = ChatEditor::delete_temp_file( $request );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'file_not_found', $result->get_error_code() );
		$this->assertSame( 404, $result->get_error_data()['status'] );
	}

	/**
	 * Deletes an existing temp file and returns a 204 response.
	 *
	 * @return void
	 */
	public function test_delete_temp_file_removes_existing_file() {
		$upload_dir = \wp_upload_dir();
		$temp_dir   = $upload_dir['basedir'] . '/' . ChatEditor::TEMP_UPLOAD_SUBDIR . '/';
		\wp_mkdir_p( $temp_dir );

		$filename = 'deleteme.txt';
		$filepath = $temp_dir . $filename;
		\file_put_contents( $filepath, 'bye' );
		$this->assertFileExists( $filepath );

		$request = new \WP_REST_Request( 'DELETE' );
		$request->set_param( 'filename', $filename );

		$result = ChatEditor::delete_temp_file( $request );

		$this->assertInstanceOf( \WP_REST_Response::class, $result );
		$this->assertSame( 204, $result->get_status() );
		$this->assertFileDoesNotExist( $filepath );
	}

	/**
	 * Classic-theme entry URL targets post.php with referrer (not site-editor.php).
	 *
	 * @return void
	 */
	public function test_get_editor_entry_url_uses_post_editor_for_classic_theme() {
		$stylesheet = \get_stylesheet();
		\switch_theme( self::CLASSIC_TEST_THEME );
		$this->assertFalse( \wp_is_block_theme() );

		$url = ChatEditor::get_editor_entry_url();

		$this->assertStringContainsString( 'referrer=nfd-editor-chat', $url );
		$this->assertStringNotContainsString( 'site-editor.php', $url );
		$this->assertTrue(
			false !== \strpos( $url, 'post.php' ) || false !== \strpos( $url, 'post-new.php' )
		);

		\switch_theme( $stylesheet );
	}

	/**
	 * Block-theme entry URL targets site-editor.php with referrer.
	 *
	 * @return void
	 */
	public function test_get_editor_entry_url_uses_site_editor_for_block_theme() {
		$stylesheet = \get_stylesheet();
		\switch_theme( self::BLOCK_TEST_THEME );
		$this->assertTrue( \wp_get_theme( self::BLOCK_TEST_THEME )->is_block_theme() );
		$this->assertTrue( \wp_is_block_theme() );

		$url = ChatEditor::get_editor_entry_url();

		$this->assertStringContainsString( 'site-editor.php', $url );
		$this->assertStringContainsString( 'referrer=nfd-editor-chat', $url );
		$this->assertStringContainsString( 'canvas=edit', $url );

		\switch_theme( $stylesheet );
	}

	/**
	 * Classic-theme entry uses post-new.php when the user cannot edit any candidate page.
	 *
	 * @return void
	 */
	public function test_get_editor_entry_url_uses_post_new_when_user_cannot_edit_pages() {
		$stylesheet   = \get_stylesheet();
		$admin_id     = \get_current_user_id();
		$subscriber   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$front_page   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$show_on_front = \get_option( 'show_on_front' );
		$page_on_front = \get_option( 'page_on_front' );

		\update_option( 'show_on_front', 'page' );
		\update_option( 'page_on_front', $front_page );
		\switch_theme( self::CLASSIC_TEST_THEME );
		\wp_set_current_user( $subscriber );

		$url = ChatEditor::get_editor_entry_url();

		$this->assertStringContainsString( 'post-new.php', $url );
		$this->assertStringContainsString( 'post_type=page', $url );
		$this->assertStringContainsString( 'referrer=nfd-editor-chat', $url );

		\wp_set_current_user( $admin_id );
		\update_option( 'show_on_front', $show_on_front );
		\update_option( 'page_on_front', $page_on_front );
		\switch_theme( $stylesheet );
	}

	/**
	 * Filter nfd_editor_chat_classic_theme_post_id can override the opened page.
	 *
	 * @return void
	 */
	public function test_get_editor_entry_url_honors_classic_theme_post_id_filter() {
		$stylesheet = \get_stylesheet();
		$page_id    = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);

		\switch_theme( self::CLASSIC_TEST_THEME );

		$filter = static function () use ( $page_id ) {
			return $page_id;
		};
		\add_filter( 'nfd_editor_chat_classic_theme_post_id', $filter );

		$url = ChatEditor::get_editor_entry_url();

		$this->assertStringContainsString( 'post.php', $url );
		$this->assertStringContainsString( 'post=' . $page_id, $url );
		$this->assertStringContainsString( 'referrer=nfd-editor-chat', $url );

		\remove_filter( 'nfd_editor_chat_classic_theme_post_id', $filter );
		\switch_theme( $stylesheet );
	}

	/**
	 * Privacy policy page is skipped as entry unless it is the static front page.
	 *
	 * @return void
	 */
	public function test_get_editor_entry_url_skips_privacy_policy_when_not_front_page() {
		$stylesheet = \get_stylesheet();
		$privacy    = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Privacy',
			)
		);
		$editable   = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Sample',
			)
		);

		\update_option( 'wp_page_for_privacy_policy', $privacy );
		\update_option( 'show_on_front', 'page' );
		\update_option( 'page_on_front', $privacy );

		\switch_theme( self::CLASSIC_TEST_THEME );

		$url = ChatEditor::get_editor_entry_url();

		$this->assertStringContainsString( 'post=' . $privacy, $url );

		\update_option( 'page_on_front', 0 );
		\update_option( 'show_on_front', 'posts' );
		\wp_update_post(
			array(
				'ID'                => $editable,
				'post_modified'     => \current_time( 'mysql' ),
				'post_modified_gmt' => \current_time( 'mysql', true ),
			)
		);

		$url = ChatEditor::get_editor_entry_url();

		$this->assertStringContainsString( 'post=' . $editable, $url );
		$this->assertStringNotContainsString( 'post=' . $privacy, $url );

		\switch_theme( $stylesheet );
	}

	/**
	 * Redirect hook is a no-op on block themes.
	 *
	 * @return void
	 */
	public function test_maybe_redirect_classic_theme_chat_entry_noop_on_block_theme() {
		$stylesheet       = \get_stylesheet();
		$_GET['referrer'] = 'nfd-editor-chat';
		\switch_theme( self::BLOCK_TEST_THEME );

		ChatEditor::maybe_redirect_classic_theme_chat_entry();

		$this->assertTrue( true );

		unset( $_GET['referrer'] );
		\switch_theme( $stylesheet );
	}

	/**
	 * Redirect hook returns early without referrer.
	 *
	 * @return void
	 */
	public function test_maybe_redirect_classic_theme_chat_entry_skips_without_referrer() {
		$stylesheet = \get_stylesheet();
		unset( $_GET['referrer'] );
		\switch_theme( self::CLASSIC_TEST_THEME );

		ChatEditor::maybe_redirect_classic_theme_chat_entry();

		$this->assertTrue( true );

		\switch_theme( $stylesheet );
	}

	/**
	 * Redirect hook returns early for users without editor capability.
	 *
	 * @return void
	 */
	public function test_maybe_redirect_classic_theme_chat_entry_skips_for_non_editor_user() {
		$stylesheet       = \get_stylesheet();
		$admin_id         = \get_current_user_id();
		$subscriber       = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$_GET['referrer'] = 'nfd-editor-chat';

		\switch_theme( self::CLASSIC_TEST_THEME );
		\wp_set_current_user( $subscriber );

		ChatEditor::maybe_redirect_classic_theme_chat_entry();

		$this->assertTrue( true );

		\wp_set_current_user( $admin_id );
		unset( $_GET['referrer'] );
		\switch_theme( $stylesheet );
	}

	/**
	 * Redirect hook ignores unknown referrer values.
	 *
	 * @return void
	 */
	public function test_maybe_redirect_classic_theme_chat_entry_skips_for_invalid_referrer() {
		$stylesheet       = \get_stylesheet();
		$_GET['referrer'] = 'not-allowed';
		\switch_theme( self::CLASSIC_TEST_THEME );

		ChatEditor::maybe_redirect_classic_theme_chat_entry();

		$this->assertTrue( true );

		unset( $_GET['referrer'] );
		\switch_theme( $stylesheet );
	}

	/**
	 * Classic themes with chat referrer redirect to the post editor entry URL.
	 *
	 * @return void
	 */
	public function test_maybe_redirect_classic_theme_chat_entry_redirects_to_post_editor() {
		$stylesheet       = \get_stylesheet();
		$_GET['referrer'] = 'nfd-editor-chat';
		\switch_theme( self::CLASSIC_TEST_THEME );

		$caught_location = '';
		$throw_on_redirect = static function ( $location ) use ( &$caught_location ) {
			$caught_location = $location;
			throw new \RuntimeException( 'redirect' );
		};
		\add_filter( 'wp_redirect', $throw_on_redirect, 10, 1 );

		try {
			ChatEditor::maybe_redirect_classic_theme_chat_entry();
			$this->fail( 'Expected redirect.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'redirect', $e->getMessage() );
		} catch ( \Throwable $e ) {
			$this->assertNotEmpty( $caught_location, $e->getMessage() );
		}

		$this->assertStringContainsString( 'referrer=nfd-editor-chat', $caught_location );
		$this->assertTrue(
			false !== \strpos( $caught_location, 'post.php' )
			|| false !== \strpos( $caught_location, 'post-new.php' )
		);

		\remove_filter( 'wp_redirect', $throw_on_redirect );
		unset( $_GET['referrer'] );
		\switch_theme( $stylesheet );
	}

	/**
	 * Set up a classic theme with a static front page and a second page.
	 *
	 * @param array $args Overrides for the second post.
	 * @return int[] Front page ID and second post ID.
	 */
	private function create_classic_theme_pages( $args = array() ) {
		\switch_theme( self::CLASSIC_TEST_THEME );

		$page  = array(
			'post_type'   => 'page',
			'post_status' => 'publish',
		);
		$front = self::factory()->post->create( $page );
		$other = self::factory()->post->create( \array_merge( $page, $args ) );

		\update_option( 'show_on_front', 'page' );
		\update_option( 'page_on_front', $front );

		return array( $front, $other );
	}

	/**
	 * Simulate an admin request.
	 *
	 * @param string $page  Admin page file.
	 * @param array  $query Query parameters.
	 * @return void
	 */
	private function set_admin_request( $page, $query = array() ) {
		\set_current_screen( 'edit-page' );
		$GLOBALS['pagenow'] = $page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulates the request.
		foreach ( $query as $key => $value ) {
			$_GET[ $key ] = $value;
		}
	}

	/**
	 * Assert which post the entry URL opens.
	 *
	 * @param int    $post_id Expected post ID.
	 * @param string $url     URL to check, defaults to the entry URL.
	 * @return void
	 */
	private function assert_opens_post( $post_id, $url = '' ) {
		$url = $url ? $url : ChatEditor::get_editor_entry_url();
		\wp_parse_str( (string) \wp_parse_url( $url, PHP_URL_QUERY ), $query );

		$this->assertStringContainsString( '/post.php?', $url );
		$this->assertSame( (string) $post_id, $query['post'] );
		$this->assertSame( 'nfd-editor-chat', $query['referrer'] );
	}

	/**
	 * Classic-theme entry opens the page being edited, including drafts.
	 *
	 * @return void
	 */
	public function test_classic_entry_opens_page_being_edited() {
		list( , $draft ) = $this->create_classic_theme_pages( array( 'post_status' => 'draft' ) );
		$this->set_admin_request( 'post.php', array( 'post' => (string) $draft ) );

		$this->assert_opens_post( $draft );
	}

	/**
	 * Classic-theme entry opens the page being viewed on the front end.
	 *
	 * @return void
	 */
	public function test_classic_entry_opens_page_being_viewed() {
		list( , $other ) = $this->create_classic_theme_pages();
		$this->go_to( \get_permalink( $other ) );

		$this->assert_opens_post( $other );
	}

	/**
	 * Privacy policy page opens when it is the page being edited.
	 *
	 * @return void
	 */
	public function test_classic_entry_opens_privacy_page_being_edited() {
		list( , $privacy ) = $this->create_classic_theme_pages();
		\update_option( 'wp_page_for_privacy_policy', $privacy );
		$this->set_admin_request( 'post.php', array( 'post' => (string) $privacy ) );

		$this->assert_opens_post( $privacy );
	}

	/**
	 * Classic-theme entry falls back to the front page when the request has no usable post.
	 *
	 * @dataProvider unusable_requests
	 *
	 * @param string $page  Admin page file.
	 * @param array  $query Query parameters.
	 * @return void
	 */
	public function test_classic_entry_falls_back_to_front_page( $page, $query ) {
		list( $front ) = $this->create_classic_theme_pages();
		$this->set_admin_request( $page, $query );

		$this->assert_opens_post( $front );
	}

	/**
	 * Requests that do not identify an editable post.
	 *
	 * @return array[]
	 */
	public function unusable_requests() {
		return array(
			'dashboard'         => array( 'index.php', array() ),
			'missing post'      => array( 'post.php', array( 'post' => '99999999' ) ),
			'array post'        => array( 'post.php', array( 'post' => array( '1' ) ) ),
			'site editor root'  => array( 'site-editor.php', array( 'p' => '/' ) ),
			'site editor other' => array( 'site-editor.php', array( 'p' => '/wp_template/theme//home' ) ),
		);
	}

	/**
	 * Posts the chat cannot run on, or that are trashed, are not opened.
	 *
	 * @return void
	 */
	public function test_classic_entry_skips_trashed_and_non_block_editor_posts() {
		list( $front, $other ) = $this->create_classic_theme_pages();
		$this->set_admin_request( 'post.php', array( 'post' => (string) $other ) );

		$disable = static function ( $use_block_editor, $post ) use ( $other ) {
			return $post->ID === $other ? false : $use_block_editor;
		};
		\add_filter( 'use_block_editor_for_post', $disable, 10, 2 );
		$this->assert_opens_post( $front );
		\remove_filter( 'use_block_editor_for_post', $disable, 10 );

		$this->assert_opens_post( $other );
		\wp_trash_post( $other );
		$this->assert_opens_post( $front );
	}

	/**
	 * The host filter still wins over the current page.
	 *
	 * @return void
	 */
	public function test_classic_entry_filter_wins_over_current_page() {
		list( $front, $other ) = $this->create_classic_theme_pages();
		$this->set_admin_request( 'post.php', array( 'post' => (string) $other ) );

		$filter = static function () use ( $front ) {
			return $front;
		};
		\add_filter( 'nfd_editor_chat_classic_theme_post_id', $filter );
		$this->assert_opens_post( $front );
		\remove_filter( 'nfd_editor_chat_classic_theme_post_id', $filter );
	}

	/**
	 * Site Editor page links redirect to the requested page on classic themes.
	 *
	 * @return void
	 */
	public function test_classic_redirect_keeps_requested_page() {
		list( , $other ) = $this->create_classic_theme_pages();
		$this->set_admin_request(
			'site-editor.php',
			array(
				'p'        => '/page/' . $other,
				'referrer' => 'nfd-editor-chat',
			)
		);

		$location = '';
		$capture  = static function ( $redirect ) use ( &$location ) {
			$location = $redirect;
			throw new \RuntimeException( 'redirect' );
		};
		\add_filter( 'wp_redirect', $capture );

		try {
			ChatEditor::maybe_redirect_classic_theme_chat_entry();
			$this->fail( 'Expected redirect.' );
		} catch ( \RuntimeException $e ) {
			$this->assertSame( 'redirect', $e->getMessage() );
		}

		$this->assert_opens_post( $other, $location );
	}
}
