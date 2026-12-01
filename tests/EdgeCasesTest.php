<?php
/**
 * Edge case and error handling tests
 *
 * @package    JekyllExporter
 * @author     Ben Balter <ben@balter.com>
 * @copyright  2013-2025 Ben Balter
 * @license    GPLv3
 * @link       https://github.com/benbalter/wordpress-to-jekyll-exporter/
 */

use Symfony\Component\Yaml\Yaml;

/**
 * Test suite for edge cases and error handling
 */
class EdgeCasesTest extends WP_UnitTestCase {

	/**
	 * ID of test author
	 *
	 * @var int
	 */
	private static $author_id = 0;

	/**
	 * Callback registered during test_export_catches_exception_during_convert
	 * so it can be removed in tear_down().
	 *
	 * @var callable|null
	 */
	private $exception_filter_callback = null;

	/**
	 * Setup the test class
	 */
	public static function set_up_before_class() {
		parent::set_up_before_class();

		self::$author_id = wp_insert_user(
			array(
				'user_login'   => rand_str(),
				'user_pass'    => rand_str(),
				'display_name' => 'Edge Case Tester',
			)
		);
	}

	/**
	 * Setup each test
	 */
	public function set_up() {
		parent::set_up();

		global $jekyll_export;
		$jekyll_export->init_temp_dir();
	}

	/**
	 * Tear down each test
	 */
	public function tear_down() {
		if ( $this->exception_filter_callback !== null ) {
			remove_filter( 'jekyll_export_post_meta', $this->exception_filter_callback );
			$this->exception_filter_callback = null;
		}

		global $jekyll_export;
		if ( isset( $jekyll_export->dir ) && file_exists( $jekyll_export->dir ) ) {
			$jekyll_export->cleanup();
		}
	}

	/**
	 * Test handling of post with very long title
	 */
	function test_post_with_long_title() {
		global $jekyll_export;

		$long_title = str_repeat( 'Very Long Title ', 50 );
		$post_id    = wp_insert_post(
			array(
				'post_title'   => $long_title,
				'post_content' => 'Content',
				'post_status'  => 'publish',
				'post_name'    => 'long-title-post',
				'post_date'    => '2024-03-01',
				'post_author'  => self::$author_id,
			)
		);

		$post = get_post( $post_id );
		$jekyll_export->write( 'Test content', $post );

		// Verify file was created with sanitized name.
		$files = glob( $jekyll_export->dir . '/_posts/2024-03-01-long-title-post.md' );
		$this->assertNotEmpty( $files, 'File should be created even with long title' );
	}

