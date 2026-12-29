<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 * Source: scripts/templates/plugin-kernel/Feature_Settings.clean.php.tpl
 * Regenerate with: scripts/sync-plugin-kernel
 */
/**
 * Native feature settings helper.
 *
 * @package PressWOW\Redirect\Admin
 */

declare( strict_types=1 );

namespace PressWOW\Redirect\Admin;

/**
 * Renders and stores feature-local settings from feature schema files.
 */
class Feature_Settings {

	/** @var array<string, mixed> Request-level option snapshots. */
	private array $memo = array();

	/** @var array<string, array<int, array<string, mixed>>> Request-level decoded settings schemas keyed by file path. */
	private array $schema_cache = array();

	private static ?self $shared = null;

	public function __construct() {
		$this->register_cache_hooks();
	}

	/**
	 * Check whether a feature has settings.
	 *
	 * @param array<string, mixed> $feature Feature data.
	 * @return bool
	 */
	public function has_settings( array $feature ): bool {
		$file = $this->get_settings_file( $feature );

		return '' !== $file && is_file( $file );
	}

	/**
	 * Get the option name for a feature.
	 *
	 * @param string $slug Feature slug.
	 * @return string
	 */
	public function get_option_name( string $slug ): string {
		return 'pwredir_feature_' . str_replace( '-', '_', sanitize_key( $slug ) ) . '_settings';
	}

	/**
	 * Get settings for a feature.
	 *
	 * @param string               $slug    Feature slug.
	 * @param array<string, mixed> $feature Feature data.
	 * @return array<string, mixed>
	 */
	public function get_settings( string $slug, array $feature ): array {
		$option_name = $this->get_option_name( $slug );
		$settings    = $this->read_option( $option_name, null );

		if ( is_array( $settings ) ) {
			return $settings;
		}

		return $this->sanitize_settings( $this->get_schema( $feature ), array() );
	}

	/**
	 * Save feature settings from submitted data.
	 *
	 * @param string               $slug    Feature slug.
	 * @param array<string, mixed> $feature Feature data.
	 * @param array<string, mixed> $raw     Raw submitted settings.
	 * @return void
	 */
	public function save( string $slug, array $feature, array $raw ): void {
		$schema      = $this->get_schema( $feature );
		$option_name = $this->get_option_name( $slug );
		$existing    = $this->read_option( $option_name, array() );
		$settings    = $this->sanitize_settings( $schema, $raw, is_array( $existing ) ? $existing : array() );

		$updated = update_option( $option_name, $settings, false );
		if ( ! $updated ) {
			wp_set_option_autoload( $option_name, false );
		}
		$this->memo[ $option_name ] = $settings;
	}

