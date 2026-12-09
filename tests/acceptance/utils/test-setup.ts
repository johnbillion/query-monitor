import { test as base, expect } from '@playwright/test';
import { captureHtmlOnFailure } from '@johnbillion/plugin-infrastructure/acceptance';
import { QueryMonitorUtils } from './query-monitor';
import { QueryMonitorGlobalUtils } from './query-monitor-global-utils';

type QueryMonitorFixtures = {
	QueryMonitor: QueryMonitorUtils;
	globalUtils: QueryMonitorGlobalUtils;
};

export const test = base.extend<QueryMonitorFixtures>( {
	QueryMonitor: async ( { page, globalUtils }, use ) => {
		const QueryMonitor = new QueryMonitorUtils( page, globalUtils );
		await use( QueryMonitor );
	},
	globalUtils: async ( {}, use, testInfo ) => {
		const baseURL = testInfo.project.use.baseURL!;
		const globalUtils = new QueryMonitorGlobalUtils( { baseURL, pluginSlug: 'query-monitor' } );
		await use( globalUtils );
	},
} );

captureHtmlOnFailure( test );

export { expect };
