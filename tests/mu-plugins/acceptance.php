<?php

// The autofocus timer on wp-login.php races Playwright filling in the login form.
add_filter( 'enable_login_autofocus', '__return_false' );

// Update checks and other requests to wordpress.org are blocking and their speed depends on the network, so they're
// short-circuited. Core saves the update transients before making the request, so they aren't retried.
add_filter( 'pre_http_request', function( $pre, array $args, string $url ) {
	$host = wp_parse_url( $url, PHP_URL_HOST );

	if ( is_string( $host ) && preg_match( '#(^|\.)wordpress\.org$#', $host ) ) {
		return new WP_Error( 'qm_acceptance_blocked', 'Requests to wordpress.org are blocked during the acceptance tests.' );
	}

	return $pre;
}, 10, 3 );

// The first front-end request after an install inserts a fallback navigation post, which can exceed the default
// slow query threshold on a slow runner and cause the admin bar menu to show a notice.
define( 'QM_DB_EXPENSIVE', 0.2 );

if ( isset( $_GET['_qm_acceptance_group'] ) && 'fatal_errors' === $_GET['_qm_acceptance_group'] ) {
	// Log to a file that the tests can read via WP-CLI, which runs in a separate container.
	ini_set( 'log_errors', '1' );
	ini_set( 'error_log', WP_CONTENT_DIR . '/qm-acceptance-fatal.log' );

	// This has to happen before QM reads the value when its error handler is set up.
	if ( isset( $_GET['_qm_acceptance_display_errors'] ) ) {
		ini_set( 'display_errors', $_GET['_qm_acceptance_display_errors'] );
	}
}

if ( isset( $_GET['_qm_acceptance_group'] ) && 'doing_it_wrong_rest' === $_GET['_qm_acceptance_group'] ) {
	// Log to a file that the tests can read via WP-CLI, which runs in a separate container.
	ini_set( 'log_errors', '1' );
	ini_set( 'display_errors', '0' );
	ini_set( 'error_log', WP_CONTENT_DIR . '/qm-acceptance-doing-it-wrong.log' );

	// CI runs with WP_DEBUG off on PHP 8.1+, which stops `_doing_it_wrong()` from triggering an error at all.
	// This applies the same `doing_it_wrong_trigger_error` check that core does when WP_DEBUG is on.
	if ( ! WP_DEBUG ) {
		error_reporting( E_ALL );

		add_action( 'doing_it_wrong_run', function( $function_name, $message, $version ) {
			if ( apply_filters( 'doing_it_wrong_trigger_error', true, $function_name, $message, $version ) ) {
				trigger_error( "Function {$function_name} was called incorrectly. {$message}", E_USER_NOTICE );
			}
		}, 10, 3 );
	}
}