	/**
	 * Render a native settings form.
	 *
	 * @param string               $slug     Feature slug.
	 * @param array<string, mixed> $feature  Feature data.
	 * @param string               $form_url Form action URL.
	 * @return void
	 */
	public function render_form( string $slug, array $feature, string $form_url ): void {
		$schema   = $this->get_schema( $feature );
		$settings = $this->get_settings( $slug, $feature );
		?>
		<form method="post" action="<?php echo esc_url( $form_url ); ?>" class="pwredir-feature-settings-form">
		<?php wp_nonce_field( 'pwredir_save_settings_' . $slug ); ?>
			<input type="hidden" name="pwredir_save_settings" value="1" />
			<input type="hidden" name="pwredir_feature" value="<?php echo esc_attr( $slug ); ?>" />
			<table class="form-table" role="presentation">
				<tbody>
		<?php foreach ( $schema as $field ) : ?>
			<?php $this->render_field( $field, $settings ); ?>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php submit_button( __( 'Save Settings', 'presswow-redirect' ), 'primary', 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * Get a saved setting value from a native feature option.
	 *
	 * @param string $option_name Feature option name.
	 * @param string $key         Setting key.
	 * @param mixed  $default_value Default value.
	 * @return mixed
	 */
	public static function get_value( string $option_name, string $key, mixed $default_value = null ): mixed {
		$settings = self::shared()->read_option( $option_name, array() );
		if ( is_array( $settings ) && array_key_exists( $key, $settings ) ) {
			return $settings[ $key ];
		}

		return $default_value;
	}

	public static function has_value( string $option_name, string $key ): bool {
		$settings = self::shared()->read_option( $option_name, array() );

		return is_array( $settings ) && array_key_exists( $key, $settings );
	}

	public static function set_value( string $option_name, string $key, mixed $value ): bool {
		$repository       = self::shared();
		$settings         = $repository->read_option( $option_name, array() );
		$settings         = is_array( $settings ) ? $settings : array();
		$settings[ $key ] = $value;
		$updated          = update_option( $option_name, $settings, false );
		if ( ! $updated ) {
			wp_set_option_autoload( $option_name, false );
		}
		$repository->memo[ $option_name ] = $settings;

		return $updated;
	}

	public static function get_string( string $option_name, string $key, string $default_value = '' ): string {
		$value = self::get_value( $option_name, $key, $default_value );

		return is_scalar( $value ) ? (string) $value : $default_value;
	}

	public static function get_int( string $option_name, string $key, int $default_value = 0 ): int {
		$value = self::get_value( $option_name, $key, $default_value );

		return is_numeric( $value ) ? (int) $value : $default_value;
	}

	public static function get_bool( string $option_name, string $key, bool $default_value = false ): bool {
		$value = self::get_value( $option_name, $key, $default_value );

		return is_bool( $value ) ? $value : ( ( is_int( $value ) || is_string( $value ) ) ? rest_sanitize_boolean( $value ) : $default_value );
	}

	/**
	 * @param array<mixed> $default_value Default value.
	 * @return array<mixed>
	 */
	public static function get_array( string $option_name, string $key, array $default_value = array() ): array {
		$value = self::get_value( $option_name, $key, $default_value );

		return is_array( $value ) ? $value : $default_value;
	}

	public function handle_option_change( string $option ): void {
		unset( $this->memo[ $option ] );
	}

	/**
	 * Render a field row.
	 *
	 * @param array<string, mixed> $field    Field schema.
	 * @param array<string, mixed> $settings Saved settings.
	 * @return void
	 */
	private function render_field( array $field, array $settings ): void {
		$type  = (string) ( $field['type'] ?? '' );
		$name  = (string) ( $field['name'] ?? '' );
		$label = (string) ( $field['label'] ?? $name );

		if ( 'tab' === $type ) {
			echo '<tr><th colspan="2"><h3>' . esc_html( $label ) . '</h3></th></tr>';
			return;
		}

		if ( 'message' === $type ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>';
			$this->render_message_field( $field );
			echo '</td></tr>';
			return;
		}

		if ( '' === $name ) {
			return;
		}

		if ( ! $this->is_field_available( $field ) ) {
			return;
		}

		$value = $settings[ $name ] ?? $this->get_default( $field );
		echo '<tr><th scope="row"><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label></th><td>';
		$this->render_input( $field, $value );
		$this->render_description( $field );
		echo '</td></tr>';
	}

	/**
	 * Render an input by field type.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param mixed                $value Saved value.
	 * @return void
	 */
	private function render_input( array $field, mixed $value ): void {
		$type         = (string) ( $field['type'] ?? 'text' );
		$name         = (string) ( $field['name'] ?? '' );
		$scalar_value = is_scalar( $value ) ? (string) $value : '';

		match ( $type ) {
			'number'      => $this->render_number( $field, $scalar_value ),
			'email'       => printf( '<input type="email" id="%1$s" name="settings[%1$s]" value="%2$s" class="regular-text" />', esc_attr( $name ), esc_attr( $scalar_value ) ),
			'time'        => printf( '<input type="time" id="%1$s" name="settings[%1$s]" value="%2$s" class="regular-text" />', esc_attr( $name ), esc_attr( $scalar_value ) ),
			'checkbox'    => $this->render_checkbox_group( $field, is_array( $value ) ? $value : array() ),
			'taxonomy'    => $this->render_taxonomy_select( $field, absint( $scalar_value ) ),
			default       => printf( '<input type="text" id="%1$s" name="settings[%1$s]" value="%2$s" class="regular-text" />', esc_attr( $name ), esc_attr( $scalar_value ) ),
		};
	}

	/**
	 * Render a number input with optional min, max, and step attributes.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param string               $value Saved value.
	 * @return void
	 */
	private function render_number( array $field, string $value ): void {
		$name = (string) ( $field['name'] ?? '' );
		$min  = isset( $field['min'] ) && is_scalar( $field['min'] ) && '' !== (string) $field['min']
		? ' min="' . esc_attr( (string) $field['min'] ) . '"'
		: '';
		$max  = isset( $field['max'] ) && is_scalar( $field['max'] ) && '' !== (string) $field['max']
		? ' max="' . esc_attr( (string) $field['max'] ) . '"'
		: '';
		$step = isset( $field['step'] ) && is_scalar( $field['step'] ) && '' !== (string) $field['step']
		? ' step="' . esc_attr( (string) $field['step'] ) . '"'
		: '';

		printf(
			'<input type="number" id="%1$s" name="settings[%1$s]" value="%2$s" class="small-text"%3$s%4$s%5$s />',
			esc_attr( $name ),
			esc_attr( $value ),
			$min, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped attribute fragment.
			$max, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped attribute fragment.
			$step // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-escaped attribute fragment.
		);
	}

	/**
	 * Render checkbox choices.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param array<int, mixed>    $value Saved values.
	 * @return void
	 */
	private function render_checkbox_group( array $field, array $value ): void {
		$name    = (string) ( $field['name'] ?? '' );
		$choices = $this->get_choices( $field );

		foreach ( $choices as $choice_value => $choice_label ) {
			printf(
				'<label style="display:block;margin-bottom:4px;"><input type="checkbox" name="settings[%1$s][]" value="%2$s" %3$s /> %4$s</label>',
				esc_attr( $name ),
				esc_attr( (string) $choice_value ),
				checked( in_array( (string) $choice_value, array_map( 'strval', $value ), true ), true, false ),
				esc_html( (string) $choice_label )
			);
		}
	}

	/**
	 * Render taxonomy select.
	 *
	 * @param array<string, mixed> $field   Field schema.
	 * @param int                  $value   Saved value.
	 * @return void
	 */
	private function render_taxonomy_select( array $field, int $value ): void {
		$name     = (string) ( $field['name'] ?? '' );
		$taxonomy = (string) ( $field['taxonomy'] ?? '' );
		$terms    = '' !== $taxonomy ? get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		) : array();

		if ( is_wp_error( $terms ) ) {
			$terms = array();
		}

		echo '<select id="' . esc_attr( $name ) . '" name="settings[' . esc_attr( $name ) . ']">';
		echo '<option value="0">' . esc_html__( 'None', 'presswow-redirect' ) . '</option>';
		foreach ( $terms as $term ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( (string) $term->term_id ), selected( $value, $term->term_id, false ), esc_html( $term->name ) );
		}
		echo '</select>';
	}

