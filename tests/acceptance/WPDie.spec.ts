import { test, expect } from './utils/test-setup';

test.describe( 'wp_die()', () => {
	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();
	} );

	test( 'Query Monitor panel should be contained within the error page box', async ( { page, QueryMonitor } ) => {
		await QueryMonitor.loginViaPage( 'admin', 'password' );

		// Core calls wp_die() for an unknown admin page.
		await page.goto( '/wp-admin/admin.php?page=qm-does-not-exist' );
		await expect( page.locator( 'body#error-page #query-monitor' ) ).toContainText( 'Call stack:' );

		const panelBox = await page.locator( '#query-monitor' ).boundingBox();
		const bodyBox = await page.locator( 'body' ).boundingBox();

		expect(
			panelBox!.y + panelBox!.height,
			'Bottom of #query-monitor should not extend below the bottom of the error page box'
		).toBeLessThanOrEqual( bodyBox!.y + bodyBox!.height );
		expect(
			panelBox!.x + panelBox!.width,
			'Right edge of #query-monitor should not extend past the error page box'
		).toBeLessThanOrEqual( bodyBox!.x + bodyBox!.width );
	} );
} );
