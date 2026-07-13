<?php
/**
 * Contact Form 7 read-only abilities.
 *
 * Provides MCP tools to list and inspect Contact Form 7 forms.
 * Requires the Contact Form 7 plugin (WPCF7) to be active.
 *
 * @package ZehnMCP
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers MCP abilities for Contact Form 7.
 *
 * @since 1.0.0
 */
class ZehnMCP_CF7_Abilities {

	/**
	 * Names of all abilities registered by this class.
	 *
	 * @var string[]
	 */
	private $ability_names = array();

	/**
	 * Returns the names of all registered abilities.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/**
	 * Registers all CF7 abilities.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		$this->register_list_cf7_forms();
		$this->register_get_cf7_form();
	}

	/**
	 * Permission check for read-only CF7 operations.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function check_read_permission(): bool {
		return current_user_can( 'wpcf7_edit_contact_forms' );
	}

	// =========================================================================
	// list-cf7-forms
	// =========================================================================

	/**
	 * Registers the list-cf7-forms ability.
	 *
	 * @since 1.0.0
	 */
	private function register_list_cf7_forms(): void {
		$this->ability_names[] = 'zehnmcp/list-cf7-forms';

		ZehnMCP_register_ability(
			'zehnmcp/list-cf7-forms',
			array(
				'label'               => __( 'List CF7 Forms', 'zehnmcp' ),
				'description'         => __( 'Returns a list of all Contact Form 7 forms including their ID, title, and shortcode.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_list_cf7_forms' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'per_page' => array(
							'type'        => 'integer',
							'description' => __( 'Number of forms to return per page (1–100, default 20).', 'zehnmcp' ),
						),
						'page'     => array(
							'type'        => 'integer',
							'description' => __( 'Page number to return (default 1).', 'zehnmcp' ),
						),
						'search'   => array(
							'type'        => 'string',
							'description' => __( 'Optional search string to filter forms by title.', 'zehnmcp' ),
						),
					),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'forms'       => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'form_id'   => array( 'type' => 'integer' ),
									'title'     => array( 'type' => 'string' ),
									'shortcode' => array( 'type' => 'string' ),
									'locale'    => array( 'type' => 'string' ),
								),
							),
						),
						'total'       => array( 'type' => 'integer' ),
						'total_pages' => array( 'type' => 'integer' ),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Executes the list-cf7-forms ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_list_cf7_forms( $input ) {
		$per_page = min( max( absint( $input['per_page'] ?? 20 ), 1 ), 100 );
		$page     = max( absint( $input['page'] ?? 1 ), 1 );
		$search   = sanitize_text_field( $input['search'] ?? '' );

		$query_args = array(
			'post_type'      => 'wpcf7_contact_form',
			'post_status'    => 'publish',
			'posts_per_page' => $per_page,
			'paged'          => $page,
			'orderby'        => 'title',
			'order'          => 'ASC',
		);

		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}

		$query = new \WP_Query( $query_args );
		$forms = array();

		foreach ( $query->posts as $post ) {
			$form = \WPCF7_ContactForm::get_instance( $post->ID );
			if ( ! $form ) {
				continue;
			}

			$forms[] = array(
				'form_id'   => $form->id(),
				'title'     => $form->title(),
				'shortcode' => $form->shortcode(),
				'locale'    => $form->locale(),
			);
		}

		return array(
			'forms'       => $forms,
			'total'       => (int) $query->found_posts,
			'total_pages' => (int) $query->max_num_pages,
		);
	}

	// =========================================================================
	// get-cf7-form
	// =========================================================================

	/**
	 * Registers the get-cf7-form ability.
	 *
	 * @since 1.0.0
	 */
	private function register_get_cf7_form(): void {
		$this->ability_names[] = 'zehnmcp/get-cf7-form';

		ZehnMCP_register_ability(
			'zehnmcp/get-cf7-form',
			array(
				'label'               => __( 'Get CF7 Form', 'zehnmcp' ),
				'description'         => __( 'Returns full details for a single Contact Form 7 form: field tags, form body markup, and mail settings.', 'zehnmcp' ),
				'category'            => 'zehnmcp',
				'execute_callback'    => array( $this, 'execute_get_cf7_form' ),
				'permission_callback' => array( $this, 'check_read_permission' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'form_id' => array(
							'type'        => 'integer',
							'description' => __( 'The ID of the Contact Form 7 form to retrieve.', 'zehnmcp' ),
						),
					),
					'required'   => array( 'form_id' ),
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'form' => array(
							'type'       => 'object',
							'properties' => array(
								'form_id'     => array( 'type' => 'integer' ),
								'title'       => array( 'type' => 'string' ),
								'shortcode'   => array( 'type' => 'string' ),
								'locale'      => array( 'type' => 'string' ),
								'form_body'   => array( 'type' => 'string' ),
								'fields'      => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'type'     => array( 'type' => 'string' ),
											'name'     => array( 'type' => 'string' ),
											'required' => array( 'type' => 'boolean' ),
											'options'  => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ),
										),
									),
								),
								'mail'        => array( 'type' => 'object' ),
								'messages'    => array( 'type' => 'object' ),
							),
						),
					),
				),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => true,
						'destructive' => false,
						'idempotent'  => true,
					),
					'show_in_rest' => true,
				),
			)
		);
	}

	/**
	 * Executes the get-cf7-form ability.
	 *
	 * @since 1.0.0
	 *
	 * @param array $input Ability input.
	 * @return array|\WP_Error
	 */
	public function execute_get_cf7_form( $input ) {
		$form_id = absint( $input['form_id'] ?? 0 );

		if ( ! $form_id ) {
			return new \WP_Error( 'missing_form_id', __( 'The form_id parameter is required.', 'zehnmcp' ) );
		}

		$form = \WPCF7_ContactForm::get_instance( $form_id );

		if ( ! $form ) {
			return new \WP_Error( 'form_not_found', __( 'Contact Form 7 form not found.', 'zehnmcp' ) );
		}

		$fields    = $this->parse_form_fields( $form );
		$mail      = $form->prop( 'mail' );
		$messages  = $form->prop( 'messages' );

		return array(
			'form' => array(
				'form_id'   => $form->id(),
				'title'     => $form->title(),
				'shortcode' => $form->shortcode(),
				'locale'    => $form->locale(),
				'form_body' => $form->prop( 'form' ),
				'fields'    => $fields,
				'mail'      => is_array( $mail ) ? $mail : array(),
				'messages'  => is_array( $messages ) ? $messages : array(),
			),
		);
	}

	/**
	 * Parses form tags from a CF7 form and returns a structured field list.
	 *
	 * @since 1.0.0
	 *
	 * @param \WPCF7_ContactForm $form The CF7 form instance.
	 * @return array[]
	 */
	private function parse_form_fields( \WPCF7_ContactForm $form ): array {
		$fields  = array();
		$manager = \WPCF7_FormTagsManager::get_instance();
		$tags    = $manager->scan( $form->prop( 'form' ) );

		foreach ( $tags as $tag ) {
			// Skip non-input tags (like submit, response, etc.).
			if ( empty( $tag->name ) ) {
				continue;
			}

			$type     = $tag->type;
			$required = str_ends_with( $type, '*' );
			$base     = rtrim( $type, '*' );

			$fields[] = array(
				'type'     => $base,
				'name'     => $tag->name,
				'required' => $required,
				'options'  => array_values( array_filter( (array) $tag->values ) ),
			);
		}

		return $fields;
	}
}
