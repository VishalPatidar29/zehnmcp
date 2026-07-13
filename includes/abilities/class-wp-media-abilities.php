<?php
/**
 * WordPress media management MCP abilities.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ZehnMCP_WP_Media_Abilities {

	private $ability_names = array();

	public function get_ability_names(): array {
		return $this->ability_names;
	}

	public function register(): void {
		$this->register_list_media();
		$this->register_upload_media();
		$this->register_upload_file_data();
		$this->register_import_local_file();
		$this->register_get_media();
		$this->register_delete_media();
	}

	public function check_read_permission(): bool {
		return current_user_can( 'upload_files' );
	}

	public function check_upload_permission(): bool {
		return current_user_can( 'upload_files' );
	}

	public function check_delete_permission( $input = null ): bool {
		if ( ! current_user_can( 'upload_files' ) ) {
			return false;
		}
		$attachment_id = absint( $input['attachment_id'] ?? 0 );
		if ( $attachment_id && ! current_user_can( 'delete_post', $attachment_id ) ) {
			return false;
		}
		return true;
	}

	// -------------------------------------------------------------------------
	// list-media
	// -------------------------------------------------------------------------

	private function register_list_media(): void {
		$this->ability_names[] = 'zehnmcp/list-media';

		ZehnMCP_register_ability(
			'zehnmcp/list-media',
			array(
				'label'               => __( 'List Media', 'zehnmcp' ),
				'description'         => __( 'Lists media items from the WordPress Media Library. Filter by MIME type, search, and date.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_media' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'mime_type' => array( 'type' => 'string', 'description' => __( 'MIME type filter: image, video, audio, application, or full type like image/jpeg.', 'zehnmcp' ) ),
						'search'    => array( 'type' => 'string', 'description' => __( 'Search by filename or title.', 'zehnmcp' ) ),
						'per_page'  => array( 'type' => 'integer', 'description' => __( 'Results per page (1-100). Default: 20.', 'zehnmcp' ) ),
						'page'      => array( 'type' => 'integer', 'description' => __( 'Page number. Default: 1.', 'zehnmcp' ) ),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'media' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
						'total' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_list_media( $input = null ) {
		$per_page = min( max( absint( $input['per_page'] ?? 20 ), 1 ), 100 );
		$page     = max( absint( $input['page'] ?? 1 ), 1 );

		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( ! empty( $input['mime_type'] ) ) {
			$args['post_mime_type'] = sanitize_text_field( $input['mime_type'] );
		}
		if ( ! empty( $input['search'] ) ) {
			$args['s'] = sanitize_text_field( $input['search'] );
		}

		$query = new \WP_Query( $args );
		$media = array();

		foreach ( $query->posts as $attachment ) {
			$media[] = array(
				'attachment_id' => $attachment->ID,
				'title'         => $attachment->post_title,
				'filename'      => basename( get_attached_file( $attachment->ID ) ),
				'url'           => wp_get_attachment_url( $attachment->ID ),
				'mime_type'     => $attachment->post_mime_type,
				'date'          => $attachment->post_date,
				'alt_text'      => get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ),
				'caption'       => $attachment->post_excerpt,
			);
		}

		return array(
			'media' => $media,
			'total' => (int) $query->found_posts,
		);
	}

	// -------------------------------------------------------------------------
	// upload-media
	// -------------------------------------------------------------------------

	private function register_upload_media(): void {
		$this->ability_names[] = 'zehnmcp/upload-media';

		ZehnMCP_register_ability(
			'zehnmcp/upload-media',
			array(
				'label'               => __( 'Upload Media (Sideload)', 'zehnmcp' ),
				'description'         => __( 'Downloads an image from an external URL into the WordPress Media Library.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_upload_media' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'url'      => array( 'type' => 'string', 'description' => __( 'External media URL to download.', 'zehnmcp' ) ),
						'title'    => array( 'type' => 'string', 'description' => __( 'Title for the media item.', 'zehnmcp' ) ),
						'alt_text' => array( 'type' => 'string', 'description' => __( 'Alt text for the image.', 'zehnmcp' ) ),
						'caption'  => array( 'type' => 'string', 'description' => __( 'Caption for the media item.', 'zehnmcp' ) ),
					),
					'required'   => array( 'url' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'attachment_id' => array( 'type' => 'integer' ),
						'url'           => array( 'type' => 'string' ),
						'title'         => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_upload_media( $input ) {
		$url = esc_url_raw( $input['url'] ?? '' );
		if ( empty( $url ) ) {
			return new \WP_Error( 'missing_url', __( 'The url parameter is required.', 'zehnmcp' ) );
		}

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		// Use admin-configured timeout; default 30 s when settings are unavailable.
		$timeout  = class_exists( 'ZehnMCP_Rate_Limiter' ) ? ZehnMCP_Rate_Limiter::get_timeout() : 30;
		$tmp_file = download_url( $url, $timeout );
		if ( is_wp_error( $tmp_file ) ) {
			return $tmp_file;
		}

		$filename = basename( wp_parse_url( $url, PHP_URL_PATH ) );
		if ( empty( $filename ) ) {
			$filename = 'media-' . time();
		}

		$file_array = array(
			'name'     => sanitize_file_name( $filename ),
			'tmp_name' => $tmp_file,
		);

		$attachment_id = media_handle_sideload( $file_array, 0 );

		if ( is_wp_error( $attachment_id ) ) {
			if ( file_exists( $tmp_file ) ) {
				wp_delete_file( $tmp_file );
			}
			return $attachment_id;
		}

		// Set title, alt, caption.
		if ( ! empty( $input['title'] ) ) {
			wp_update_post( array( 'ID' => $attachment_id, 'post_title' => sanitize_text_field( $input['title'] ) ) );
		}
		if ( ! empty( $input['alt_text'] ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $input['alt_text'] ) );
		}
		if ( ! empty( $input['caption'] ) ) {
			wp_update_post( array( 'ID' => $attachment_id, 'post_excerpt' => sanitize_text_field( $input['caption'] ) ) );
		}

		return array(
			'attachment_id' => $attachment_id,
			'url'           => wp_get_attachment_url( $attachment_id ),
			'title'         => get_the_title( $attachment_id ),
		);
	}

	// -------------------------------------------------------------------------
	// upload-file-data
	// -------------------------------------------------------------------------

	/**
	 * Registers the upload-file-data ability.
	 *
	 * @since 1.0.0
	 */
	private function register_upload_file_data(): void {
		$this->ability_names[] = 'zehnmcp/upload-file-data';

		ZehnMCP_register_ability(
			'zehnmcp/upload-file-data',
			array(
				'label'               => __( 'Upload File Data', 'zehnmcp' ),
				'description'         => __( 'Uploads a file from the local computer to the WordPress Media Library using base64-encoded file content. The AI agent reads the local file, encodes it as base64, and sends it here. No CDN or external URL needed.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_upload_file_data' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'file_data' => array(
							'type'        => 'string',
							'description' => __( 'Base64-encoded content of the file to upload.', 'zehnmcp' ),
						),
						'filename'  => array(
							'type'        => 'string',
							'description' => __( 'Original filename including extension, e.g. "photo.jpg". Used to determine MIME type.', 'zehnmcp' ),
						),
						'title'     => array(
							'type'        => 'string',
							'description' => __( 'Title for the media item. Defaults to the filename.', 'zehnmcp' ),
						),
						'alt_text'  => array(
							'type'        => 'string',
							'description' => __( 'Alt text for the image.', 'zehnmcp' ),
						),
						'caption'   => array(
							'type'        => 'string',
							'description' => __( 'Caption for the media item.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'file_data', 'filename' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'attachment_id' => array( 'type' => 'integer' ),
						'url'           => array( 'type' => 'string' ),
						'title'         => array( 'type' => 'string' ),
						'mime_type'     => array( 'type' => 'string' ),
						'width'         => array( 'type' => 'integer' ),
						'height'        => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Executes the upload-file-data ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_upload_file_data( $input ) {
		$file_data = $input['file_data'] ?? '';
		$filename  = sanitize_file_name( $input['filename'] ?? '' );

		if ( empty( $file_data ) ) {
			return new \WP_Error( 'missing_file_data', __( 'The file_data parameter is required.', 'zehnmcp' ) );
		}

		if ( empty( $filename ) ) {
			return new \WP_Error( 'missing_filename', __( 'The filename parameter is required (e.g. "photo.jpg").', 'zehnmcp' ) );
		}

		// Validate file type against WordPress allowed mime types.
		$filetype = wp_check_filetype( $filename );
		if ( empty( $filetype['type'] ) ) {
			return new \WP_Error( 'invalid_file_type', __( 'File type is not allowed. Check WordPress allowed file types.', 'zehnmcp' ) );
		}

		// Strip any data URI prefix (data:image/jpeg;base64,...).
		if ( str_contains( $file_data, ',' ) ) {
			$file_data = substr( $file_data, strpos( $file_data, ',' ) + 1 );
		}

		// Decode base64 content.
		$decoded = base64_decode( $file_data, true ); // strict mode
		if ( false === $decoded || empty( $decoded ) ) {
			return new \WP_Error( 'invalid_base64', __( 'Could not decode file_data. Ensure it is valid base64.', 'zehnmcp' ) );
		}

		// Write decoded bytes to a temp file.
		$tmp_path = wp_tempnam( $filename );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $tmp_path, $decoded ) ) {
			wp_delete_file( $tmp_path );
			return new \WP_Error( 'write_failed', __( 'Failed to write file to temporary location.', 'zehnmcp' ) );
		}

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $tmp_path,
		);

		$attachment_id = media_handle_sideload( $file_array, 0 );

		if ( is_wp_error( $attachment_id ) ) {
			if ( file_exists( $tmp_path ) ) {
				wp_delete_file( $tmp_path );
			}
			return $attachment_id;
		}

		// Apply optional metadata.
		$title = sanitize_text_field( $input['title'] ?? '' );
		if ( $title ) {
			wp_update_post( array( 'ID' => $attachment_id, 'post_title' => $title ) );
		}
		if ( ! empty( $input['alt_text'] ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $input['alt_text'] ) );
		}
		if ( ! empty( $input['caption'] ) ) {
			wp_update_post( array( 'ID' => $attachment_id, 'post_excerpt' => sanitize_text_field( $input['caption'] ) ) );
		}

		$metadata = wp_get_attachment_metadata( $attachment_id );

		return array(
			'attachment_id' => $attachment_id,
			'url'           => wp_get_attachment_url( $attachment_id ),
			'title'         => get_the_title( $attachment_id ),
			'mime_type'     => get_post_mime_type( $attachment_id ),
			'width'         => (int) ( $metadata['width'] ?? 0 ),
			'height'        => (int) ( $metadata['height'] ?? 0 ),
		);
	}

	// -------------------------------------------------------------------------
	// import-local-file
	// -------------------------------------------------------------------------

	/**
	 * Registers the import-local-file ability.
	 *
	 * @since 1.0.0
	 */
	private function register_import_local_file(): void {
		$this->ability_names[] = 'zehnmcp/import-local-file';

		ZehnMCP_register_ability(
			'zehnmcp/import-local-file',
			array(
				'label'               => __( 'Import Local File', 'zehnmcp' ),
				'description'         => __( 'Imports an image or file that already exists on the server filesystem into the WordPress Media Library. Provide an absolute path to the file. The file must be inside the WordPress installation directory (ABSPATH).', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_import_local_file' ),
				'permission_callback' => array( $this, 'check_upload_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'file_path' => array(
							'type'        => 'string',
							'description' => __( 'Absolute server filesystem path to the file (e.g. /var/www/html/wp-content/uploads/myimage.jpg). Must be inside ABSPATH.', 'zehnmcp' ),
						),
						'title'     => array(
							'type'        => 'string',
							'description' => __( 'Title for the media item. Defaults to the filename.', 'zehnmcp' ),
						),
						'alt_text'  => array(
							'type'        => 'string',
							'description' => __( 'Alt text for the image.', 'zehnmcp' ),
						),
						'caption'   => array(
							'type'        => 'string',
							'description' => __( 'Caption for the media item.', 'zehnmcp' ),
						),
						'copy'      => array(
							'type'        => 'boolean',
							'description' => __( 'When true (default), copy the file to the uploads directory. When false, register the file in place without moving it.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'file_path' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'attachment_id' => array( 'type' => 'integer' ),
						'url'           => array( 'type' => 'string' ),
						'title'         => array( 'type' => 'string' ),
						'mime_type'     => array( 'type' => 'string' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => false,
						'destructive' => false,
						'idempotent'  => false,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Executes the import-local-file ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_import_local_file( $input ) {
		$file_path = $input['file_path'] ?? '';

		if ( empty( $file_path ) ) {
			return new \WP_Error( 'missing_file_path', __( 'The file_path parameter is required.', 'zehnmcp' ) );
		}

		// Resolve symlinks and normalize path to prevent directory traversal.
		$real_path = realpath( $file_path );
		if ( false === $real_path ) {
			return new \WP_Error( 'file_not_found', __( 'File does not exist at the given path.', 'zehnmcp' ) );
		}

		if ( ! is_file( $real_path ) || ! is_readable( $real_path ) ) {
			return new \WP_Error( 'file_not_readable', __( 'File is not readable.', 'zehnmcp' ) );
		}

		// Security: only allow files inside ABSPATH.
		// Append directory separator to prevent /var/www/html2 matching /var/www/html.
		$real_abspath = realpath( ABSPATH );
		if ( false === $real_abspath || strpos( $real_path, rtrim( $real_abspath, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) !== 0 ) {
			return new \WP_Error( 'path_not_allowed', __( 'File path must be inside the WordPress installation directory.', 'zehnmcp' ) );
		}

		// Validate MIME type — only allow types WordPress considers uploadable.
		$filetype = wp_check_filetype( $real_path );
		if ( empty( $filetype['type'] ) ) {
			return new \WP_Error( 'invalid_file_type', __( 'File type is not allowed by WordPress.', 'zehnmcp' ) );
		}

		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$should_copy = isset( $input['copy'] ) ? (bool) $input['copy'] : true;
		$filename    = basename( $real_path );

		if ( $should_copy ) {
			// Copy to a temp file so media_handle_sideload can move it into uploads.
			$tmp_path = wp_tempnam( $filename );
			if ( ! copy( $real_path, $tmp_path ) ) {
				wp_delete_file( $tmp_path );
				return new \WP_Error( 'copy_failed', __( 'Failed to copy file to temporary location.', 'zehnmcp' ) );
			}

			$file_array = array(
				'name'     => sanitize_file_name( $filename ),
				'tmp_name' => $tmp_path,
			);

			$attachment_id = media_handle_sideload( $file_array, 0 );

			if ( is_wp_error( $attachment_id ) ) {
				if ( file_exists( $tmp_path ) ) {
					wp_delete_file( $tmp_path );
				}
				return $attachment_id;
			}
		} else {
			// Register the file in place without copying.
			// Derive the public URL from the real path relative to ABSPATH.
			$abspath_prefix = rtrim( $real_abspath, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
			$relative_path  = ltrim( str_replace( DIRECTORY_SEPARATOR, '/', str_replace( $abspath_prefix, '', $real_path ) ), '/' );
			$guid           = site_url( '/' . $relative_path );

			$wp_filetype = wp_check_filetype_and_ext( $real_path, $filename );
			if ( empty( $wp_filetype['type'] ) ) {
				return new \WP_Error( 'invalid_file_type', __( 'File type verification failed. The file content may not match its extension.', 'zehnmcp' ) );
			}

			$attachment = array(
				'guid'           => $guid,
				'post_mime_type' => $wp_filetype['type'],
				'post_title'     => sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			);

			$attachment_id = wp_insert_attachment( $attachment, $real_path, 0 );

			if ( is_wp_error( $attachment_id ) ) {
				return $attachment_id;
			}

			$metadata = wp_generate_attachment_metadata( $attachment_id, $real_path );
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		// Apply optional metadata.
		$title = sanitize_text_field( $input['title'] ?? '' );
		if ( $title ) {
			wp_update_post( array( 'ID' => $attachment_id, 'post_title' => $title ) );
		}
		if ( ! empty( $input['alt_text'] ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $input['alt_text'] ) );
		}
		if ( ! empty( $input['caption'] ) ) {
			wp_update_post( array( 'ID' => $attachment_id, 'post_excerpt' => sanitize_text_field( $input['caption'] ) ) );
		}

		return array(
			'attachment_id' => $attachment_id,
			'url'           => wp_get_attachment_url( $attachment_id ),
			'title'         => get_the_title( $attachment_id ),
			'mime_type'     => get_post_mime_type( $attachment_id ),
		);
	}

	// -------------------------------------------------------------------------
	// get-media
	// -------------------------------------------------------------------------

	private function register_get_media(): void {
		$this->ability_names[] = 'zehnmcp/get-media';

		ZehnMCP_register_ability(
			'zehnmcp/get-media',
			array(
				'label'               => __( 'Get Media Details', 'zehnmcp' ),
				'description'         => __( 'Returns full details of a media attachment including all sizes, metadata, and alt text.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_media' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'attachment_id' => array( 'type' => 'integer', 'description' => __( 'The attachment ID.', 'zehnmcp' ) ),
					),
					'required' => array( 'attachment_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'media' => array( 'type' => 'object' ) ),
				),
				'meta'                => array(
					'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_get_media( $input ) {
		$id = absint( $input['attachment_id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( 'missing_id', __( 'The attachment_id is required.', 'zehnmcp' ) );
		}

		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return new \WP_Error( 'not_found', __( 'Attachment not found.', 'zehnmcp' ) );
		}

		$metadata = wp_get_attachment_metadata( $id );
		$sizes    = array();
		if ( ! empty( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size_name => $size_data ) {
				$sizes[ $size_name ] = array(
					'url'    => wp_get_attachment_image_url( $id, $size_name ),
					'width'  => $size_data['width'] ?? 0,
					'height' => $size_data['height'] ?? 0,
				);
			}
		}

		return array(
			'media' => array(
				'attachment_id' => $id,
				'title'         => $post->post_title,
				'url'           => wp_get_attachment_url( $id ),
				'mime_type'     => $post->post_mime_type,
				'alt_text'      => get_post_meta( $id, '_wp_attachment_image_alt', true ),
				'caption'       => $post->post_excerpt,
				'description'   => $post->post_content,
				'width'         => $metadata['width'] ?? 0,
				'height'        => $metadata['height'] ?? 0,
				'file'          => $metadata['file'] ?? '',
				'sizes'         => $sizes,
			),
		);
	}

	// -------------------------------------------------------------------------
	// delete-media
	// -------------------------------------------------------------------------

	private function register_delete_media(): void {
		$this->ability_names[] = 'zehnmcp/delete-media';

		ZehnMCP_register_ability(
			'zehnmcp/delete-media',
			array(
				'label'               => __( 'Delete Media', 'zehnmcp' ),
				'description'         => __( 'Permanently deletes a media attachment and its files.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_delete_media' ),
				'permission_callback' => array( $this, 'check_delete_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'attachment_id' => array( 'type' => 'integer', 'description' => __( 'The attachment ID to delete.', 'zehnmcp' ) ),
					),
					'required' => array( 'attachment_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array( 'success' => array( 'type' => 'boolean' ) ),
				),
				'meta'                => array(
					'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function execute_delete_media( $input ) {
		$id = absint( $input['attachment_id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( 'missing_id', __( 'The attachment_id is required.', 'zehnmcp' ) );
		}

		$result = wp_delete_attachment( $id, true );
		if ( ! $result ) {
			return new \WP_Error( 'delete_failed', __( 'Failed to delete attachment.', 'zehnmcp' ) );
		}

		return array( 'success' => true );
	}
}
