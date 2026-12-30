import { test, expect } from './utils/test-setup';

test.describe( 'Web Vitals', () => {
	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();
	} );

	test( 'Page load metrics should be reported in the Web Vitals panel', async ( { page, QueryMonitor } ) => {
		await QueryMonitor.loginViaPage( 'admin', 'password', { redirectTo: '/' } );
		await QueryMonitor.openQMPanel( 'Web Vitals' );

		const rows = QueryMonitor.getVisiblePanel().locator( 'table tbody tr' );

		await expect( rows ).toHaveCount( 5 );

		for ( const metric of [ 'TTFB', 'FCP' ] ) {
			const row = rows.filter( {
				has: page.locator( 'abbr', { hasText: new RegExp( `^${ metric }$` ) } ),
			} );

			await expect( row.locator( '.qm-cell-rating' ) ).toHaveText( /^(Good|Needs Improvement|Poor)$/ );
		}
	} );
} );
