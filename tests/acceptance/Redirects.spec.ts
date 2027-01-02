import { test, expect } from './utils/test-setup';

const traceHeader = 'x-qm-redirects-redirect-trace';

test.describe( 'Redirects', () => {
	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();
	} );

	test.beforeEach( async ( { QueryMonitor } ) => {
		await QueryMonitor.loginViaPage( 'admin', 'password' );
	} );

	const cases = [
		{ name: 'during template_redirect on the front end', hook: 'template_redirect' },
		{ name: 'during parse_request on the front end', hook: 'parse_request' },
		{ name: 'during init on the front end', hook: 'init' },
	];

	for ( const { name, hook } of cases ) {
		test( `Redirect trace header is sent for a redirect ${ name }`, async ( { page } ) => {
			const response = await page.request.get( `/?_qm_acceptance_group=redirects&_qm_acceptance_test=${ hook }`, {
				maxRedirects: 0,
			} );

			expect( response.status(), 'The fixture should have performed a redirect' ).toBe( 302 );
			expect(
				response.headers()[ traceHeader ],
				`The ${ traceHeader } header should be sent for a redirect during ${ hook }`,
			).toBeTruthy();
		} );
	}

	test( 'Redirect trace header is sent for a core canonical redirect', async ( { page } ) => {
		const response = await page.request.get( '/index.php', {
			maxRedirects: 0,
		} );

		expect( response.status(), 'Core should have performed a canonical redirect' ).toBe( 301 );
		expect(
			response.headers()[ traceHeader ],
			`The ${ traceHeader } header should be sent for a canonical redirect`,
		).toBeTruthy();
	} );
} );
