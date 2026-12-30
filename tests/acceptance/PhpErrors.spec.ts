import { test, expect } from './utils/test-setup';

test.describe( 'PHP Errors', () => {
	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();
	} );

	test.beforeEach( async ( { QueryMonitor } ) => {
		QueryMonitor.loginOnNextVisit( 'admin', 'password' );
	} );

	test( 'Warning should be handled', async ( { QueryMonitor } ) => {
		await QueryMonitor.amOnAPageThatTriggersPhpError( 'warning' );
		await QueryMonitor.seeQMMenuWithWarning();
		await QueryMonitor.seeQMSubMenuItemWithText( 'php_errors', 'PHP Errors' );
		await QueryMonitor.seeQMSubMenuItemWithBadge( 'php_errors', 'warning', '1' );
		await QueryMonitor.seeInQMPanel( 'PHP Errors', 'This is a test warning' );
	} );

	test( 'Notice should be handled', async ( { QueryMonitor } ) => {
		await QueryMonitor.amOnAPageThatTriggersPhpError( 'notice' );
		await QueryMonitor.seeQMMenuWithNotice();
		await QueryMonitor.seeQMSubMenuItemWithText( 'php_errors', 'PHP Errors' );
		await QueryMonitor.seeQMSubMenuItemWithBadge( 'php_errors', 'notice', '1' );
		await QueryMonitor.seeInQMPanel( 'PHP Errors', 'This is a test notice' );
	} );

	test( 'Suppressed warning should be handled', async ( { QueryMonitor } ) => {
		await QueryMonitor.amOnAPageThatTriggersSuppressedPhpError( 'warning' );
		await QueryMonitor.seeQMMenu();
		await QueryMonitor.seeInQMPanel( 'PHP Errors', 'Warning (suppressed)' );
		await QueryMonitor.seeInQMPanel( 'PHP Errors', 'This is a test suppressed warning' );
	} );

	test( 'Suppressed notice should be handled', async ( { QueryMonitor } ) => {
		await QueryMonitor.amOnAPageThatTriggersSuppressedPhpError( 'notice' );
		await QueryMonitor.seeQMMenu();
		await QueryMonitor.seeInQMPanel( 'PHP Errors', 'Notice (suppressed)' );
		await QueryMonitor.seeInQMPanel( 'PHP Errors', 'This is a test suppressed notice' );
	} );

	test( 'Assortment of errors should be handled', async ( { QueryMonitor } ) => {
		await QueryMonitor.amOnAPageThatTriggersPhpError( 'buffet' );
		await QueryMonitor.seeQMMenuWithWarning();
		await QueryMonitor.seeQMSubMenuItemWithText( 'php_errors', 'PHP Errors' );
		await QueryMonitor.seeQMSubMenuItemWithBadge( 'php_errors', 'warning', '3' );
		await QueryMonitor.seeQMSubMenuItemWithBadge( 'php_errors', 'notice', '1' );
		await QueryMonitor.seeInQMPanel( 'PHP Errors', 'This is a single test warning' );
		await QueryMonitor.seeInQMPanel( 'PHP Errors', 'This is a repeated test warning' );
		await QueryMonitor.seeInQMPanel( 'PHP Errors', 'This is a test notice' );
	} );

	// QM sends PHP errors in response headers for Ajax requests and redirects. The nginx server in the test
	// environment uses its default `fastcgi_buffer_size` of one memory page, as do many production proxies, so
	// these tests rely on that config to detect headers that are too large.
	test.describe( 'Many errors', () => {
		const message = 'response headers sent by QM for PHP errors should fit within the proxy\'s header buffer';

		test( 'Ajax request should succeed', async ( { page, QueryMonitor } ) => {
			await QueryMonitor.loginViaPage( 'admin', 'password' );
			const response = await page.request.get( '/wp-admin/admin-ajax.php?action=qm_test&_qm_acceptance_group=php_errors&_qm_acceptance_test=many' );
			expect( response.status(), message ).toBe( 200 );
		} );

		test( 'Redirect should succeed', async ( { page, QueryMonitor } ) => {
			await QueryMonitor.loginViaPage( 'admin', 'password' );
			const response = await page.request.get( '/wp-admin/?_qm_acceptance_group=php_errors&_qm_acceptance_test=many', {
				maxRedirects: 0,
			} );
			expect( response.status(), message ).toBe( 302 );
		} );
	} );
} );
