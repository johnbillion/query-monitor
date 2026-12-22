import { test, expect } from './utils/test-setup';
import type { QueryMonitorGlobalUtils } from './utils/query-monitor-global-utils';

const logFile = 'WP_CONTENT_DIR . "/qm-acceptance-doing-it-wrong.log"';

function restURL( hook: string ): string {
	return `/wp-json/?_qm_acceptance_group=doing_it_wrong_rest&_qm_acceptance_test=${hook}`;
}

function restMessage( hook: string ): string {
	return `This is a test doing it wrong on ${hook} during a REST request.`;
}

function clearErrorLog( globalUtils: QueryMonitorGlobalUtils ) {
	globalUtils.runWPCLICommand( `eval '@unlink( ${logFile} );'` );
}

function readErrorLog( globalUtils: QueryMonitorGlobalUtils ): string {
	return globalUtils.runWPCLICommand( `eval 'echo (string) @file_get_contents( ${logFile} );'` );
}

test.describe( 'Doing It Wrong', () => {
	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();
	} );

	test.beforeEach( async ( { QueryMonitor } ) => {
		QueryMonitor.loginOnNextVisit( 'admin', 'password' );
	} );

	test( 'Deprecated function should be handled', async ( { QueryMonitor } ) => {
		await QueryMonitor.amOnAPageThatIsDoingItWrong( 'function' );
		await QueryMonitor.seeTableRowInQMPanel( 'Doing it Wrong', {
			'Message': 'Function my_function is deprecated since version 2.0.0 with no alternative available.',
		} );
	} );
} );

// QM doesn't display doing it wrong calls in REST API responses, so it must not prevent them from being
// triggered as errors there, otherwise they're hidden everywhere including the error log.
test.describe( 'Doing It Wrong during a REST API request', () => {
	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();
	} );

	test.beforeEach( async ( { globalUtils } ) => {
		clearErrorLog( globalUtils );
	} );

	test.afterAll( async ( { globalUtils } ) => {
		clearErrorLog( globalUtils );
	} );

	test( 'Doing it wrong should be logged when logged out', async ( { page, globalUtils } ) => {
		await page.request.get( restURL( 'init' ) );
		expect( readErrorLog( globalUtils ), 'The doing it wrong error was not logged' ).toContain( restMessage( 'init' ) );
	} );

	for ( const hook of [ 'init', 'rest_api_init' ] ) {
		test( `Doing it wrong on ${hook} should be logged when the user can view QM`, async ( { page, QueryMonitor, globalUtils } ) => {
			await QueryMonitor.loginViaPage( 'admin', 'password' );
			const nonce = await ( await page.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
			await page.request.get( restURL( hook ), {
				headers: {
					'X-WP-Nonce': nonce,
				},
			} );
			expect( readErrorLog( globalUtils ), 'The doing it wrong error was not logged for a user who can view QM' ).toContain( restMessage( hook ) );
		} );
	}
} );