	/**
	 * Render a message field.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return void
	 */
	private function render_message_field( array $field ): void {
		$message = (string) ( $field['message'] ?? '' );
		if ( '' !== $message ) {
			echo wp_kses_post( wpautop( $message ) );
		}

		$this->render_description( $field );
	}

	/**
	 * Render field description.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return void
	 */
	private function render_description( array $field ): void {
		$description = $this->get_description( $field );
		if ( '' !== $description ) {
			echo '<p class="description">' . esc_html( $description ) . '</p>';
		}
	}

	/**
	 * Get field choices, including dynamic choices.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return array<string, string>
	 */
	private function get_choices( array $field ): array {
		$choices = is_array( $field['choices'] ?? null ) ? $field['choices'] : array();

		return $choices;
	}

	/**
	 * Get schema fields.
	 *
	 * @param array<string, mixed> $feature Feature data.
	 * @return array<int, array<string, mixed>>
	 */
	private function get_schema( array $feature ): array {
		$file = $this->get_settings_file( $feature );
		if ( '' === $file ) {
			return array();
		}

		if ( array_key_exists( $file, $this->schema_cache ) ) {
			return $this->schema_cache[ $file ];
		}

		if ( ! is_file( $file ) ) {
			$this->schema_cache[ $file ] = array();
			return array();
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads plugin-local feature settings schema.
		$json = file_get_contents( $file );
		$data = false !== $json ? json_decode( $json, true ) : null;

		$this->schema_cache[ $file ] = is_array( $data['fields'] ?? null ) ? $data['fields'] : array();
		return $this->schema_cache[ $file ];
	}

	/**
	 * Get the settings schema file path.
	 *
		 * @param array<string, mixed> $feature Feature data.
		 * @return string
		 */
	private function get_settings_file( array $feature ): string {
		$path = $feature['path'] ?? '';
		if ( ! is_string( $path ) ) {
			return '';
		}

		return '' === $path ? '' : trailingslashit( $path ) . 'settings.json';
	}

	/**
	 * Sanitize settings by schema.
	 *
	 * @param array<int, array<string, mixed>> $schema Schema fields.
	 * @param array<string, mixed>             $raw    Raw settings.
	 * @param array<string, mixed>             $existing Existing settings.
	 * @return array<string, mixed>
	 */
	private function sanitize_settings( array $schema, array $raw, array $existing = array() ): array {
		$settings = $existing;

		foreach ( $schema as $field ) {
			$name = (string) ( $field['name'] ?? '' );
			$type = (string) ( $field['type'] ?? '' );
			if ( '' === $name || in_array( $type, array( 'tab', 'message' ), true ) ) {
				continue;
			}

			if ( ! $this->is_field_available( $field ) ) {
				$settings[ $name ] = array_key_exists( $name, $existing ) ? $existing[ $name ] : $this->get_default( $field );
				continue;
			}

			$fallback = match ( $type ) {
				'checkbox' => array(),
				default    => $this->get_default( $field ),
			};
			$settings[ $name ] = $this->sanitize_value( $field, $raw[ $name ] ?? $fallback );
		}

		return $settings;
	}

	private static function shared(): self {
		if ( null === self::$shared ) {
			self::$shared = new self();
		}
		self::$shared->register_cache_hooks();

		return self::$shared;
	}

	private function register_cache_hooks(): void {
		$callback = array( $this, 'handle_option_change' );
		if ( false !== has_action( 'updated_option', $callback ) ) {
			return;
		}
		$this->memo = array();
		add_action( 'added_option', $callback );
		add_action( 'updated_option', $callback );
		add_action( 'deleted_option', $callback );
	}

	private function read_option( string $option_name, mixed $default_value ): mixed {
		if ( ! array_key_exists( $option_name, $this->memo ) ) {
			$this->memo[ $option_name ] = get_option( $option_name, $default_value );
		}

		return $this->memo[ $option_name ];
	}

	/**
	 * Sanitize a single value.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param mixed                $value Raw value.
	 * @return mixed
	 */
	private function sanitize_value( array $field, mixed $value ): mixed {
		$type = (string) ( $field['type'] ?? 'text' );

		if ( 'number' === $type ) {
			return $this->sanitize_number( $field, $value );
		}

		if ( 'taxonomy' === $type ) {
			return absint( is_scalar( $value ) ? $value : 0 );
		}

		if ( 'checkbox' === $type ) {
			if ( ! is_array( $value ) ) {
				return array();
			}

			$sanitized = array();
			foreach ( $value as $item ) {
				if ( is_scalar( $item ) ) {
					$sanitized[] = sanitize_text_field( (string) $item );
				}
			}

			return $sanitized;
		}

		$default   = $this->get_default( $field );
		$candidate = is_scalar( $value ) ? (string) $value : ( is_scalar( $default ) ? (string) $default : '' );

		if ( 'email' === $type ) {
			return sanitize_email( $candidate );
		}

		return sanitize_text_field( $candidate );
	}

	/**
	 * Sanitize and clamp a numeric setting against schema bounds.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @param mixed                $value Raw setting value.
	 * @return int
	 */
	private function sanitize_number( array $field, mixed $value ): int {
		$raw    = is_scalar( $value ) && is_numeric( $value ) ? $value : $this->get_default( $field );
		$number = is_scalar( $raw ) && is_numeric( $raw ) ? (int) $raw : 0;

		if ( isset( $field['min'] ) && is_numeric( $field['min'] ) ) {
			$number = max( (int) $field['min'], $number );
		} elseif ( $number < 0 ) {
			$number = 0;
		}

		if ( isset( $field['max'] ) && is_numeric( $field['max'] ) ) {
			$number = min( (int) $field['max'], $number );
		}

		return $number;
	}

	/**
	 * Get a schema field default.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return mixed
	 */
	private function get_default( array $field ): mixed {
		return $field['default'] ?? null;
	}

	/**
	 * Get a schema field description.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return string
	 */
	private function get_description( array $field ): string {
		return (string) ( $field['description'] ?? '' );
	}

	/**
	 * Check whether a schema field can be used in the current runtime.
	 *
	 * @param array<string, mixed> $field Field schema.
	 * @return bool
	 */
	private function is_field_available( array $field ): bool {
		$requires = (string) ( $field['requires'] ?? '' );

		return '' === $requires || $this->is_requirement_met( $requires );
	}

	/**
	 * Check whether a field requirement is available.
	 *
	 * @param string $requires Requirement key.
	 * @return bool
	 */
	private function is_requirement_met( string $requires ): bool {
		return match ( $requires ) {
			'multilingual' => '' !== self::get_multilingual_provider(),
			default        => false,
		};
	}

	/**
	 * Get the available multilingual provider in deterministic priority order.
	 *
	 * @return string Provider identifier, or an empty string when unavailable.
	 */
	public static function get_multilingual_provider(): string {
		if ( function_exists( 'pwmlang_get_current_language' ) ) {
			return 'presswow-multilanguage';
		}

		return '';
	}
}