	/**
	 * Test handling of post with unicode characters
	 */
	function test_post_with_unicode() {
		global $jekyll_export;

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Test with émojis 🎉 and ñ characters',
				'post_content' => 'Content with 中文 and العربية',
				'post_status'  => 'publish',
				'post_date'    => '2024-04-01',
				'post_author'  => self::$author_id,
			)
		);

		$post = get_post( $post_id );
		$meta = $jekyll_export->convert_meta( $post );

		$this->assertEquals( 'Test with émojis 🎉 and ñ characters', $meta['title'] );

		$content = $jekyll_export->convert_content( $post );
		$this->assertStringContainsString( '中文', $content );
		$this->assertStringContainsString( 'العربية', $content );
	}

	/**
	 * Test handling of post with HTML in title
	 */
	function test_post_with_html_in_title() {
		global $jekyll_export;

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Test <strong>Bold</strong> Title',
				'post_content' => 'Content',
				'post_status'  => 'publish',
				'post_author'  => self::$author_id,
			)
		);

		$post = get_post( $post_id );
		$meta = $jekyll_export->convert_meta( $post );

		// WordPress get_the_title() does not strip HTML tags by default
		// The title will contain HTML entities
		$this->assertEquals( 'Test <strong>Bold</strong> Title', $meta['title'] );
	}

	/**
	 * Test handling of post with tables
	 */
	function test_post_with_table() {
		global $jekyll_export;

		$table_html = '<table><tr><th>Header 1</th><th>Header 2</th></tr><tr><td>Cell 1</td><td>Cell 2</td></tr></table>';

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Post with Table',
				'post_content' => $table_html,
				'post_status'  => 'publish',
				'post_author'  => self::$author_id,
			)
		);

		$post    = get_post( $post_id );
		$content = $jekyll_export->convert_content( $post );

		// Should convert to markdown table format.
		$this->assertStringContainsString( 'Header 1', $content );
		$this->assertStringContainsString( 'Cell 1', $content );
	}

	/**
	 * Test handling of post with shortcodes
	 */
	function test_post_with_shortcodes() {
		global $jekyll_export;

		$content_with_shortcode = 'Before [gallery] After';

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Post with Shortcode',
				'post_content' => $content_with_shortcode,
				'post_status'  => 'publish',
				'post_author'  => self::$author_id,
			)
		);

		$post    = get_post( $post_id );
		$content = $jekyll_export->convert_content( $post );

		// Shortcodes should be processed through the_content filter.
		$this->assertIsString( $content );
	}

	/**
	 * Test handling of post with serialized meta
	 */
	function test_post_with_serialized_meta() {
		global $jekyll_export;

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Post with Serialized Meta',
				'post_content' => 'Content',
				'post_status'  => 'publish',
				'post_author'  => self::$author_id,
			)
		);

		// Add serialized meta data.
		$array_data = array(
			'key1' => 'value1',
			'key2' => 'value2',
		);
		add_post_meta( $post_id, 'serialized_field', $array_data );

		$post = get_post( $post_id );
		$meta = $jekyll_export->convert_meta( $post );

		// Should handle serialized data.
		$this->assertArrayHasKey( 'serialized_field', $meta );
		$this->assertIsArray( $meta['serialized_field'] );
	}

	/**
	 * Test handling of post with empty post_name
	 */
	function test_post_with_empty_slug() {
		global $jekyll_export;

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Post Without Slug',
				'post_content' => 'Content',
				'post_status'  => 'publish',
				'post_name'    => '',
				'post_date'    => '2024-05-01',
				'post_author'  => self::$author_id,
			)
		);

		$post = get_post( $post_id );

		// WordPress should auto-generate a post_name.
		$this->assertNotEmpty( $post->post_name );

		$jekyll_export->write( 'Content', $post );

		// File should still be created.
		$files = glob( $jekyll_export->dir . '/_posts/2024-05-01-*.md' );
		$this->assertNotEmpty( $files );
	}

	/**
	 * Test handling of post with post_format
	 */
	function test_post_with_format() {
		global $jekyll_export;

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Post with Format',
				'post_content' => 'Content',
				'post_status'  => 'publish',
				'post_author'  => self::$author_id,
			)
		);

		set_post_format( $post_id, 'aside' );

		$terms = $jekyll_export->convert_terms( $post_id );

		$this->assertArrayHasKey( 'format', $terms );
		$this->assertEquals( 'aside', $terms['format'] );
	}

	/**
	 * Test handling of options with serialized values
	 */
	function test_options_with_serialized_values() {
		global $jekyll_export;

		// Options are already serialized in the database, test that convert_options handles them.
		$jekyll_export->convert_options();

		$config_file = $jekyll_export->dir . '/_config.yml';
		$this->assertTrue( file_exists( $config_file ) );

		$contents = file_get_contents( $config_file );
		$yaml     = Yaml::parse( $contents );

		// Should have basic site options.
		$this->assertIsArray( $yaml );
	}

	/**
	 * Test handling of copy_recursive with symbolic links
	 */
	function test_copy_recursive_with_symlink() {
		global $jekyll_export;

		$temp_dir   = get_temp_dir() . 'symlink-test-' . uniqid();
		$target_dir = get_temp_dir() . 'symlink-target-' . uniqid();

		mkdir( $temp_dir );
		mkdir( $target_dir );

		file_put_contents( $target_dir . '/target.txt', 'target content' );

		// Create a symlink (skip on Windows).
		if ( function_exists( 'symlink' ) && DIRECTORY_SEPARATOR !== '\\' ) {
			symlink( $target_dir . '/target.txt', $temp_dir . '/link.txt' );

			$result = $jekyll_export->copy_recursive( $temp_dir, $jekyll_export->dir . '/symlink-test' );

			$this->assertTrue( $result );

			// Remove the link itself first: a recursive delete would follow it.
			@unlink( $temp_dir . '/link.txt' );
		}

		// Cleanup.
		$GLOBALS['wp_filesystem']->delete( $target_dir, true );
		$GLOBALS['wp_filesystem']->delete( $temp_dir, true );
	}

	/**
	 * Test handling of symlinked directory (reproduces issue where cleanup deletes original files)
	 */
	function test_copy_recursive_with_symlinked_directory() {
		global $jekyll_export;

		// Skip on Windows where symlinks work differently.
		if ( DIRECTORY_SEPARATOR === '\\' ) {
			$this->markTestSkipped( 'Symlink test skipped on Windows' );
		}

		// Create a target directory with actual files.
		$target_dir = get_temp_dir() . 'uploads-target-' . uniqid();
		mkdir( $target_dir );
		file_put_contents( $target_dir . '/file1.txt', 'content 1' );
		file_put_contents( $target_dir . '/file2.txt', 'content 2' );

		// Create a directory with a symlink to the target.
		$source_dir = get_temp_dir() . 'wp-content-' . uniqid();
		mkdir( $source_dir );
		symlink( $target_dir, $source_dir . '/uploads' );

		// Allow temp directory for this test.
		add_filter(
			'jekyll_export_allowed_symlink_bases',
			function( $bases ) {
				$bases[] = get_temp_dir();
				return $bases;
			}
		);

		// Copy the directory structure (which includes the symlink).
		$result = $jekyll_export->copy_recursive( $source_dir, $jekyll_export->dir . '/wp-content-test' );

		$this->assertTrue( $result );

		// Verify files were copied, not symlinked.
		$this->assertTrue( file_exists( $jekyll_export->dir . '/wp-content-test/uploads/file1.txt' ) );
		$this->assertTrue( file_exists( $jekyll_export->dir . '/wp-content-test/uploads/file2.txt' ) );

		// Verify it's NOT a symlink in the destination.
		$this->assertFalse( is_link( $jekyll_export->dir . '/wp-content-test/uploads' ) );

		// Verify content is correct.
		$this->assertEquals( 'content 1', file_get_contents( $jekyll_export->dir . '/wp-content-test/uploads/file1.txt' ) );
		$this->assertEquals( 'content 2', file_get_contents( $jekyll_export->dir . '/wp-content-test/uploads/file2.txt' ) );

		// Most importantly: Verify original files still exist after cleanup.
		$jekyll_export->cleanup();

		$this->assertTrue( file_exists( $target_dir . '/file1.txt' ), 'Original file1.txt should still exist after cleanup' );
		$this->assertTrue( file_exists( $target_dir . '/file2.txt' ), 'Original file2.txt should still exist after cleanup' );
		$this->assertEquals( 'content 1', file_get_contents( $target_dir . '/file1.txt' ) );
		$this->assertEquals( 'content 2', file_get_contents( $target_dir . '/file2.txt' ) );

		// Cleanup test directories. Remove the link itself first: a recursive
		// delete would follow it into the target directory.
		@unlink( $source_dir . '/uploads' );
		$GLOBALS['wp_filesystem']->delete( $source_dir, true );
		$GLOBALS['wp_filesystem']->delete( $target_dir, true );

		// Reinitialize temp dir for other tests.
		$jekyll_export->init_temp_dir();
	}

	/**
	 * Test that convert_posts handles empty post list
	 */
	function test_convert_posts_empty() {
		global $jekyll_export, $wpdb;

		// Mock get_posts to return empty array.
		$original_posts = $jekyll_export->get_posts();

		// If there are posts, this test would need to clear them, but we'll test the method doesn't crash.
		$jekyll_export->convert_posts();

		// Should complete without errors.
		$this->assertTrue( true );
	}

	/**
	 * Test handling of post with invalid date
	 */
	function test_post_with_invalid_date_handling() {
		global $jekyll_export;

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Test Post',
				'post_content' => 'Content',
				'post_status'  => 'publish',
				'post_date'    => '0000-00-00 00:00:00',
				'post_author'  => self::$author_id,
			)
		);

		// WordPress should handle invalid dates internally.
		$post = get_post( $post_id );
		$meta = $jekyll_export->convert_meta( $post );

		// Should have a date field.
		$this->assertArrayHasKey( 'date', $meta );
	}

	/**
	 * Test that init_temp_dir handles non-existent temp directories gracefully
	 */
	function test_init_temp_dir_with_nonexistent_path() {
		global $jekyll_export;

		// Create a new instance to avoid reusing existing state.
		$test_export = new Jekyll_Export();

		// Initialize temp dir (should handle realpath returning false).
		$test_export->init_temp_dir();

		// Verify that dir was set properly (not false or empty).
		$this->assertNotEmpty( $test_export->dir );
		$this->assertStringContainsString( 'wp-jekyll-', $test_export->dir );
		$this->assertTrue( file_exists( $test_export->dir ) );
		$this->assertTrue( file_exists( $test_export->dir . '_posts/' ) );

		// Cleanup.
		$test_export->cleanup();
	}

	/**
	 * Helper function to check if running on Windows
	 */
	private function is_windows() {
		return strtoupper( substr( PHP_OS, 0, 3 ) ) === 'WIN';
	}

	/**
	 * Test that validate_environment returns true when all requirements are met
	 */
	function test_validate_environment_passes() {
		global $jekyll_export;

		$result = $jekyll_export->validate_environment();
		$this->assertTrue( $result );
	}

	/**
	 * Test that validate_environment checks memory limit
	 */
	function test_validate_environment_low_memory() {
		global $jekyll_export;

		// Override the memory limit via filter to avoid PHP rejecting ini_set
		// when current usage already exceeds the target value.
		add_filter( 'jekyll_export_memory_limit', function() { return '16M'; } );

		$result = $jekyll_export->validate_environment();

		remove_all_filters( 'jekyll_export_memory_limit' );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertTrue( in_array( 'insufficient_memory', $result->get_error_codes(), true ) );
	}

	/**
	 * Test that the fatal error page explains memory exhaustion during export.
	 */
	function test_fatal_error_message_adds_memory_guidance() {
		global $jekyll_export;

		$error = array(
			'type'    => E_ERROR,
			'message' => 'Allowed memory size of 134217728 bytes exhausted',
			'file'    => __FILE__,
			'line'    => 1,
		);

		add_filter( 'wp_php_error_message', array( $jekyll_export, 'fatal_error_message' ), 10, 2 );
		add_filter( 'wp_php_error_args', array( $jekyll_export, 'fatal_error_args' ), 10, 2 );

		try {
			$message = apply_filters( 'wp_php_error_message', '<p>There has been a critical error on this website.</p>', $error );
			$args    = apply_filters( 'wp_php_error_args', array( 'response' => 500 ), $error );
		} finally {
			remove_filter( 'wp_php_error_message', array( $jekyll_export, 'fatal_error_message' ), 10 );
			remove_filter( 'wp_php_error_args', array( $jekyll_export, 'fatal_error_args' ), 10 );
		}

		$this->assertStringContainsString( 'Export failed: Allowed memory size', $message );
		$this->assertStringContainsString( 'memory_limit', $message );
		$this->assertSame( 'Static Site Exporter', $args['title'] );
		$this->assertSame( 500, $args['response'] );
	}

	/**
	 * Test that the fatal error filters are only attached while an export runs.
	 */
	function test_fatal_error_filters_removed_after_export() {
		global $jekyll_export;

		$destination = get_temp_dir() . 'jekyll-export-fatal-filter-test.zip';

		$jekyll_export->export( $destination );

		$this->assertFalse( has_filter( 'wp_php_error_message', array( $jekyll_export, 'fatal_error_message' ) ) );
		$this->assertFalse( has_filter( 'wp_php_error_args', array( $jekyll_export, 'fatal_error_args' ) ) );

		$GLOBALS['wp_filesystem']->delete( $destination );
	}

	/**
	 * Test that display_environment_notice only runs on export screen
	 */
	function test_display_environment_notice_wrong_screen() {
		global $jekyll_export;

		// Set a non-export screen.
		set_current_screen( 'dashboard' );

		// Should output nothing.
		ob_start();
		$jekyll_export->display_environment_notice();
		$output = ob_get_clean();

		$this->assertEmpty( $output );
	}

	/**
	 * Test that export uses try-catch and completes without fatal error
	 */
	function test_export_catches_exception_during_convert() {
		global $jekyll_export;

		// Add a filter that throws an exception during post conversion.
		$this->exception_filter_callback = function ( $meta, $post ) {
			throw new \Exception( 'Test exception during export' );
		};
		add_filter( 'jekyll_export_post_meta', $this->exception_filter_callback, 10, 2 );

		// Create a post so convert_posts processes something.
		wp_insert_post(
			array(
				'post_title'   => 'Exception Test',
				'post_content' => 'Content',
				'post_status'  => 'publish',
				'post_author'  => self::$author_id,
			)
		);

		// export() should call wp_die with the exception message instead of crashing.
		$this->expectException( 'WPDieException' );
		$jekyll_export->export();
	}

	/**
	 * Test that jekyll_export_complete does not fire when the export fails.
	 */
	function test_jekyll_export_complete_does_not_fire_when_export_fails() {
		global $jekyll_export;

		$calls    = 0;
		$callback = function () use ( &$calls ) {
			++$calls;
		};
		add_action( 'jekyll_export_complete', $callback );

		// Add a filter that throws an exception during post conversion.
		$this->exception_filter_callback = function ( $meta, $post ) {
			throw new \Exception( 'Test exception during export' );
		};
		add_filter( 'jekyll_export_post_meta', $this->exception_filter_callback, 10, 2 );

		// Create a post so convert_posts processes something.
		wp_insert_post(
			array(
				'post_title'   => 'Exception Test',
				'post_content' => 'Content',
				'post_status'  => 'publish',
				'post_author'  => self::$author_id,
			)
		);

		$before = did_action( 'jekyll_export_complete' );

		try {
			$jekyll_export->export();
			$this->fail( 'Expected export to abort when conversion throws.' );
		} catch ( WPDieException $e ) {
			$this->assertStringContainsString( 'Test exception during export', $e->getMessage() );
			$this->assertSame( 0, $calls, 'jekyll_export_complete should not fire when the export fails.' );
			$this->assertSame( $before, did_action( 'jekyll_export_complete' ) );
		} finally {
			remove_action( 'jekyll_export_complete', $callback );
		}
	}

	/**
	 * Test that convert_content() falls back to raw HTML when the
	 * HTML-to-Markdown converter throws InvalidArgumentException, rather than
	 * aborting the entire export.
	 *
	 * Regression test for https://github.com/benbalter/wordpress-static-site-exporter/issues/400.
	 */
	function test_convert_content_falls_back_when_converter_throws() {
		global $jekyll_export;

		$stub = new class() {
			public function convert( string $html ): string {
				throw new \InvalidArgumentException( 'Invalid HTML was provided' );
			}
		};

		$filter = function () use ( $stub ) {
			return $stub;
		};
		add_filter( 'jekyll_export_html_converter', $filter );

		try {
			$post_id = wp_insert_post(
				array(
					'post_title'   => 'Fallback Test',
					'post_content' => '<p>Some content that the stub converter will reject.</p>',
					'post_status'  => 'publish',
					'post_author'  => self::$author_id,
				)
			);

			$post   = get_post( $post_id );
			$result = $jekyll_export->convert_content( $post );

			$this->assertIsString( $result );
			$this->assertStringContainsString( 'Some content', $result );
			$this->assertStringContainsString( '<p>', $result, 'Fallback should preserve raw HTML.' );
		} finally {
			remove_filter( 'jekyll_export_html_converter', $filter );
		}
	}

	/**
	 * Test that the raw-HTML fallback passes the post to the jekyll_export_html
	 * and jekyll_export_content filters when they take a second argument.
	 */
	function test_html_fallback_filters_receive_post() {
		global $jekyll_export;

		$stub = new class() {
			public function convert( string $html ): string {
				throw new \InvalidArgumentException( 'Invalid HTML was provided' );
			}
		};

		$converter = function () use ( $stub ) {
			return $stub;
		};
		add_filter( 'jekyll_export_html_converter', $converter );

		$received  = array();
		$callbacks = array();
		foreach ( array( 'jekyll_export_html', 'jekyll_export_content' ) as $filter ) {
			$callbacks[ $filter ] = function ( $value, $filter_post ) use ( $filter, &$received ) {
				$received[ $filter ] = $filter_post;
				return $value;
			};
			add_filter( $filter, $callbacks[ $filter ], 10, 2 );
		}

		try {
			$post_id = wp_insert_post(
				array(
					'post_title'   => 'Fallback Filter Post',
					'post_content' => '<p>Content the stub converter will reject.</p>',
					'post_status'  => 'publish',
					'post_author'  => self::$author_id,
				)
			);

			$jekyll_export->convert_content( get_post( $post_id ) );

			foreach ( array_keys( $callbacks ) as $filter ) {
				$this->assertArrayHasKey( $filter, $received, $filter . ' should have fired' );
				$this->assertSame( $post_id, $received[ $filter ]->ID, $filter . ' should receive the post' );
			}
		} finally {
			remove_filter( 'jekyll_export_html_converter', $converter );
			foreach ( $callbacks as $filter => $callback ) {
				remove_filter( $filter, $callback, 10 );
			}
		}
	}

	/**
	 * Test that convert_content() also falls back to raw HTML when the converter
	 * throws a Throwable other than InvalidArgumentException (e.g. RuntimeException),
	 * so an unexpected converter error can't abort the entire export.
	 */
	function test_convert_content_falls_back_on_generic_throwable() {
		global $jekyll_export;

		$stub = new class() {
			public function convert( string $html ): string {
				throw new \RuntimeException( 'Unexpected converter failure' );
			}
		};

		$filter = function () use ( $stub ) {
			return $stub;
		};
		add_filter( 'jekyll_export_html_converter', $filter );

		try {
			$post_id = wp_insert_post(
				array(
					'post_title'   => 'Generic Throwable Fallback',
					'post_content' => '<p>Content the stub converter will choke on.</p>',
					'post_status'  => 'publish',
					'post_author'  => self::$author_id,
				)
			);

			$post   = get_post( $post_id );
			$result = $jekyll_export->convert_content( $post );

			$this->assertIsString( $result );
			$this->assertStringContainsString( 'Content the stub converter', $result );
			$this->assertStringContainsString( '<p>', $result, 'Fallback should preserve raw HTML.' );
		} finally {
			remove_filter( 'jekyll_export_html_converter', $filter );
		}
	}

	/**
	 * Test that trashed posts and auto-drafts are not exported.
	 */
	function test_get_posts_excludes_trash_and_auto_drafts() {
		global $jekyll_export;

		$ids = array();
		foreach ( array( 'publish', 'draft', 'pending', 'private', 'trash', 'auto-draft' ) as $status ) {
			$ids[ $status ] = wp_insert_post(
				array(
					'post_title'  => 'Status ' . $status,
					'post_status' => $status,
					'post_author' => self::$author_id,
				)
			);
		}

		$posts = $jekyll_export->get_posts();

		foreach ( array( 'publish', 'draft', 'pending', 'private' ) as $status ) {
			$this->assertContains( $ids[ $status ], $posts, "$status post should be exported" );
		}
		$this->assertNotContains( $ids['trash'], $posts, 'Trashed post should not be exported' );
		$this->assertNotContains( $ids['auto-draft'], $posts, 'Auto-draft should not be exported' );
	}

	/**
	 * Test that a taxonomy filter does not pull in posts from child terms and
	 * returns every matching post, not just the first page.
	 */
	function test_get_posts_taxonomy_filter_excludes_child_terms() {
		global $jekyll_export;

		$parent = wp_insert_term( 'Parent Cat', 'category', array( 'slug' => 'parent-cat' ) );
		$child  = wp_insert_term(
			'Child Cat',
			'category',
			array(
				'slug'   => 'child-cat',
				'parent' => $parent['term_id'],
			)
		);

		$in_parent = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$in_parent[] = wp_insert_post(
				array(
					'post_title'    => 'In parent ' . $i,
					'post_status'   => 'publish',
					'post_author'   => self::$author_id,
					'post_category' => array( $parent['term_id'] ),
				)
			);
		}
		$in_child = wp_insert_post(
			array(
				'post_title'    => 'In child',
				'post_status'   => 'publish',
				'post_author'   => self::$author_id,
				'post_category' => array( $child['term_id'] ),
			)
		);

		$filter = function () {
			return array( 'category' => array( 'parent-cat' ) );
		};
		add_filter( 'jekyll_export_taxonomy_filters', $filter );

		try {
			$posts = $jekyll_export->get_posts();
		} finally {
			remove_filter( 'jekyll_export_taxonomy_filters', $filter );
		}

		$this->assertSame( $in_parent, $posts );
		$this->assertNotContains( $in_child, $posts );
	}

	/**
	 * Test that revisions are excluded from the export by default, but can be
	 * restored via the jekyll_export_post_types filter.
	 */
	function test_revisions_excluded_by_default() {
		global $jekyll_export;

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Revisioned Post',
				'post_content' => 'Original content',
				'post_status'  => 'publish',
				'post_author'  => self::$author_id,
			)
		);

		// Force a stored revision.
		wp_update_post(
			array(
				'ID'           => $post_id,
				'post_content' => 'Updated content',
			)
		);
		$revisions   = wp_get_post_revisions( $post_id );
		$revision_id = $revisions ? array_key_first( $revisions ) : 0;
		$this->assertNotEmpty( $revision_id, 'A revision should have been created for the test.' );

		// Default: revision must not be part of the export set.
		$default_posts = $jekyll_export->get_posts();
		$this->assertContains( $post_id, $default_posts );
		$this->assertNotContains( $revision_id, $default_posts, 'Revisions should be excluded by default.' );

		// With the filter, revisions are restored.
		$filter = function ( $types ) {
			$types[] = 'revision';
			return $types;
		};
		add_filter( 'jekyll_export_post_types', $filter );
		try {
			$with_revisions = $jekyll_export->get_posts();
			$this->assertContains( $revision_id, $with_revisions, 'Filter should restore revision export.' );
		} finally {
			remove_filter( 'jekyll_export_post_types', $filter );
		}
	}

	/**
	 * Test that a public custom field can still override a reserved front matter
	 * key (the override behavior is preserved; only a WP_DEBUG warning is added).
	 */
	function test_custom_field_can_override_reserved_key() {
		global $jekyll_export;

		$post_id = wp_insert_post(
			array(
				'post_title'   => 'Layout Override',
				'post_content' => 'Content',
				'post_status'  => 'publish',
				'post_author'  => self::$author_id,
			)
		);
		update_post_meta( $post_id, 'layout', 'custom-layout' );

		$meta = $jekyll_export->convert_meta( get_post( $post_id ) );

		// get_post_custom() returns each meta value wrapped in an array.
		$this->assertEquals( array( 'custom-layout' ), $meta['layout'], 'Custom field should override the derived layout.' );
	}

	/**
	 * Test that zip_folder() throws RuntimeException when the source path
	 * does not exist (rather than calling wp_die() and skipping cleanup).
	 */
	function test_zip_folder_throws_when_source_missing() {
		global $jekyll_export;

		$this->expectException( \RuntimeException::class );
		$jekyll_export->zip_folder( '/path/that/definitely/does/not/exist', $jekyll_export->dir . 'out.zip' );
	}

	/**
	 * Test that zip_folder() leaves out a symlink that resolves outside the
	 * folder being zipped.
	 *
	 * Otherwise a symlink added to the export folder would copy an arbitrary
	 * server file into the download.
	 */
	function test_zip_folder_skips_symlink_pointing_outside_source() {
		global $jekyll_export;

		$outside = tempnam( get_temp_dir(), 'jekyll-outside-' );
		file_put_contents( $outside, 'secret-outside-content' );

		file_put_contents( $jekyll_export->dir . 'inside.txt', 'inside-content' );
		if ( ! @symlink( $outside, $jekyll_export->dir . 'link.txt' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Symlinks may be unsupported; the test is skipped below.
			unlink( $outside );
			$this->markTestSkipped( 'Symlinks are not supported here.' );
		}

		$archive = $jekyll_export->dir . '../jekyll-symlink-test.zip';
		$jekyll_export->zip_folder( $jekyll_export->dir, $archive );

		$zip = new ZipArchive();
		$zip->open( $archive );
		$contents = '';
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$contents .= (string) $zip->getFromIndex( $i );
		}
		$zip->close();

		unlink( $archive );
		unlink( $outside );

		$this->assertStringContainsString( 'inside-content', $contents, 'Files inside the folder should still be zipped.' );
		$this->assertStringNotContainsString( 'secret-outside-content', $contents, 'A symlink to a file outside the folder must not be zipped.' );
	}

	/**
	 * Test that the messages of exceptions shown to the admin are translatable.
	 *
	 * export() renders these through wp_die(), so a hardcoded English string
	 * would never reach a language pack.
	 */
	function test_export_exception_messages_are_translatable() {
		global $jekyll_export;

		$translate = function ( $translation, $text, $domain ) {
			return 'jekyll-exporter' === $domain ? '[translated] ' . $translation : $translation;
		};
		add_filter( 'gettext', $translate, 10, 3 );

		$message = '';
		try {
			$jekyll_export->zip_folder( '/path/that/definitely/does/not/exist', $jekyll_export->dir . 'out.zip' );
		} catch ( \RuntimeException $e ) {
			$message = $e->getMessage();
		}

		file_put_contents( $jekyll_export->dir . 'content.txt', 'content' );

		$write_message = '';
		try {
			$jekyll_export->zip_folder( $jekyll_export->dir, '/path/that/definitely/does/not/exist/out.zip' );
		} catch ( \RuntimeException $e ) {
			$write_message = $e->getMessage();
		}

		remove_filter( 'gettext', $translate, 10 );

		$this->assertStringStartsWith( '[translated] ', $message, 'The missing source message should go through translation.' );
		$this->assertStringContainsString( '/path/that/definitely/does/not/exist', $message, 'The path placeholder should still be filled in.' );
		$this->assertStringStartsWith( '[translated] ', $write_message, 'The unwritable destination message should go through translation.' );
	}

	/**
	 * Test that zip_folder() throws when the archive cannot be written.
	 *
	 * ZipArchive defers all writes to close(), so an unwritable destination
	 * opens successfully and only fails at the end.  Previously that failure
	 * was discarded and the export continued on to send a zero byte download.
	 */
	function test_zip_folder_throws_when_destination_unwritable() {
		global $jekyll_export;

		file_put_contents( $jekyll_export->dir . 'content.txt', 'content' );

		$this->expectException( \RuntimeException::class );
		$jekyll_export->zip_folder( $jekyll_export->dir, '/path/that/definitely/does/not/exist/out.zip' );
	}

	/**
	 * Test that zip_folder() throws when the archive cannot be opened.
	 *
	 * ZipArchive::open() returns a non-zero integer error code (not false) when
	 * it cannot open the destination, so the failure has to be detected with a
	 * strict comparison rather than a falsy check.
	 */
	function test_zip_folder_throws_when_destination_cannot_be_opened() {
		global $jekyll_export;

		file_put_contents( $jekyll_export->dir . 'content.txt', 'content' );

		// A directory can never be opened as an archive.
		$destination = $jekyll_export->dir . 'a-directory';
		mkdir( $destination );

		$this->expectException( \RuntimeException::class );
		$jekyll_export->zip_folder( $jekyll_export->dir, $destination );
	}

	/**
	 * Test that zip() produces an archive that is actually readable and non-empty.
	 *
	 * file_exists() alone returns true for a zero byte file, which is exactly
	 * the state that reaches the browser as a 0KB download.
	 */
	function test_zip_produces_readable_non_empty_archive() {
		global $jekyll_export;

		file_put_contents( $jekyll_export->dir . 'content.txt', 'content' );
		$jekyll_export->zip();

		clearstatcache( true, $jekyll_export->zip );
		$this->assertFileExists( $jekyll_export->zip );
		$this->assertGreaterThan( 0, filesize( $jekyll_export->zip ), 'Archive should not be zero bytes.' );

		$zip = new ZipArchive();
		$this->assertTrue( true === $zip->open( $jekyll_export->zip ), 'Archive should open cleanly.' );
		$this->assertGreaterThan( 0, $zip->numFiles, 'Archive should contain at least one entry.' );
		$zip->close();
	}

	/**
	 * Test that zip() throws when the archive was never written to disk.
	 */
	function test_zip_throws_when_archive_missing() {
		global $jekyll_export;

		$export      = new Jekyll_Export();
		$export->dir = $jekyll_export->dir;
		$export->zip = '/path/that/definitely/does/not/exist/out.zip';

		$this->expectException( \RuntimeException::class );
		$export->zip();
	}

	/**
	 * Test that send() throws rather than silently sending an empty body when
	 * the archive cannot be read.
	 */
	function test_send_throws_when_archive_unreadable() {
		global $jekyll_export;

		$export      = new Jekyll_Export();
		$export->zip = $jekyll_export->dir . 'does-not-exist.zip';

		$this->expectException( \RuntimeException::class );
		$export->send();
	}

	/**
	 * Test that the temp zip path is randomized so concurrent or crashed
	 * exports cannot collide on a shared temp directory.
	 */
	function test_temp_zip_path_is_randomized() {
		$first = new Jekyll_Export();
		$first->init_temp_dir();

		$second = new Jekyll_Export();
		$second->init_temp_dir();

		$this->assertNotEquals( $first->zip, $second->zip, 'Each export should get its own zip path.' );
		$this->assertStringEndsWith( '.zip', $first->zip );
		$this->assertStringContainsString( 'wp-jekyll-', $first->zip );

		$GLOBALS['wp_filesystem']->delete( $first->dir, true );
		$GLOBALS['wp_filesystem']->delete( $second->dir, true );
	}

	/**
	 * Test that discard_output_buffers() closes buffers left open by a theme
	 * or another plugin.
	 *
	 * A buffer that is still open when the archive is streamed either rewrites
	 * the binary content through its callback (an HTML minifier, a CDN
	 * rewriter) or, opened with no chunk size, holds the whole archive in
	 * memory until the export dies mid-stream -- which reaches the browser as a
	 * truncated download rather than an error page.
	 */
	function test_discard_output_buffers_closes_open_buffers() {
		global $jekyll_export;

		$baseline = ob_get_level();

		ob_start(
			static function ( $buffer ) {
				return str_replace( 'PK', 'XX', $buffer );
			}
		);
		ob_start();
		echo 'markup that must never reach the archive';

		$this->assertGreaterThan( $baseline, ob_get_level() );

		$jekyll_export->discard_output_buffers();

		$this->assertSame( 0, ob_get_level(), 'Every output buffer should be closed before streaming.' );

		// Restore whatever level the test runner was at.
		while ( ob_get_level() < $baseline ) {
			ob_start();
		}
	}

	/**
	 * Test that send() tears down the output buffers on a web request, after
	 * the archive has been opened.
	 *
	 * Under PHPUnit PHP_SAPI is "cli", so the shipped path is only reachable by
	 * overriding the seam.  Without this, a regression that dropped the
	 * teardown call -- or moved it above the fopen(), where a read failure
	 * could no longer be rendered as an error page -- would still go green.
	 */
	function test_send_discards_output_buffers_on_a_web_request() {
		global $jekyll_export;

		file_put_contents( $jekyll_export->dir . 'content.txt', 'content' );
		$jekyll_export->zip();

		$spy      = new Spying_Jekyll_Export();
		$spy->dir = $jekyll_export->dir;
		$spy->zip = $jekyll_export->zip;

		$baseline = ob_get_level();
		ob_start();
		$output = ob_get_clean();

		ob_start();
		$spy->send();
		$captured = ob_get_clean();

		$this->assertSame( 1, $spy->discard_calls, 'send() should tear the buffers down exactly once.' );
		$this->assertTrue( $spy->handle_was_open, 'Teardown must happen after the archive is opened.' );
		$this->assertGreaterThan( $baseline, $spy->level_at_discard, 'The stray buffer should still be open at teardown.' );
		$this->assertSame( file_get_contents( $jekyll_export->zip ), $captured, 'send() should stream the archive verbatim.' );

		unset( $output );

		while ( ob_get_level() > $baseline ) {
			ob_end_clean();
		}
	}

	/**
	 * Test that copy_recursive() skips an unreadable directory with no PHP
	 * warning, now that scandir() is no longer silenced with `@`.
	 */
	function test_copy_recursive_skips_unreadable_directory() {
		global $jekyll_export;

		if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
			$this->markTestSkipped( 'Root can read any directory, so it cannot be made unreadable.' );
		}

		$source = trailingslashit( get_temp_dir() ) . 'jekyll-unreadable-' . wp_generate_password( 8, false );
		mkdir( $source );
		chmod( $source, 0000 );

		// PHPUnit turns a PHP warning into a failure, so reaching the assertion
		// proves nothing was raised.
		$result = $jekyll_export->copy_recursive( $source, $jekyll_export->dir . 'unreadable-test' );

		chmod( $source, 0755 );
		rmdir( $source );

		$this->assertFalse( $result, 'An unreadable directory should be skipped.' );
	}
}