add_action( 'init', function() {
	if ( ! isset( $_GET['_qm_acceptance_group'], $_GET['_qm_acceptance_test'] ) ) {
		return;
	}

	switch ( $_GET['_qm_acceptance_group'] ) {
		case 'doing_it_wrong':
			switch ( $_GET['_qm_acceptance_test'] ) {
				case 'function':
					_deprecated_function( 'my_function', '2.0.0' );
					break;
				default:
					throw new \InvalidArgumentException( 'Unknown test: ' . $_GET['_qm_acceptance_test'] );
					break;
			}
			break;
		case 'doing_it_wrong_rest':
			switch ( $_GET['_qm_acceptance_test'] ) {
				case 'init':
					// `REST_REQUEST` isn't defined until after `init`.
					_doing_it_wrong( 'my_function', 'This is a test doing it wrong on init during a REST request.', '2.0.0' );
					break;
				case 'rest_api_init':
					// Priority 1 runs before core's `rest_api_default_filters()` suppresses doing it wrong
					// errors itself, so any suppression here comes from QM.
					add_action( 'rest_api_init', function() {
						_doing_it_wrong( 'my_function', 'This is a test doing it wrong on rest_api_init during a REST request.', '2.0.0' );
					}, 1 );
					break;
				default:
					throw new \InvalidArgumentException( 'Unknown test: ' . $_GET['_qm_acceptance_test'] );
					break;
			}
			break;
		case 'php_errors':
			switch ( $_GET['_qm_acceptance_test'] ) {
				case 'warning':
					trigger_error( 'This is a test warning', E_USER_WARNING );
					break;
				case 'notice':
					trigger_error( 'This is a test notice', E_USER_NOTICE );
					break;
				case 'suppressed-warning':
					@trigger_error( 'This is a test suppressed warning', E_USER_WARNING );
					break;
				case 'suppressed-notice':
					@trigger_error( 'This is a test suppressed notice', E_USER_NOTICE );
					break;
				case 'buffet':
					trigger_error( 'This is a single test warning', E_USER_WARNING );
					_trigger_warning();
					_trigger_warning();
					trigger_error( 'This is a test notice', E_USER_NOTICE );
					@trigger_error( 'This is a test suppressed warning', E_USER_WARNING );
					@trigger_error( 'This is a test suppressed notice', E_USER_NOTICE );
					break;
				default:
					throw new \InvalidArgumentException( 'Unknown test: ' . $_GET['_qm_acceptance_test'] );
					break;
			}
			break;
		case 'fatal_errors':
			switch ( $_GET['_qm_acceptance_test'] ) {
				case 'uncaught':
					// Fatals from mu-plugins are never attributed to a plugin or theme, so this
					// reaches core's fatal error handler without triggering recovery mode.
					throw new \Error( 'This is a test fatal error' );
				case 'uncaught-rest':
					// `REST_REQUEST` isn't defined until after `init`.
					add_action( 'rest_api_init', function() {
						throw new \Error( 'This is a test fatal error' );
					} );
					break;
				default:
					throw new \InvalidArgumentException( 'Unknown test: ' . $_GET['_qm_acceptance_test'] );
					break;
			}
			break;
		case 'guzzle_requests':
			// Guzzle is a dev dependency, which QM's own autoloader doesn't load.
			require_once WP_PLUGIN_DIR . '/query-monitor/vendor/autoload.php';

			if ( ! class_exists( 'GuzzleHttp\Client' ) ) {
				throw new \Exception( 'Guzzle not available' );
			}

			switch ( $_GET['_qm_acceptance_test'] ) {
				case 'successful_request':
					// Create mock handler with a successful JSON response
					$mock = new \GuzzleHttp\Handler\MockHandler(
						[
							new \GuzzleHttp\Psr7\Response(
								200,
								[
									'Content-Type' => 'application/json',
								],
								json_encode(
									[
										'foo' => 'bar',
									]
								)
							),
						]
					);

					$stack = \GuzzleHttp\HandlerStack::create( $mock );
					$stack->push( QM_Collector_HTTP::guzzle_middleware() );
					$client = new \GuzzleHttp\Client( [ 'handler' => $stack ] );
					$client->get( 'https://example.org/json' );
					break;
				case 'error_request':
					// Create mock handler with a 404 response
					$mock = new \GuzzleHttp\Handler\MockHandler(
						[
							new \GuzzleHttp\Psr7\Response(
								404,
								[
									'Content-Type' => 'text/html',
								],
								'<!DOCTYPE HTML PUBLIC "-//W3C//DTD HTML 3.2 Final//EN">
									<title>404 Not Found</title>
									<h1>Not Found</h1>
									<p>The requested URL was not found on the server.</p>'
							),
						]
					);

					$stack = \GuzzleHttp\HandlerStack::create( $mock );
					$stack->push( QM_Collector_HTTP::guzzle_middleware() );
					$client = new \GuzzleHttp\Client( [ 'handler' => $stack ] );
					try {
						$client->get( 'https://example.org/status/404' );
					} catch ( \GuzzleHttp\Exception\ClientException $e ) {
						// Expected 404 error
					}
					break;
				default:
					throw new \InvalidArgumentException( 'Unknown test: ' . $_GET['_qm_acceptance_test'] );
					break;
			}
			break;
		case 'callback_types':
			switch ( $_GET['_qm_acceptance_test'] ) {
				case 'function':
					// Regular function callback
					add_action( 'qm_test_hook', '__return_true' );
					do_action( 'qm_test_hook' );
					break;
				case 'method':
					// Object method callback
					$obj = new class {
						public function test_method() {
							return true;
						}
					};
					add_action( 'qm_test_hook', [ $obj, 'test_method' ] );
					do_action( 'qm_test_hook' );
					break;
				case 'static_method':
					// Static method callback - create our own test class
					if ( ! class_exists( 'QM_Test_Static_Class' ) ) {
						class QM_Test_Static_Class {
							public static function test_static_method() {
								return 'static test result';
							}
						}
					}
					add_action( 'qm_test_hook', [ 'QM_Test_Static_Class', 'test_static_method' ] );
					do_action( 'qm_test_hook' );
					break;
				case 'closure':
					// Closure callback
					add_action( 'qm_test_hook', function() {
						// Test closure for acceptance testing
						return 'test closure result';
					} );
					do_action( 'qm_test_hook' );
					break;
				case 'invokable':
					// Invokable object callback
					add_action( 'qm_test_hook', new class {
						public function __invoke() {
							return 'invokable result';
						}
					} );
					do_action( 'qm_test_hook' );
					break;
				default:
					throw new \InvalidArgumentException( 'Unknown test: ' . $_GET['_qm_acceptance_test'] );
					break;
			}
			break;
		case 'enqueued_scripts':
			switch ( $_GET['_qm_acceptance_test'] ) {
				case 'script-modules':
					if ( ! function_exists( 'wp_register_script_module' ) ) {
						throw new \DomainException( 'Script modules are not supported in this version of WordPress' );
					}

					wp_register_script_module( 'qm-test-bottom', home_url( 'qm-test-bottom.js' ), [], '3', [ 'type' => 'module' ] );
					wp_register_script_module( 'qm-test-middle', home_url( 'qm-test-middle.js' ), ['qm-test-bottom'], '2', [ 'type' => 'module' ] );
					wp_enqueue_script_module( 'qm-test-top', home_url( 'qm-test-module.js' ), ['qm-test-middle'], '1', [ 'type' => 'module' ] );
					break;
				case 'footer-only':
					add_action( 'wp_enqueue_scripts', function() {
						wp_enqueue_script( 'qm-test-footer', home_url( 'qm-test-footer.js' ), [], '1.0', true );
					} );
					break;
				case 'protocol-relative':
					add_action( 'wp_enqueue_scripts', function() {
						// A protocol-relative URL on the current host so it's neither broken nor flagged as insecure.
						$host = wp_parse_url( home_url(), PHP_URL_HOST );
						$port = wp_parse_url( home_url(), PHP_URL_PORT );
						$src = '//' . $host . ( $port ? ':' . $port : '' ) . '/qm-test-protocol-relative.js';
						wp_enqueue_script( 'qm-test-protocol-relative', $src, [], '1.0' );
					} );
					break;
				case 'no-src':
					add_action( 'wp_enqueue_scripts', function() {
						// A script registered with a boolean false src, used only to bundle dependencies (like jquery).
						wp_register_script( 'qm-test-no-src-dep', home_url( 'qm-test-no-src-dep.js' ), [], '1.0' );
						wp_register_script( 'qm-test-no-src', false, [ 'qm-test-no-src-dep' ], '1.0' );
						wp_enqueue_script( 'qm-test-no-src' );
					} );
					break;
				case 'missing-dependency':
					add_action( 'wp_enqueue_scripts', function() {
						// Enqueue a script that depends on a handle that was never registered.
						wp_enqueue_script( 'qm-test-missing-dep', home_url( 'qm-test-missing-dep.js' ), [ 'qm-nonexistent-dependency' ], '1.0' );
					} );
					break;
				case 'with-size':
					add_action( 'wp_enqueue_scripts', function() {
						// Enqueue a script pointing at a real core file so the browser actually loads
						// it and reports a transfer size via the Performance Resource Timing API.
						wp_enqueue_script( 'qm-test-with-size', includes_url( 'js/wp-embed.min.js' ), [], '1.0', true );
					} );
					break;
				default:
					throw new \InvalidArgumentException( 'Unknown test: ' . $_GET['_qm_acceptance_test'] );
					break;
			}
			break;
		case 'db_queries':
			switch ( $_GET['_qm_acceptance_test'] ) {
				case 'non_utf8':
					global $wpdb;

					// Insert binary IP address data which produces non-UTF8
					// bytes in the logged SQL queries. This tests that QM can
					// gracefully encode the query data as JSON.
					$table = $wpdb->prefix . 'qm_binary_ip_test';

					$wpdb->query(
						"CREATE TABLE IF NOT EXISTS `{$table}` (
							`ip` varbinary(16) NOT NULL
						);"
					);

					$wpdb->insert(
						$table,
						array(
							'ip' => inet_pton( '192.168.1.0' ),
						),
						array( '%s' )
					);

					$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
					break;
				case 'duplicate':
					global $wpdb;

					// Run an identical query more than once to trigger the
					// duplicate query detection.
					$wpdb->query( "SELECT 123 FROM {$wpdb->posts}" );
					$wpdb->query( "SELECT 123 FROM {$wpdb->posts}" );
					break;
				case 'cleared':
					add_action( 'shutdown', function() {
						$GLOBALS['wpdb']->queries = array();
					}, 8 );
					break;
				default:
					throw new \InvalidArgumentException( 'Unknown test: ' . $_GET['_qm_acceptance_test'] );
					break;
			}
			break;
		case 'redirects':
			$target = home_url( '/?qm_redirected=1' );

			switch ( $_GET['_qm_acceptance_test'] ) {
				case 'init':
					wp_redirect( $target );
					exit;
				case 'parse_request':
					add_action( 'parse_request', function() use ( $target ) {
						wp_redirect( $target );
						exit;
					} );
					break;
				case 'template_redirect':
					add_action( 'template_redirect', function() use ( $target ) {
						wp_redirect( $target );
						exit;
					}, 1 );
					break;
				default:
					throw new \InvalidArgumentException( 'Unknown test: ' . $_GET['_qm_acceptance_test'] );
					break;
			}
			break;
		default:
			throw new \InvalidArgumentException( 'Unknown group: ' . $_GET['_qm_acceptance_group'] );
			break;
	}
} );

function _trigger_warning() {
	trigger_error( 'This is a repeated test warning', E_USER_WARNING );
}
