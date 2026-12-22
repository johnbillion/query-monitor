import { test, expect } from './utils/test-setup';

test.describe( 'Third-Party Panel Menus', () => {
	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();
	} );

	test.beforeEach( async ( { QueryMonitor } ) => {
		QueryMonitor.loginOnNextVisit( 'admin', 'password' );
		await QueryMonitor.amOnAPageWithThirdPartyPanel();
	} );

	test.afterEach( async ( { page } ) => {
		await page.evaluate( () => localStorage.clear() );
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

	test( 'Falls back to the Overview panel when the last viewed panel is not present on the next page', async ( { page, QueryMonitor } ) => {
		await QueryMonitor.openQMPanel( 'Test Third Party' );
		await expect( page.locator( '#qm-panels' ) ).toContainText( 'Test third-party parent panel content.' );

		// The third-party panel is only registered on pages that request its acceptance group.
		await QueryMonitor.visit( '/' );

		await expect(
			page.locator( '#query-monitor-main' ),
			'QM should stay open after navigating to a page without the last viewed panel',
		).toHaveClass( /\bqm-show\b/ );
		await expect(
			page.locator( '#qm-panel-menu button[aria-selected="true"]' ),
			'The Overview panel should be selected when the last viewed panel is not present',
		).toHaveText( /^Overview/ );
		await expect(
			page.locator( '#qm-panels .qm-panel-show' ),
			'The Overview panel content should be shown when the last viewed panel is not present',
		).toContainText( 'Page Generation Time' );
	} );
} );
