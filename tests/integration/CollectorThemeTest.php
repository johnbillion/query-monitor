<?php declare(strict_types = 1);

namespace QM\Tests;

class CollectorThemeTest extends Test {

	public function testTemplateHierarchyAssumptionsAreAccurate(): void {

		$file = ABSPATH . WPINC . '/template-loader.php';

		self::assertFileExists( $file );

		$contents = file_get_contents( $file );

		self::assertNotFalse( $contents );

		$regex = '#^\s*\'(is_[a-z0-9_]+)\' +=> \'get_([a-z0-9_]+)_template\'#m';
		$count = preg_match_all( $regex, $contents, $matches );

		self::assertGreaterThan( 0, $count );

		list( , $conditionals, $templates ) = $matches;

		$conditionals[] = '__return_true';
		$templates[] = 'index';

		$names = \QM_Collector_Theme::get_query_template_names();

		if ( false !== $paged = array_search( 'paged', $templates, true ) ) {
			// The paged template was removed in WP 4.7. On older WP versions,
			// skip testing for it.
			unset(
				$conditionals[ $paged ],
				$templates[ $paged ]
			);
		}

		self::assertEquals( array_values( $names ), array_values( $conditionals ) );
		self::assertEquals( array_keys( $names ), array_values( $templates ) );

	}

	public function testMissingBlockTemplatePartsAreShownAsNotLoaded(): void {
		$collector = new \QM_Collector_Theme();
		$file = get_theme_file_path( 'parts/header.html' );

		$collector->action_render_block_core_template_part_file( 'theme//header', array( 'slug' => 'header' ), $file );
		$collector->action_render_block_core_template_part_none( 'theme//i-do-not-exist', array( 'slug' => 'i-do-not-exist' ), '' );
		$collector->action_render_block_core_template_part_none( 'theme//i-do-not-exist', array( 'slug' => 'i-do-not-exist' ), '' );
		$collector->process();

		$data = $collector->get_data();

		self::assertSame( array( 'theme//i-do-not-exist' ), $data->unsuccessful_block_template_parts );
		self::assertSame( array( \QM_Util::standard_dir( $file ) ), array_keys( $data->template_parts ) );
	}
}
