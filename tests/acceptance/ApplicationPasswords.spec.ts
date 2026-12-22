import { test, expect } from './utils/test-setup';

// Application passwords are only accepted once REST_REQUEST is defined, which happens after `init`.
test.describe( 'REST API with application passwords', () => {
	const route = '/?_qm_acceptance_group=application_passwords&rest_route=/wp/v2/users/me';
	let auth: string;
	let uuid: string;

	test.beforeAll( async ( { globalUtils } ) => {
		globalUtils.installWordPress();

		const created = JSON.parse( globalUtils.runWPCLICommand(
			`eval 'list( $password, $item ) = WP_Application_Passwords::create_new_application_password( 1, array( "name" => "qm-acceptance" ) ); echo wp_json_encode( array( "password" => $password, "uuid" => $item["uuid"] ) );'`
		) );

		uuid = created.uuid;
		auth = 'Basic ' + Buffer.from( `admin:${ created.password }` ).toString( 'base64' );
	} );

	test.afterAll( async ( { globalUtils } ) => {
		if ( uuid ) {
			globalUtils.runWPCLICommand( `user application-password delete admin ${ uuid }` );
		}
	} );

	test( 'Request should be authenticated as the admin user', async ( { request } ) => {
		const response = await request.get( route, {
			headers: { Authorization: auth },
		} );

		expect( response.status(), 'Application password authentication failed' ).toBe( 200 );
		expect( ( await response.json() ).slug ).toBe( 'admin' );
	} );

	test( 'Enveloped response should include QM data', async ( { request } ) => {
		const response = await request.get( `${ route }&_envelope=1`, {
			headers: { Authorization: auth },
		} );
		const json = await response.json();

		expect( json.body.slug, 'Application password authentication failed' ).toBe( 'admin' );
		expect( json, 'QM data is missing from the response envelope for an authenticated admin' ).toHaveProperty( 'qm' );
	} );

	test( 'Response should include QM headers', async ( { request } ) => {
		const response = await request.get( route, {
			headers: { Authorization: auth },
		} );
		const qmHeaders = Object.keys( response.headers() ).filter( ( name ) => name.startsWith( 'x-qm-' ) );

		expect( ( await response.json() ).slug, 'Application password authentication failed' ).toBe( 'admin' );
		expect( qmHeaders, 'QM headers are missing from the response for an authenticated admin' ).not.toHaveLength( 0 );
	} );
} );
