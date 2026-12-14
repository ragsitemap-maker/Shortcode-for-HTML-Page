<?php
namespace SFHP;

defined( 'ABSPATH' ) || exit;

final class Shortcode {
	/** Request-local marker => document ID/options, never a copy of stored HTML. */
	private static $pending_inline = array();
	private static $buffering_template = false;

	/** Block themes format the whole template after the_content has already finished. */
	public static function prepare_template( $template ) {
		if ( ! self::$buffering_template && ! is_admin() && ! wp_doing_ajax() && ! wp_is_json_request() && ! is_feed() ) {
			// Start outside theme/builder-owned buffers. WordPress flushes this response
			// buffer at shutdown; its callback replaces only markers registered by us.
			self::$buffering_template = ob_start( array( self::class, 'finish_output' ) );
		}
		return $template;
	}

	/** Shared admission for both renderers; there is only one stored source. */
	private static function document( $value ) {
		$id   = Library::parse_id( $value );
		$post = $id ? Library::get( $id ) : null;
		if ( ! $post ) {
			return null;
		}
		$source = get_post_meta( $id, '_sfhp_source', true );
		return is_string( $source ) && '' !== $source ? array( 'post' => $post, 'source' => $source ) : null;
	}

	public static function render_inline( $atts ) {
		$atts = shortcode_atts( array( 'id' => '', 'overflow_fix' => 'no' ), is_array( $atts ) ? $atts : array(), 'sfhp_html_inline' );
		$document = self::document( $atts['id'] );
		if ( ! $document ) {
			return '';
		}
		$fix = 'yes' === $atts['overflow_fix'];
		$styles = $fix ? self::overflow_fix_styles() : '';
		if ( self::$buffering_template || doing_filter( 'the_content' ) ) {
			// The core Shortcode block runs before wptexturize/convert_chars. Defer raw
			// source until the content pipeline finishes, so && and script strings survive.
			$marker = '<div data-sfhp-inline-pending="' . wp_generate_uuid4() . '"></div>';
			self::$pending_inline[ $marker ] = array( 'id' => $document['post']->ID, 'overflow_fix' => $fix );
			return $styles . $marker;
		}
		// Intentional trusted HTML sink: uploads require manage_options + unfiltered_html.
		// No PHP eval or recursive shortcode expansion; iframe remains the existing tag.
		return $styles . self::inline_markup( $document, $fix );
	}

	private static function inline_markup( $document, $fix ) {
		// A hidden sibling marks page opt-in without wrapping or rewriting the source.
		return ( $fix ? '<span hidden data-sfhp-overflow-fix="yes"></span>' : '' ) . $document['source'];
	}

	private static function overflow_fix_styles() {
		$handle = 'sfhp-inline-overflow-fix';
		wp_enqueue_style( $handle, plugins_url( 'assets/inline-fix.css', SFHP_FILE ), array(), SFHP_VERSION );
		if ( wp_style_is( $handle, 'done' ) ) {
			return '';
		}
		// Shortcodes can run after wp_head. Print through WordPress here, ahead of
		// the uploaded scripts, rather than waiting for the final response callback.
		ob_start();
		try {
			wp_print_styles( array( $handle ) );
			return ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}

	public static function finish_inline( $content ) {
		global $wp_current_filter;
		// Nested the_content calls must leave markers intact for the outer formatter.
		if ( self::$buffering_template || count( array_keys( $wp_current_filter, 'the_content', true ) ) > 1 ) {
			return $content;
		}
		return self::replace_inline( $content );
	}

	public static function finish_output( $output, $phase ) {
		try {
			return ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) ? $output : self::replace_inline( $output );
		} finally {
			if ( $phase & PHP_OUTPUT_HANDLER_FINAL ) {
				self::$buffering_template = false;
			}
		}
	}

	private static function replace_inline( $content ) {
		$replacements = array();
		foreach ( self::$pending_inline as $marker => $options ) {
			if ( false === strpos( $content, $marker ) ) {
				continue;
			}
			$document = self::document( $options['id'] );
			$replacements[ $marker ] = $document ? self::inline_markup( $document, $options['overflow_fix'] ) : '';
		}
		// strtr performs one pass: marker-like text within uploaded source is not run.
		return $replacements ? strtr( $content, $replacements ) : $content;
	}

	public static function render( $atts ) {
		$atts = shortcode_atts(
			array( 'id' => '', 'height' => '600', 'auto_height' => 'yes' ),
			is_array( $atts ) ? $atts : array(),
			'sfhp_html'
		);
		$document = self::document( $atts['id'] );
		if ( ! $document ) {
			return '';
		}
		$post   = $document['post'];
		$source = $document['source'];
		$height = Library::parse_id( $atts['height'] );
		$height = $height >= 100 && $height <= 20000 ? $height : 600;
		$auto   = 'yes' === $atts['auto_height'];
		if ( $auto ) {
			wp_enqueue_script( 'sfhp-frontend', plugins_url( 'assets/frontend.js', SFHP_FILE ), array(), SFHP_VERSION, true );
			// This helper runs in the isolated document, never in the WordPress window.
			$source .= sprintf( "\n<script src=\"%s\"></script>", esc_url( plugins_url( 'assets/frame.js', SFHP_FILE ) ) );
		}
		return sprintf(
			'<iframe class="sfhp-frame" title="%s" sandbox="allow-scripts allow-forms allow-modals allow-popups allow-downloads" referrerpolicy="no-referrer" loading="lazy" width="100%%" height="%d" style="display:block;width:100%%;max-width:100%%;border:0;height:%dpx" data-sfhp-auto="%s" srcdoc="%s"></iframe>',
			esc_attr( $post->post_title ),
			$height,
			$height,
			$auto ? 'yes' : 'no',
			esc_attr( $source )
		);
	}
}