/**
 * Test double that forces the web-request branch of send() and records how the
 * buffer teardown was invoked, without letting it destroy PHPUnit's buffers.
 */
class Spying_Jekyll_Export extends Jekyll_Export {

	/**
	 * How many times discard_output_buffers() was called.
	 *
	 * @var int
	 */
	public $discard_calls = 0;

	/**
	 * ob_get_level() at the moment of the call.
	 *
	 * @var int
	 */
	public $level_at_discard = 0;

	/**
	 * Whether the archive handle was already open when teardown ran.
	 *
	 * @var bool
	 */
	public $handle_was_open = false;

	/**
	 * Force the web-request branch even though PHP_SAPI is "cli" under PHPUnit.
	 *
	 * @return bool
	 */
	protected function should_discard_output_buffers() {
		return true;
	}

	/**
	 * Record the call instead of actually tearing PHPUnit's buffers down.
	 *
	 * @return void
	 */
	public function discard_output_buffers() {
		++$this->discard_calls;
		$this->level_at_discard = ob_get_level();

		// send() opens the archive before tearing down so that a read failure
		// is still reportable as an admin error page.  An open read handle on
		// the zip is the observable evidence of that ordering.
		foreach ( get_resources( 'stream' ) as $resource ) {
			$meta = stream_get_meta_data( $resource );
			if ( isset( $meta['uri'] ) && $meta['uri'] === $this->zip ) {
				$this->handle_was_open = true;
				break;
			}
		}
	}
}
