import { test, expect } from './utils/test-setup';
import type { Page } from '@playwright/test';

/**
 * Wait for Preact to flush pending renders and effects. The shortcut listener is attached in an effect.
 */
const flushEffects = ( page: Page ) => page.evaluate( () => new Promise( ( resolve ) => {
	requestAnimationFrame( () => setTimeout( resolve ) );
} ) );

test.describe( 'Keyboard Shortcut', () => {
	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();
	} );

	test( 'Shift+F12 does nothing until the shortcut is turned on', async ( {
		page,
		QueryMonitor,
	} ) => {
		await QueryMonitor.loginViaPage( 'admin', 'password', { redirectTo: '/wp-admin/' } );

		await page.locator( '#wp-admin-bar-query-monitor' ).click();
		await expect( page.locator( '#query-monitor-main' ) ).toBeVisible();
		await flushEffects( page );

		await page.keyboard.press( 'Shift+F12' );
		await flushEffects( page );

		await expect( page.locator( '#query-monitor-main' ) ).toBeVisible();
	} );

	test( 'Shift+F12 opens and closes the panel once the shortcut is turned on', async ( {
		page,
		QueryMonitor,
	} ) => {
		await QueryMonitor.loginViaPage( 'admin', 'password', { redirectTo: '/wp-admin/' } );

		await page.locator( '#wp-admin-bar-query-monitor' ).click();
		await page.getByRole( 'button', { name: 'Settings' } ).click();
		await page.locator( 'input[name="qm-keyboard-shortcut"]' ).check();

		await flushEffects( page );

		await page.keyboard.press( 'Shift+F12' );
		await expect( page.locator( '#query-monitor-main' ) ).not.toBeVisible();

		await page.keyboard.press( 'Shift+F12' );
		await expect( page.locator( '#query-monitor-main' ) ).toBeVisible();

		await page.keyboard.press( 'F12' );
		await flushEffects( page );
		await expect( page.locator( '#query-monitor-main' ) ).toBeVisible();

		await page.reload();
		await flushEffects( page );

		await page.keyboard.press( 'Shift+F12' );
		await expect( page.locator( '#query-monitor-main' ) ).not.toBeVisible();

		await page.locator( '#wp-admin-bar-query-monitor' ).click();
		await page.getByRole( 'button', { name: 'Settings' } ).click();
		await page.locator( 'input[name="qm-keyboard-shortcut"]' ).uncheck();
		await flushEffects( page );

		await page.keyboard.press( 'Shift+F12' );
		await flushEffects( page );
		await expect( page.locator( '#query-monitor-main' ) ).toBeVisible();

		await page.reload();
		await flushEffects( page );

		await page.keyboard.press( 'Shift+F12' );
		await flushEffects( page );
		await expect( page.locator( '#query-monitor-main' ) ).toBeVisible();
	} );
} );
