<?php
namespace SFHP;

defined( 'ABSPATH' ) || exit;

/** The single persistence owner; HTML is inert text in post meta. */
final class Library {
	const TYPE = 'sfhp_document';
	const FOLDER = 'sfhp_folder';

	public static function register() {
		register_post_type(
			self::TYPE,
			array(
				'label'               => 'HTML Documents',
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'can_export'          => false,
				'map_meta_cap'        => true,
			)
		);
		register_taxonomy( self::FOLDER, self::TYPE, array(
			'public' => false, 'publicly_queryable' => false, 'show_ui' => false,
			'show_in_rest' => false, 'show_in_nav_menus' => false,
			'rewrite' => false, 'query_var' => false, 'hierarchical' => false,
			'capabilities' => array( 'manage_terms' => 'manage_options', 'edit_terms' => 'manage_options', 'delete_terms' => 'manage_options', 'assign_terms' => 'manage_options' ),
		) );
	}

	/** Zero is the virtual unclassified folder, never a stored term. */
	public static function validate_folder( $value ) {
		if ( 0 === $value || '0' === $value ) {
			return 0;
		}
		$id = self::parse_id( $value );
		$term = $id ? get_term( $id, self::FOLDER ) : null;
		return $term instanceof \WP_Term ? $id : new \WP_Error( 'sfhp_folder', __( '找不到此分類，請重新整理後重試。', 'shortcode-for-html-page' ) );
	}

	public static function folders() {
		return get_terms( array( 'taxonomy' => self::FOLDER, 'hide_empty' => false, 'orderby' => 'term_id', 'order' => 'ASC' ) );
	}

	public static function save_folder( $name, $id = 0 ) {
		if ( ! is_string( $name ) ) {
			return new \WP_Error( 'sfhp_folder_name', __( '請輸入分類名稱。', 'shortcode-for-html-page' ) );
		}
		$name = sanitize_text_field( $name );
		if ( 1 !== preg_match( '/\A.{1,60}\z/us', $name ) ) {
			return new \WP_Error( 'sfhp_folder_name', __( '分類名稱不可空白，且最多 60 個字。', 'shortcode-for-html-page' ) );
		}
		if ( 0 !== $id && ( is_wp_error( self::validate_folder( $id ) ) || ! self::parse_id( $id ) ) ) {
			return new \WP_Error( 'sfhp_folder', __( '找不到要修改的分類。', 'shortcode-for-html-page' ) );
		}
		// Core's name query sanitizes and unslashes, matching term storage encoding.
		$duplicate = get_term_by( 'name', wp_slash( $name ), self::FOLDER );
		if ( in_array( $name, array( __( '全部', 'shortcode-for-html-page' ), __( '未分類', 'shortcode-for-html-page' ) ), true ) || ( $duplicate && (int) $duplicate->term_id !== (int) $id ) ) {
			return new \WP_Error( 'sfhp_folder_name', __( '此分類名稱已存在，請使用其他名稱。', 'shortcode-for-html-page' ) );
		}
		// Both core APIs expect slashed names and unslash before their database write.
		$result = $id ? wp_update_term( $id, self::FOLDER, array( 'name' => wp_slash( $name ) ) ) : wp_insert_term( wp_slash( $name ), self::FOLDER );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$stored = get_term( $result['term_id'], self::FOLDER );
		$expected = wp_unslash( sanitize_term_field( 'name', wp_slash( $name ), 0, self::FOLDER, 'db' ) );
		if ( ! $stored instanceof \WP_Term || $expected !== $stored->name ) {
			return new \WP_Error( 'sfhp_folder_save', __( '無法儲存分類名稱，請重新整理後重試。', 'shortcode-for-html-page' ) );
		}
		return (int) $result['term_id'];
	}

	public static function delete_folder( $value ) {
		$id = self::validate_folder( $value );
		if ( is_wp_error( $id ) || ! $id ) {
			return new \WP_Error( 'sfhp_folder', __( '找不到要移除的分類。', 'shortcode-for-html-page' ) );
		}
		// WordPress removes relationships; the HTML documents themselves are untouched.
		$result = wp_delete_term( $id, self::FOLDER );
		return true === $result && ! get_term( $id, self::FOLDER ) ? true : new \WP_Error( 'sfhp_folder_delete', __( '無法移除分類，請重新整理後重試。', 'shortcode-for-html-page' ) );
	}

