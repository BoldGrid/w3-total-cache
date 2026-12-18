<?php
/**
 * Regression test: converted images keep the site-icon sizes of their original (ENG3-5178).
 *
 * @package W3TC
 */

declare( strict_types = 1 );

use W3TC\Extension_ImageService_Cron;

/**
 * Converted image site-icon size test.
 */
class W3tc_Imageservice_Site_Icon_Sizes_Test extends WP_UnitTestCase {
	/**
	 * A converted child of a site-icon original gets the site_icon sizes.
	 *
	 * @return void
	 */
	public function test_converted_image_includes_site_icon_sizes_from_the_parent() {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-site-icon.php';

		$upload = wp_upload_bits( 'w3tc-site-icon-' . uniqid() . '.png', null, $this->png( 600, 600 ) );
		$this->assertFalse( $upload['error'] );

		$parent = $this->attachment( $upload['file'] );
		$child  = $this->attachment( $upload['file'] );

		try {
			// Original is generated with the site-icon filter, as the site icon upload does, and its metadata is stored.
			$icon = new WP_Site_Icon();
			add_filter( 'intermediate_image_sizes_advanced', array( $icon, 'additional_sizes' ) );
			$parent_meta = wp_generate_attachment_metadata( $parent, $upload['file'] );
			remove_filter( 'intermediate_image_sizes_advanced', array( $icon, 'additional_sizes' ) );
			wp_update_attachment_metadata( $parent, $parent_meta );

			$this->assertArrayHasKey( 'site_icon-270', $parent_meta['sizes'] );

			$child_meta = Extension_ImageService_Cron::generate_converted_metadata( $child, $upload['file'], $parent );
			$this->assertArrayHasKey( 'site_icon-270', $child_meta['sizes'] );
			$this->assertArrayHasKey( 'site_icon-32', $child_meta['sizes'] );
		} finally {
			wp_delete_attachment( $parent, true );
			wp_delete_attachment( $child, true );
		}
	}

	/**
	 * An original without site-icon sizes gets only the normal sizes.
	 *
	 * @return void
	 */
	public function test_ordinary_image_does_not_gain_site_icon_sizes() {
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$upload = wp_upload_bits( 'w3tc-ordinary-' . uniqid() . '.png', null, $this->png( 600, 600 ) );
		$this->assertFalse( $upload['error'] );

		$parent = $this->attachment( $upload['file'] );
		$child  = $this->attachment( $upload['file'] );

		try {
			$parent_meta = wp_generate_attachment_metadata( $parent, $upload['file'] );
			wp_update_attachment_metadata( $parent, $parent_meta );

			$child_meta = Extension_ImageService_Cron::generate_converted_metadata( $child, $upload['file'], $parent );
			$this->assertArrayHasKey( 'thumbnail', $child_meta['sizes'] );
			$this->assertArrayNotHasKey( 'site_icon-270', $child_meta['sizes'] );
		} finally {
			wp_delete_attachment( $parent, true );
			wp_delete_attachment( $child, true );
		}
	}

	/**
	 * @param string $file Path.
	 * @return int
	 */
	private function attachment( $file ) {
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => 'w3tc-test',
				'post_status'    => 'inherit',
			),
			$file
		);
		$this->assertGreaterThan( 0, $id );
		return $id;
	}

	/**
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return string
	 */
	private function png( $width, $height ) {
		$image = imagecreatetruecolor( $width, $height );
		ob_start();
		imagepng( $image );
		imagedestroy( $image );
		return ob_get_clean();
	}
}
