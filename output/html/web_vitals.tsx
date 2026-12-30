import {
	onCLS,
	onFCP,
	onINP,
	onLCP,
	onTTFB,
	CLSThresholds,
	FCPThresholds,
	INPThresholds,
	LCPThresholds,
	TTFBThresholds,
	type Metric,
	type MetricRatingThresholds,
} from 'web-vitals';
import { useEffect, useState } from 'preact/hooks';
import {
	__,
	_x,
} from '@wordpress/i18n';

import { TabularPanel } from '../panels/tabular-panel';
import { Duration } from '../components/duration';
import { PanelMenuItem } from '../panels/panel-registry';
import * as Utils from '../utils';

type MetricName = Metric['name'];

type Metrics = Partial<Record<MetricName, Metric>>;

interface MetricDefinition {
	name: MetricName;
	label: string;
	thresholds: MetricRatingThresholds;
	/** The performance entry type the browser must support to report this metric. */
	entryType: string;
	waiting: string;
}

interface Row extends MetricDefinition {
	metric: Metric | null;
	supported: boolean;
}

const definitions: MetricDefinition[] = [
	{
		name: 'TTFB',
		label: __( 'Time to First Byte', 'query-monitor' ),
		thresholds: TTFBThresholds,
		entryType: 'navigation',
		waiting: __( 'Waiting for data', 'query-monitor' ),
	},
	{
		name: 'FCP',
		label: __( 'First Contentful Paint', 'query-monitor' ),
		thresholds: FCPThresholds,
		entryType: 'paint',
		waiting: __( 'Waiting for data', 'query-monitor' ),
	},
	{
		name: 'LCP',
		label: __( 'Largest Contentful Paint', 'query-monitor' ),
		thresholds: LCPThresholds,
		entryType: 'largest-contentful-paint',
		waiting: __( 'Waiting for data', 'query-monitor' ),
	},
	{
		name: 'CLS',
		label: __( 'Cumulative Layout Shift', 'query-monitor' ),
		thresholds: CLSThresholds,
		entryType: 'layout-shift',
		waiting: __( 'No layout shifts yet', 'query-monitor' ),
	},
	{
		name: 'INP',
		label: __( 'Interaction to Next Paint', 'query-monitor' ),
		thresholds: INPThresholds,
		entryType: 'event',
		waiting: __( 'Waiting for an interaction', 'query-monitor' ),
	},
];

let metrics: Metrics = {};
let collecting = false;
const listeners = new Set<() => void>();

/**
 * Starts observing the Web Vitals of the current page.
 *
 * The underlying performance observers are buffered, so metrics that occurred
 * before this is called are still reported.
 */
export const startWebVitals = () => {
	if ( collecting ) {
		return;
	}

	collecting = true;

	const report = ( metric: Metric ) => {
		metrics = {
			...metrics,
			[ metric.name ]: metric,
		};
		listeners.forEach( ( listener ) => listener() );
	};
	const opts = {
		reportAllChanges: true,
	};

	onTTFB( report, opts );
	onFCP( report, opts );
	onLCP( report, opts );
	onCLS( report, opts );
	onINP( report, opts );
};

const useMetrics = (): Metrics => {
	const [ current, setCurrent ] = useState( metrics );

	useEffect( () => {
		const listener = () => setCurrent( metrics );

		listeners.add( listener );
		listener();

		return () => {
			listeners.delete( listener );
		};
	}, [] );

	return current;
};

const isSupported = ( entryType: string ) => (
	typeof PerformanceObserver !== 'undefined' &&
	PerformanceObserver.supportedEntryTypes.includes( entryType )
);

const ratingLabels: Record<Metric['rating'], string> = {
	'good': _x( 'Good', 'Web Vitals rating', 'query-monitor' ),
	'needs-improvement': _x( 'Needs Improvement', 'Web Vitals rating', 'query-monitor' ),
	'poor': _x( 'Poor', 'Web Vitals rating', 'query-monitor' ),
};

const MetricValue = ( { name, value }: { name: MetricName; value: number } ) => (
	name === 'CLS' ? (
		<>{ Utils.numberFormat( value, 3 ) }</>
	) : (
		<Duration value={ value / 1000 } />
	)
);

export const webVitalsMenu = (): PanelMenuItem[] => (
	collecting ? [ {
		id: 'web_vitals',
		panel: 'web_vitals',
		title: __( 'Web Vitals', 'query-monitor' ),
	} ] : []
);

export const WebVitals = () => {
	const current = useMetrics();

	const rows: Row[] = definitions.map( ( definition ) => ( {
		...definition,
		metric: current[ definition.name ] ?? null,
		supported: isSupported( definition.entryType ),
	} ) );

	return (
		<TabularPanel
			title={ __( 'Web Vitals', 'query-monitor' ) }
			cols={ {
				metric: {
					heading: __( 'Metric', 'query-monitor' ),
					render: ( row ) => (
						<>
							<abbr title={ row.label }>{ row.name }</abbr>
							<span className="qm-info">
								&nbsp;{ row.label }
							</span>
						</>
					),
				},
				value: {
					className: 'qm-num',
					heading: __( 'Value', 'query-monitor' ),
					render: ( row ) => {
						if ( row.metric ) {
							return <MetricValue name={ row.name } value={ row.metric.value } />;
						}

						return (
							<em>
								{ row.supported ? row.waiting : __( 'Not supported by this browser', 'query-monitor' ) }
							</em>
						);
					},
				},
				rating: {
					heading: __( 'Rating', 'query-monitor' ),
					render: ( row ) => ( row.metric ? ratingLabels[ row.metric.rating ] : '' ),
					cellHasNotice: ( row ) => row.metric?.rating === 'needs-improvement',
				},
				good: {
					className: 'qm-num',
					heading: __( 'Good', 'query-monitor' ),
					render: ( row ) => (
						<>&le;&nbsp;<MetricValue name={ row.name } value={ row.thresholds[ 0 ] } /></>
					),
				},
				poor: {
					className: 'qm-num',
					heading: __( 'Poor', 'query-monitor' ),
					render: ( row ) => (
						<>&gt;&nbsp;<MetricValue name={ row.name } value={ row.thresholds[ 1 ] } /></>
					),
				},
			} }
			data={ rows }
			rowHasError={ ( row ) => row.metric?.rating === 'poor' }
			footer={ () => null }
		>
			<p>
				{ __( 'These metrics are measured in your browser for the current page and update as you interact with it. Interactions with Query Monitor itself count towards INP.', 'query-monitor' ) }
			</p>
		</TabularPanel>
	);
};
