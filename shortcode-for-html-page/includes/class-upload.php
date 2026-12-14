<?php
namespace SFHP;

defined( 'ABSPATH' ) || exit;

/** Admission for real multipart uploads, without enabling HTML in Media Library. */
final class Upload {
	const MAX_FILES = 20;
	const MAX_BYTES = 5242880;

	public static function limit() {
		return min( self::MAX_BYTES, wp_max_upload_size() );
	}

	public static function can_upload() {
		return current_user_can( 'manage_options' ) && current_user_can( 'unfiltered_html' );
	}

	public static function import( $file, $folder = 0 ) {
		$document = self::read( $file );
		return is_wp_error( $document ) ? $document : Library::create( $document['filename'], $document['source'], $folder );
	}

	public static function replace( $id, $file ) {
		if ( ! self::can_upload() ) {
			return new \WP_Error( 'sfhp_forbidden', __( '你沒有更新 HTML 的權限。', 'shortcode-for-html-page' ) );
		}
		$id = Library::parse_id( $id );
		if ( ! $id || ! Library::get( $id ) ) {
			return new \WP_Error( 'sfhp_missing', __( '找不到要更新的 HTML 檔案。', 'shortcode-for-html-page' ) );
		}
		$document = self::read( $file );
		return is_wp_error( $document ) ? $document : Library::replace( $id, $document['filename'], $document['source'] );
	}

	/** Shared admission for both new files and replacement uploads. */
	private static function read( $file ) {
		if ( ! self::can_upload() ) {
			return new \WP_Error( 'sfhp_forbidden', __( '你沒有上傳 HTML 的權限。', 'shortcode-for-html-page' ) );
		}
		foreach ( array( 'name', 'tmp_name', 'error', 'size' ) as $key ) {
			if ( ! isset( $file[ $key ] ) || ! is_scalar( $file[ $key ] ) ) {
				return self::error();
			}
		}
		if ( ! is_int( $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] ) {
			return new \WP_Error( 'sfhp_upload', __( '上傳未完成，請檢查檔案大小與伺服器上傳限制。', 'shortcode-for-html-page' ) );
		}
		if ( ! is_string( $file['name'] ) || ! is_string( $file['tmp_name'] ) || ! is_int( $file['size'] ) ) {
			return self::error();
		}
		$filename = sanitize_file_name( wp_basename( $file['name'] ) );
		if ( ! in_array( strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ), array( 'html', 'htm' ), true ) ) {
			return new \WP_Error( 'sfhp_extension', __( '只接受 .html 或 .htm 檔案。', 'shortcode-for-html-page' ) );
		}
		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			return self::error();
		}
		$size = filesize( $file['tmp_name'] );
		if ( false === $size || $size < 1 || $size > self::limit() || $file['size'] !== $size ) {
			return new \WP_Error( 'sfhp_size', __( '檔案為空或超過大小限制。', 'shortcode-for-html-page' ) );
		}
		// Only a verified PHP upload temp is read; it is never copied to a public URL.
		$source = file_get_contents( $file['tmp_name'] );
		if ( false === $source || strlen( $source ) !== $size || '' === trim( $source ) || false !== strpos( $source, "\0" ) || 1 !== preg_match( '//u', $source ) ) {
			return new \WP_Error( 'sfhp_encoding', __( '請上傳非空白的 UTF-8 HTML 文字檔。', 'shortcode-for-html-page' ) );
		}
		// PHP blocks are never executed, but rejecting them avoids misleading imports.
		if ( preg_match( '/<\?(?:php\b|=|\s)/i', $source ) ) {
			return new \WP_Error( 'sfhp_php', __( 'HTML 不可包含 PHP 程式碼。', 'shortcode-for-html-page' ) );
		}
		return array( 'filename' => $filename, 'source' => $source );
	}

	private static function error() {
		return new \WP_Error( 'sfhp_invalid_upload', __( '檔案上傳資料不正確，請重新選取檔案。', 'shortcode-for-html-page' ) );
	}
}
