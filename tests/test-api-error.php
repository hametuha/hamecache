<?php
/**
 * Test handling of CloudFlare API errors.
 *
 * @package Hamecache
 */

use Hametuha\Hamecache\Option;
use Hametuha\Hamecache\Purger;

/**
 * API error test case.
 */
class ApiErrorTest extends WP_UnitTestCase {

	/**
	 * Response body which mock API returns.
	 *
	 * @var array
	 */
	protected $response = [];

	/**
	 * Set up invalid credentials and mock API.
	 */
	public function set_up() {
		parent::set_up();
		update_option( 'hamecache_mail', 'test@example.com' );
		update_option( 'hamecache_token', 'invalid-token' );
		update_option( 'hamecache_zone_id', 'invalid-zone' );
		update_option( 'hamecache_do_not_log', 1 );
		$this->response = [
			'success'  => false,
			'errors'   => [
				[
					'code'    => 6003,
					'message' => 'Invalid request headers',
				],
			],
			'messages' => [],
			'result'   => null,
		];
		add_filter( 'pre_http_request', [ $this, 'mock_api' ] );
	}

	/**
	 * Remove mock API.
	 */
	public function tear_down() {
		remove_filter( 'pre_http_request', [ $this, 'mock_api' ] );
		parent::tear_down();
	}

	/**
	 * Mock CloudFlare API.
	 *
	 * @return array
	 */
	public function mock_api() {
		return [
			'headers'  => [],
			'body'     => wp_json_encode( $this->response ),
			'response' => [
				'code'    => $this->response['success'] ? 200 : 400,
				'message' => '',
			],
			'cookies'  => [],
		];
	}

	/**
	 * Every API function returns WP_Error with the reason.
	 */
	public function test_api_functions_return_wp_error() {
		foreach ( [
			hamecache_list_zones(),
			hamecache_get_page_rules(),
			hamecache_purge( [ home_url( '/' ) ] ),
			hamecache_purge_everything(),
		] as $result ) {
			$this->assertWPError( $result );
			$this->assertStringContainsString( 'Invalid request headers', $result->get_error_message() );
		}
	}

	/**
	 * Error without details is also WP_Error.
	 */
	public function test_error_without_details() {
		$this->response = [ 'success' => false ];
		$this->assertWPError( hamecache_list_zones() );
	}

	/**
	 * Successful response is returned as is.
	 */
	public function test_success_returns_response() {
		$this->response = [
			'success' => true,
			'result'  => [ [ 'id' => 'zone' ] ],
		];
		$result         = hamecache_list_zones();
		$this->assertSame( 'zone', $result->result[0]->id );
	}

	/**
	 * Zone list displays the reason without PHP warnings.
	 */
	public function test_zone_list_displays_error() {
		ob_start();
		Option::get_instance()->zone_id_list();
		$this->assertStringContainsString( 'Invalid request headers', ob_get_clean() );
	}

	/**
	 * Setting screen displays the reason without PHP warnings.
	 */
	public function test_setting_screen_displays_error() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		wp_set_current_user( self::factory()->user->create( [ 'role' => 'administrator' ] ) );
		Option::get_instance()->add_menu();
		ob_start();
		do_action( get_plugin_page_hookname( 'hamecache', 'options-general.php' ) );
		$this->assertStringContainsString( 'Invalid request headers', ob_get_clean() );
	}

	/**
	 * "Purge Everything" does not report success on failure.
	 */
	public function test_purge_everything_reports_failure() {
		$result = Purger::get_instance()->rest_purge_everything( new WP_REST_Request( 'DELETE' ) );
		$this->assertWPError( $result );
	}
}
