import { test, expect } from './utils/test-setup';

test.describe( 'Third-Party Panel Menus', () => {
	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();
	} );

	test.beforeEach( async ( { QueryMonitor } ) => {
		QueryMonitor.loginOnNextVisit( 'admin', 'password' );
		await QueryMonitor.amOnAPageWithThirdPartyPanel();
	} );

	test( 'Third-party top-level menu appears and its panel content is accessible', async ( { page, QueryMonitor } ) => {
		await QueryMonitor.openQMPanel( 'Test Third Party' );
		await expect( page.locator( '#qm-panels' ) ).toContainText( 'Test third-party parent panel content.' );
	} );

	test( 'Third-party child sub-menu appears and its panel content is accessible', async ( { page, QueryMonitor } ) => {
		await QueryMonitor.openQMPanel( 'Test Third Party' );

		// The child menu item should be visible as a nested item under the parent
		const childButton = page.locator( '#qm-panel-menu li li button' ).filter( {
			hasText: 'Test Child Panel',
		} );
		await expect( childButton ).toBeVisible();

		// Click the child and verify its panel content
		await childButton.click();
		await expect( page.locator( '#qm-panels' ) ).toContainText( 'Test third-party child panel content.' );
	} );
} );

test.describe( 'Third-Party Child of Overview Menu', () => {
	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();
	} );

	test( 'Third-party child menu item can be added under Overview', async ( { page, QueryMonitor } ) => {
		const pageErrors: string[] = [];
		page.on( 'pageerror', ( error ) => pageErrors.push( error.message ) );

		QueryMonitor.loginOnNextVisit( 'admin', 'password' );
		await QueryMonitor.amOnAPageWithPanelMenu( 'overview-child' );
		await page.waitForLoadState( 'load' );

		expect( pageErrors, 'Adding a child to the Overview menu should not throw a JS error' ).toEqual( [] );

		await QueryMonitor.openQMPanel( 'Overview' );

		const overviewItem = page.locator( '#qm-panel-menu li' ).filter( {
			has: page.locator( ':scope > button', { hasText: /^Overview/ } ),
		} );
		await expect(
			overviewItem.locator( 'li button', { hasText: 'Test Overview Child' } ),
			'Child menu item should be nested under Overview',
		).toBeVisible();
		await expect(
			page.locator( '#wp-admin-bar-query-monitor' ),
			'Adding a child to the Overview menu should not trigger a PHP error',
		).not.toHaveClass( /qm-warning|qm-error/ );
	} );
} );