	public static function move( $value, $folder ) {
		$id = self::parse_id( $value );
		$folder = self::validate_folder( $folder );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		if ( ! $id || ! self::get( $id ) ) {
			return new \WP_Error( 'sfhp_missing', __( '找不到要移動的項目。', 'shortcode-for-html-page' ) );
		}
		$result = wp_set_object_terms( $id, $folder ? array( $folder ) : array(), self::FOLDER, false );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		// Some DB failures in the core term API return IDs; verify persisted membership.
		$actual = wp_get_object_terms( $id, self::FOLDER, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $actual ) || array_map( 'intval', $actual ) !== ( $folder ? array( $folder ) : array() ) ) {
			return new \WP_Error( 'sfhp_folder_save', __( '無法儲存分類，請重新整理後重試。', 'shortcode-for-html-page' ) );
		}
		return true;
	}

	public static function query_args( $tab = 'all', $page = 1 ) {
		$args = array( 'post_type' => self::TYPE, 'post_status' => 'private', 'posts_per_page' => 20, 'paged' => max( 1, $page ), 'orderby' => 'ID', 'order' => 'DESC', 'update_post_meta_cache' => false, 'update_post_term_cache' => true );
		if ( 'all' !== $tab ) {
			$args['tax_query'] = array( array( 'taxonomy' => self::FOLDER, 'field' => 'term_id', 'terms' => array( (int) $tab ), 'operator' => 0 === (int) $tab ? 'NOT EXISTS' : 'IN' ) );
		}
		return $args;
	}

	/** Strict positive integer parsing: do not normalize arbitrary strings to IDs. */
	public static function parse_id( $value ) {
		if ( ! is_scalar( $value ) || is_bool( $value ) || is_float( $value ) ) {
			return 0;
		}
		$value = (string) $value;
		if ( ! preg_match( '/\A[1-9][0-9]*\z/D', $value ) ) {
			return 0;
		}
		$id = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		return false === $id ? 0 : $id;
	}

	public static function get( $id ) {
		$post = get_post( $id );
		return $post && self::TYPE === $post->post_type && 'private' === $post->post_status ? $post : null;
	}

	public static function create( $filename, $source, $folder = 0 ) {
		$folder = self::validate_folder( $folder );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => self::TYPE,
				'post_status' => 'private',
				'post_title'  => sanitize_text_field( $filename ),
				'post_content' => wp_slash( self::default_item_name( $filename ) ),
				// Listing metadata lives on the post, so listing never loads large sources.
				'post_excerpt' => (string) strlen( $source ),
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return new \WP_Error( 'sfhp_save', __( '無法儲存 HTML，請稍後重試。', 'shortcode-for-html-page' ) );
		}
		// wp_slash counteracts the metadata API's unslashing, preserving JS/JSON exactly.
		$saved = add_post_meta( $id, '_sfhp_source', wp_slash( $source ), true );
		if ( ! $saved ) {
			wp_delete_post( $id, true );
			return new \WP_Error( 'sfhp_save', __( '無法儲存 HTML，請稍後重試。', 'shortcode-for-html-page' ) );
		}
		if ( $folder ) {
			$moved = self::move( $id, $folder );
			if ( is_wp_error( $moved ) ) {
				wp_delete_post( $id, true );
				return $moved;
			}
		}
		return $id;
	}

	public static function delete( $id ) {
		return self::get( $id ) ? (bool) wp_delete_post( $id, true ) : false;
	}

	public static function default_item_name( $filename ) {
		return sanitize_text_field( pathinfo( $filename, PATHINFO_FILENAME ) );
	}

	/** Name lives on the private post, so listing never needs the large source meta. */
	public static function item_name( $document ) {
		if ( ! $document instanceof \WP_Post || self::TYPE !== $document->post_type || 'private' !== $document->post_status ) {
			return '';
		}
		return '' !== $document->post_content ? $document->post_content : self::default_item_name( $document->post_title );
	}

	public static function rename_item( $value, $name ) {
		global $wpdb;
		$id = self::parse_id( $value );
		if ( ! $id || ! self::get( $id ) ) {
			return new \WP_Error( 'sfhp_missing', __( '找不到要修改的項目。', 'shortcode-for-html-page' ) );
		}
		if ( ! is_string( $name ) ) {
			return new \WP_Error( 'sfhp_name', __( '請輸入有效的項目名稱。', 'shortcode-for-html-page' ) );
		}
		$name = sanitize_text_field( $name );
		if ( 1 !== preg_match( '/\A.{1,255}\z/us', $name ) ) {
			return new \WP_Error( 'sfhp_name', __( '項目名稱不可空白，且最多 255 個字。', 'shortcode-for-html-page' ) );
		}
		// A label edit must not change the file's modified time or run article-edit hooks.
		$saved = $wpdb->update( $wpdb->posts, array( 'post_content' => $name ), array( 'ID' => $id, 'post_type' => self::TYPE, 'post_status' => 'private' ), array( '%s' ), array( '%d', '%s', '%s' ) );
		if ( false === $saved ) {
			return new \WP_Error( 'sfhp_rename', __( '無法儲存項目名稱，請稍後重試。', 'shortcode-for-html-page' ) );
		}
		clean_post_cache( $id );
		if ( 0 === $saved ) {
			$document = self::get( $id );
			if ( ! $document || $name !== $document->post_content ) {
				return new \WP_Error( 'sfhp_rename', __( '無法儲存項目名稱，請重新整理後重試。', 'shortcode-for-html-page' ) );
			}
		}
		return $name;
	}

	/** One snapshot for the current filename and source; no public filesystem copy. */
	public static function export( $value ) {
		global $wpdb;
		$id = self::parse_id( $value );
		if ( ! $id ) {
			return null;
		}
		$file = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT p.post_title AS filename, p.post_excerpt AS size, m.meta_value AS source
				FROM {$wpdb->posts} AS p INNER JOIN {$wpdb->postmeta} AS m ON m.post_id = p.ID
				WHERE p.ID = %d AND p.post_type = %s AND p.post_status = %s AND m.meta_key = %s LIMIT 1",
				$id, self::TYPE, 'private', '_sfhp_source'
			),
			ARRAY_A
		);
		if ( ! $file ) {
			return null;
		}
		$file['source'] = maybe_unserialize( $file['source'] );
		return is_string( $file['source'] ) && '' !== $file['source'] ? $file : null;
	}

	/** Replace source and listing metadata together without changing the shortcode ID. */
	public static function replace( $value, $filename, $source ) {
		global $wpdb;
		$id = self::parse_id( $value );
		$document = $id ? self::get( $id ) : null;
		if ( ! $document ) {
			return new \WP_Error( 'sfhp_missing', __( '找不到要更新的 HTML 檔案。', 'shortcode-for-html-page' ) );
		}
		$filename = sanitize_text_field( $filename );
		$modified_gmt = current_time( 'mysql', true );
		// The state spans posts + postmeta. A single prepared statement avoids partial
		// source/name/size updates; ordinary WordPress APIs require separate writes.
		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts} AS sfhp_post
				INNER JOIN {$wpdb->postmeta} AS sfhp_meta ON sfhp_meta.post_id = sfhp_post.ID AND sfhp_meta.meta_key = %s
				SET sfhp_post.post_content = CASE WHEN sfhp_post.post_content = '' THEN %s ELSE sfhp_post.post_content END,
				sfhp_post.post_title = %s, sfhp_post.post_excerpt = %s,
				sfhp_post.post_modified = %s, sfhp_post.post_modified_gmt = %s, sfhp_meta.meta_value = %s
				WHERE sfhp_post.ID = %d AND sfhp_post.post_type = %s AND sfhp_post.post_status = %s",
				'_sfhp_source', self::item_name( $document ), $filename, (string) strlen( $source ), get_date_from_gmt( $modified_gmt ),
				$modified_gmt, maybe_serialize( $source ), $id, self::TYPE, 'private'
			)
		);
		if ( false === $result ) {
			return self::replace_error();
		}
		clean_post_cache( $id );
		if ( 0 === $result ) {
			$file = self::export( $id );
			if ( ! $file || $source !== $file['source'] || $filename !== $file['filename'] || (string) strlen( $source ) !== $file['size'] ) {
				return self::replace_error();
			}
		}
		return $id;
	}

	private static function replace_error() {
		return new \WP_Error( 'sfhp_update', __( '無法更新 HTML，請重新整理後重試。', 'shortcode-for-html-page' ) );
	}

	public static function shortcode( $id, $mode = 'iframe' ) {
		$tag = in_array( $mode, array( 'inline', 'inline_fix' ), true ) ? 'sfhp_html_inline' : 'sfhp_html';
		return sprintf( '[%s id="%d"%s]', $tag, $id, 'inline_fix' === $mode ? ' overflow_fix="yes"' : '' );
	}
}
