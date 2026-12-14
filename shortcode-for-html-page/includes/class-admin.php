<?php
namespace SFHP;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const PAGE = 'sfhp-html';

	public static function register() {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		// Run after all admin_menu sorting, including Rank Math's late ordering.
		add_action( 'admin_head', array( self::class, 'order_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_post_sfhp_upload', array( self::class, 'upload' ) );
		add_action( 'admin_post_sfhp_delete', array( self::class, 'delete' ) );
		add_action( 'admin_post_sfhp_update', array( self::class, 'update' ) );
		add_action( 'admin_post_sfhp_download', array( self::class, 'download' ) );
		add_action( 'wp_ajax_sfhp_rename', array( self::class, 'rename_item' ) );
		add_action( 'wp_ajax_sfhp_library', array( self::class, 'library' ) );
		add_action( 'admin_post_sfhp_folder_create', array( self::class, 'create_folder' ) );
		add_action( 'admin_post_sfhp_folder_rename', array( self::class, 'rename_folder' ) );
		add_action( 'admin_post_sfhp_folder_delete', array( self::class, 'delete_folder' ) );
		add_action( 'admin_post_sfhp_move', array( self::class, 'move_item' ) );
	}

	public static function menu() {
		add_management_page( 'Shortcode for HTML Page', 'Shortcode for HTML', 'manage_options', self::PAGE, array( self::class, 'page' ) );
	}

	public static function order_menu() {
		global $submenu;
		if ( empty( $submenu['tools.php'] ) || ! is_array( $submenu['tools.php'] ) ) {
			return;
		}
		$items = array_values( $submenu['tools.php'] );
		$own   = null;
		$target = null;
		foreach ( $items as $index => $item ) {
			if ( isset( $item[2] ) && self::PAGE === $item[2] ) {
				$own = $index;
			} elseif ( isset( $item[2] ) && 'shortcode-for-rank-math' === $item[2] ) {
				$target = $index;
			}
		}
		if ( null === $own || null === $target || $own + 1 === $target ) {
			return;
		}
		$item = $items[ $own ];
		array_splice( $items, $own, 1 );
		if ( $own < $target ) {
			--$target;
		}
		array_splice( $items, $target, 0, array( $item ) );
		$submenu['tools.php'] = $items;
	}

	public static function assets( $hook ) {
		if ( 'tools_page_' . self::PAGE !== $hook ) {
			return;
		}
		wp_enqueue_style( 'sfhp-admin', plugins_url( 'assets/admin.css', SFHP_FILE ), array(), SFHP_VERSION );
		wp_enqueue_script( 'sfhp-admin', plugins_url( 'assets/admin.js', SFHP_FILE ), array(), SFHP_VERSION, true );
	}

	private static function authorize( $action ) {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_die( esc_html__( '你沒有執行此操作的權限。', 'shortcode-for-html-page' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	private static function current_tab( $request ) {
		$value = isset( $request['sfhp_tab'] ) && is_string( $request['sfhp_tab'] ) ? wp_unslash( $request['sfhp_tab'] ) : 'all';
		return 'all' === $value || is_wp_error( Library::validate_folder( $value ) ) ? 'all' : $value;
	}

	private static function tab_field( $tab ) {
		?><input type="hidden" name="sfhp_tab" value="<?php echo esc_attr( $tab ); ?>"><?php
	}

	private static function folder_select( $folders, $selected, $id ) {
		?><select name="sfhp_folder" id="<?php echo esc_attr( $id ); ?>"><option value="0" <?php selected( 0, $selected ); ?>><?php esc_html_e( '未分類', 'shortcode-for-html-page' ); ?></option><?php
		foreach ( $folders as $folder ) {
			?><option value="<?php echo esc_attr( $folder->term_id ); ?>" <?php selected( $folder->term_id, $selected ); ?>><?php echo esc_html( $folder->name ); ?></option><?php
		}
		?></select><?php
	}

	private static function posted_folder() {
		return Library::validate_folder( isset( $_POST['sfhp_folder'] ) && is_string( $_POST['sfhp_folder'] ) ? wp_unslash( $_POST['sfhp_folder'] ) : null );
	}

	private static function finish( $messages, $tab = null ) {
		// Keep per-user, short-lived notices out of the URL; filenames are escaped on display.
		set_transient( 'sfhp_result_' . get_current_user_id(), $messages, 120 );
		$tab = null === $tab ? self::current_tab( $_POST ) : $tab;
		$url = admin_url( 'tools.php?page=' . self::PAGE );
		wp_safe_redirect( 'all' === $tab ? $url : add_query_arg( 'sfhp_tab', $tab, $url ) );
		exit;
	}

	public static function create_folder() {
		self::authorize( 'sfhp_folder_create' );
		self::save_folder_result( 0 );
	}

	public static function rename_folder() {
		$id = self::request_id();
		self::authorize( 'sfhp_folder_rename_' . $id );
		if ( ! $id ) {
			self::finish( array( array( 'error', __( '分類編號不正確。', 'shortcode-for-html-page' ) ) ) );
		}
		self::save_folder_result( $id );
	}

	private static function save_folder_result( $id ) {
		$name = isset( $_POST['sfhp_folder_name'] ) && is_string( $_POST['sfhp_folder_name'] ) ? wp_unslash( $_POST['sfhp_folder_name'] ) : null;
		$result = Library::save_folder( $name, $id );
		self::finish( array( is_wp_error( $result ) ? array( 'error', $result->get_error_message() ) : array( 'success', __( '分類已儲存。', 'shortcode-for-html-page' ) ) ), is_wp_error( $result ) ? null : (string) $result );
	}

	public static function delete_folder() {
		$id = self::request_id();
		self::authorize( 'sfhp_folder_delete_' . $id );
		$result = Library::delete_folder( $id );
		self::finish( array( is_wp_error( $result ) ? array( 'error', $result->get_error_message() ) : array( 'success', __( '分類已移除，原有 HTML 項目已保留於「未分類」。', 'shortcode-for-html-page' ) ) ), is_wp_error( $result ) ? null : '0' );
	}

	public static function move_item() {
		$id = self::request_id();
		self::authorize( 'sfhp_move_' . $id );
		$folder = self::posted_folder();
		$result = is_wp_error( $folder ) ? $folder : Library::move( $id, $folder );
		self::finish( array( is_wp_error( $result ) ? array( 'error', $result->get_error_message() ) : array( 'success', __( '項目分類已更新。', 'shortcode-for-html-page' ) ) ) );
	}

	public static function upload() {
		self::authorize( 'sfhp_upload' );
		if ( ! Upload::can_upload() ) {
			wp_die( esc_html__( '上傳 HTML 需要 unfiltered_html 權限。', 'shortcode-for-html-page' ), '', array( 'response' => 403 ) );
		}
		// Missing field preserves the original unclassified upload contract.
		$folder = isset( $_POST['sfhp_folder'] ) ? self::posted_folder() : 0;
		if ( is_wp_error( $folder ) ) {
			self::finish( array( array( 'error', $folder->get_error_message() ) ) );
		}
		$files = isset( $_FILES['sfhp_files'] ) && is_array( $_FILES['sfhp_files'] ) ? $_FILES['sfhp_files'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated per file by Upload::import.
		foreach ( array( 'name', 'tmp_name', 'error', 'size' ) as $field ) {
			if ( ! isset( $files[ $field ] ) || ! is_array( $files[ $field ] ) ) {
				self::finish( array( array( 'error', __( '請選取 HTML 檔案；若檔案過大，請減少數量後重試。', 'shortcode-for-html-page' ) ) ) );
			}
		}
		$count = count( $files['name'] );
		if ( $count < 1 || $count > Upload::MAX_FILES ) {
			self::finish( array( array( 'error', __( '每次請選取 1 至 20 個檔案。', 'shortcode-for-html-page' ) ) ) );
		}
		// Reject malformed multipart shapes before any item can be committed.
		foreach ( array( 'tmp_name', 'error', 'size' ) as $field ) {
			if ( array_keys( $files['name'] ) !== array_keys( $files[ $field ] ) ) {
				self::finish( array( array( 'error', __( '上傳資料不完整，請重新選取檔案。', 'shortcode-for-html-page' ) ) ) );
			}
		}
		$messages = array();
		foreach ( $files['name'] as $index => $name ) {
			$file = array();
			foreach ( array( 'name', 'tmp_name', 'error', 'size' ) as $field ) {
				$file[ $field ] = $files[ $field ][ $index ];
			}
			$result     = Upload::import( $file, $folder );
			$label      = is_string( $name ) ? sanitize_file_name( wp_basename( $name ) ) : __( '檔案', 'shortcode-for-html-page' );
			$messages[] = is_wp_error( $result )
				? array( 'error', $label . '：' . $result->get_error_message() )
				: array( 'success', $label . '：' . __( '上傳完成。', 'shortcode-for-html-page' ) );
		}
		self::finish( $messages );
	}

	public static function delete() {
		$id = self::request_id();
		self::authorize( 'sfhp_delete_' . $id );
		$ok = $id && Library::delete( $id );
		self::finish( array( array( $ok ? 'success' : 'error', $ok ? __( 'HTML 已永久刪除，對應 shortcode 將不再顯示內容。', 'shortcode-for-html-page' ) : __( '找不到 HTML，或刪除失敗。', 'shortcode-for-html-page' ) ) ) );
	}

	private static function request_id() {
		return isset( $_POST['sfhp_id'] ) && is_string( $_POST['sfhp_id'] ) ? Library::parse_id( wp_unslash( $_POST['sfhp_id'] ) ) : 0;
	}

	public static function rename_item() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( '你沒有修改項目名稱的權限。', 'shortcode-for-html-page' ) ), 403 );
		}
		$id = self::request_id();
		if ( ! $id ) {
			wp_send_json_error( array( 'message' => __( '項目編號不正確。', 'shortcode-for-html-page' ) ), 400 );
		}
		if ( ! check_ajax_referer( 'sfhp_rename_' . $id, '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( '驗證已失效，請重新整理後重試。', 'shortcode-for-html-page' ) ), 403 );
		}
		if ( ! isset( $_POST['sfhp_item_name'] ) || ! is_string( $_POST['sfhp_item_name'] ) ) {
			wp_send_json_error( array( 'message' => __( '請輸入有效的項目名稱。', 'shortcode-for-html-page' ) ), 400 );
		}
		$name = Library::rename_item( $id, wp_unslash( $_POST['sfhp_item_name'] ) );
		if ( is_wp_error( $name ) ) {
			$status = 'sfhp_missing' === $name->get_error_code() ? 404 : ( 'sfhp_name' === $name->get_error_code() ? 400 : 500 );
			wp_send_json_error( array( 'message' => $name->get_error_message() ), $status );
		}
		wp_send_json_success( array( 'id' => $id, 'name' => $name ) );
	}

	public static function update() {
		$id = self::request_id();
		self::authorize( 'sfhp_update_' . $id );
		if ( ! Upload::can_upload() ) {
			wp_die( esc_html__( '更新 HTML 需要 unfiltered_html 權限。', 'shortcode-for-html-page' ), '', array( 'response' => 403 ) );
		}
		$file = isset( $_FILES['sfhp_file'] ) && is_array( $_FILES['sfhp_file'] ) ? $_FILES['sfhp_file'] : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Shared Upload admission validates the real multipart temp.
		$result = Upload::replace( $id, $file );
		self::finish( array( is_wp_error( $result )
			? array( 'error', $result->get_error_message() )
			: array( 'success', __( 'HTML 已更新，shortcode 不變。若網站有頁面或 CDN 快取，請清除快取以顯示新內容。', 'shortcode-for-html-page' ) ) ) );
	}

	public static function download() {
		$id = self::request_id();
		self::authorize( 'sfhp_download_' . $id );
		$file = Library::export( $id );
		if ( ! $file ) {
			wp_die( esc_html__( '找不到 HTML 檔案。', 'shortcode-for-html-page' ), '', array( 'response' => 404 ) );
		}
		if ( headers_sent() ) {
			wp_die( esc_html__( '無法開始下載，請重新整理後重試。', 'shortcode-for-html-page' ), '', array( 'response' => 500 ) );
		}
		$filename = sanitize_file_name( wp_basename( $file['filename'] ) );
		$fallback = 'html-document-' . $id . '.html';
		nocache_headers();
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . $fallback . '"; filename*=UTF-8\'\'' . rawurlencode( $filename ? $filename : $fallback ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . strlen( $file['source'] ) );
		// Raw bytes are required for this authenticated attachment protocol, not an HTML sink.
		echo $file['source']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Downloaded as octet-stream with attachment + nosniff.
		exit;
	}

	private static function folder_tabs( $folders, $tab ) {
		$labels = array( 'all' => __( '全部', 'shortcode-for-html-page' ), '0' => __( '未分類', 'shortcode-for-html-page' ) );
		foreach ( $folders as $folder ) {
			$labels[ (string) $folder->term_id ] = $folder->name;
		}
		?>
		<nav class="sfhp-tabs" aria-label="<?php esc_attr_e( 'HTML 分類', 'shortcode-for-html-page' ); ?>">
			<?php foreach ( $labels as $key => $label ) : ?>
				<span class="sfhp-tab<?php echo (string) $key === $tab ? ' sfhp-tab-active' : ''; ?>">
					<a class="sfhp-tab-link" href="<?php echo esc_url( add_query_arg( 'sfhp_tab', $key, admin_url( 'tools.php?page=' . self::PAGE ) ) ); ?>" <?php if ( (string) $key === $tab ) { echo 'aria-current="page"'; } ?>><?php echo esc_html( $label ); ?></a>
					<?php if ( 'all' !== (string) $key && 0 !== (int) $key ) : ?>
						<button type="button" class="button-link sfhp-tab-edit" aria-controls="sfhp-folder-editor-<?php echo esc_attr( $key ); ?>" aria-expanded="false" aria-label="<?php echo esc_attr( sprintf( __( '編輯分類：%s', 'shortcode-for-html-page' ), $label ) ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button>
					<?php endif; ?>
				</span>
			<?php endforeach; ?>
			<button type="button" class="sfhp-folder-add-toggle" aria-controls="sfhp-folder-add" aria-expanded="false" aria-label="<?php esc_attr_e( '新增分類', 'shortcode-for-html-page' ); ?>" title="<?php esc_attr_e( '新增分類', 'shortcode-for-html-page' ); ?>"><span aria-hidden="true">+</span></button>
		</nav>
		<div class="sfhp-folder-tools">
			<div class="sfhp-folder-add" id="sfhp-folder-add" hidden>
				<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><input type="hidden" name="action" value="sfhp_folder_create"><?php wp_nonce_field( 'sfhp_folder_create', '_wpnonce', false ); self::tab_field( $tab ); ?><label for="sfhp-folder-new"><?php esc_html_e( '分類名稱', 'shortcode-for-html-page' ); ?></label><input id="sfhp-folder-new" name="sfhp_folder_name" type="text" maxlength="60" required><button class="button button-primary" type="submit"><?php esc_html_e( '新增', 'shortcode-for-html-page' ); ?></button></form>
			</div>
			<?php foreach ( $folders as $folder ) : ?>
				<div class="sfhp-folder-editor" id="sfhp-folder-editor-<?php echo esc_attr( $folder->term_id ); ?>" hidden>
					<form class="sfhp-folder-rename" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><input type="hidden" name="action" value="sfhp_folder_rename"><input type="hidden" name="sfhp_id" value="<?php echo esc_attr( $folder->term_id ); ?>"><?php wp_nonce_field( 'sfhp_folder_rename_' . $folder->term_id, '_wpnonce', false ); self::tab_field( $tab ); ?><label for="sfhp-folder-name-<?php echo esc_attr( $folder->term_id ); ?>"><?php esc_html_e( '分類名稱', 'shortcode-for-html-page' ); ?></label><input id="sfhp-folder-name-<?php echo esc_attr( $folder->term_id ); ?>" name="sfhp_folder_name" type="text" value="<?php echo esc_attr( $folder->name ); ?>" maxlength="60" required><button class="button button-primary" type="submit"><?php esc_html_e( 'Save', 'shortcode-for-html-page' ); ?></button><button class="button sfhp-folder-cancel" type="button"><?php esc_html_e( '取消', 'shortcode-for-html-page' ); ?></button></form>
					<form class="sfhp-folder-delete" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" data-confirm="<?php esc_attr_e( '移除此分類？其中的 HTML 項目會保留並移至「未分類」，既有 shortcode 不受影響。', 'shortcode-for-html-page' ); ?>"><input type="hidden" name="action" value="sfhp_folder_delete"><input type="hidden" name="sfhp_id" value="<?php echo esc_attr( $folder->term_id ); ?>"><?php wp_nonce_field( 'sfhp_folder_delete_' . $folder->term_id, '_wpnonce', false ); self::tab_field( $tab ); ?><button class="button button-link-delete" type="submit"><?php esc_html_e( '移除分類', 'shortcode-for-html-page' ); ?></button></form>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page  = isset( $_GET['sfhp_page'] ) && is_string( $_GET['sfhp_page'] ) ? Library::parse_id( wp_unslash( $_GET['sfhp_page'] ) ) : 1;
		$page  = max( 1, $page );
		$tab = self::current_tab( $_GET );
		$folders = Library::folders();
		if ( is_wp_error( $folders ) ) {
			wp_die( esc_html__( '無法讀取分類，請重新整理後重試。', 'shortcode-for-html-page' ) );
		}
		$query = new \WP_Query( Library::query_args( $tab, $page ) );
		$notices = get_transient( 'sfhp_result_' . get_current_user_id() );
		delete_transient( 'sfhp_result_' . get_current_user_id() );
		?>
		<div class="wrap sfhp-admin" data-library-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-library-nonce="<?php echo esc_attr( wp_create_nonce( 'sfhp_library' ) ); ?>" data-library-loading="<?php esc_attr_e( '正在讀取檔案庫…', 'shortcode-for-html-page' ); ?>" data-library-error="<?php esc_attr_e( '無法讀取檔案庫，請檢查連線後重試；若驗證已失效，請重新整理頁面。', 'shortcode-for-html-page' ); ?>" data-library-saving="<?php esc_attr_e( '請等候項目名稱儲存完成後再切換。', 'shortcode-for-html-page' ); ?>">
			<h1>Shortcode for HTML Page</h1>
			<p class="sfhp-intro"><?php esc_html_e( '上傳 HTML，複製短代碼，放進你的頁面。', 'shortcode-for-html-page' ); ?></p>
			<?php foreach ( is_array( $notices ) ? $notices : array() as $notice ) : ?>
				<div class="notice <?php echo 'success' === $notice[0] ? 'notice-success' : 'notice-error'; ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php endforeach; ?>
			<section class="sfhp-panel" aria-labelledby="sfhp-upload-title">
				<h2 id="sfhp-upload-title"><?php esc_html_e( '新增 HTML 檔案', 'shortcode-for-html-page' ); ?></h2>
				<?php if ( Upload::can_upload() ) : ?>
					<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" enctype="multipart/form-data">
						<input type="hidden" name="action" value="sfhp_upload">
						<?php wp_nonce_field( 'sfhp_upload' ); ?>
						<?php self::tab_field( $tab ); ?>
						<p class="sfhp-upload-folder"><label for="sfhp-upload-folder"><?php esc_html_e( '上傳至分類', 'shortcode-for-html-page' ); ?></label> <?php self::folder_select( $folders, 'all' === $tab ? 0 : (int) $tab, 'sfhp-upload-folder' ); ?></p>
						<label for="sfhp-files"><?php esc_html_e( '選擇一個或多個 HTML 檔案', 'shortcode-for-html-page' ); ?></label>
						<div class="sfhp-upload-controls"><input id="sfhp-files" name="sfhp_files[]" type="file" accept=".html,.htm" multiple required aria-describedby="sfhp-upload-help"><?php submit_button( __( '上傳 HTML', 'shortcode-for-html-page' ), 'primary', 'submit', false ); ?></div>
						<p id="sfhp-upload-help" class="description"><?php echo esc_html( sprintf( __( '每次最多 20 個檔案，單檔上限 %s。請使用 UTF-8；圖片、字型與程式庫請內嵌或使用完整網址。', 'shortcode-for-html-page' ), size_format( Upload::limit() ) ) ); ?></p>
					</form>
				<?php else : ?>
					<p><?php esc_html_e( '此帳號或網站政策不允許 unfiltered_html，因此無法上傳 HTML。多站台請使用超級管理員。', 'shortcode-for-html-page' ); ?></p>
				<?php endif; ?>
			</section>
			<p id="sfhp-library-status" role="status" aria-live="polite" hidden></p>
			<?php self::render_library( $query, $folders, $tab, $page ); ?>
			<p class="description"><?php esc_html_e( '直接嵌入：HTML、CSS 與 JavaScript 在目前頁面執行，適合整頁捲動與 sticky 效果。請只使用可信任的 HTML；其樣式與腳本可影響整個網站頁面。', 'shortcode-for-html-page' ); ?></p>
			<p class="description"><?php esc_html_e( '短代碼使用此列的 HTML 檔案。內容可被頁面訪客讀取，請勿上傳機密資料。', 'shortcode-for-html-page' ); ?></p>
			<p id="sfhp-copy-status" class="screen-reader-text" role="status" aria-live="polite"></p>
		</div>
		<?php
	}

	/** Read only one page, using the same query and escaped renderer as the initial page. */
	public static function library() {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( '你沒有讀取檔案庫的權限。', 'shortcode-for-html-page' ) ), 403 );
		}
		if ( ! check_ajax_referer( 'sfhp_library', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( '驗證已失效，請重新整理後重試。', 'shortcode-for-html-page' ) ), 403 );
		}
		$tab = isset( $_POST['sfhp_tab'] ) && is_string( $_POST['sfhp_tab'] ) ? wp_unslash( $_POST['sfhp_tab'] ) : null;
		$page = isset( $_POST['sfhp_page'] ) && is_string( $_POST['sfhp_page'] ) ? Library::parse_id( wp_unslash( $_POST['sfhp_page'] ) ) : 0;
		if ( ! is_string( $tab ) || ( 'all' !== $tab && '0' !== $tab && ! Library::parse_id( $tab ) ) || ! $page ) {
			wp_send_json_error( array( 'message' => __( '分類或頁碼不正確。', 'shortcode-for-html-page' ) ), 400 );
		}
		// A deleted category follows the existing GET contract: return the all tab.
		$tab = 'all' === $tab || is_wp_error( Library::validate_folder( $tab ) ) ? 'all' : $tab;
		$folders = Library::folders();
		if ( is_wp_error( $folders ) ) {
			wp_send_json_error( array( 'message' => __( '無法讀取分類，請重新整理後重試。', 'shortcode-for-html-page' ) ), 500 );
		}
		$query = new \WP_Query( Library::query_args( $tab, $page ) );
		ob_start();
		try {
			self::render_library( $query, $folders, $tab, $page );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		wp_send_json_success( array( 'html' => $html, 'tab' => $tab, 'page' => $page ) );
	}

	private static function render_library( $query, $folders, $tab, $page ) {
		?>
			<section id="sfhp-library" class="sfhp-panel" aria-labelledby="sfhp-library-title">
				<h2 id="sfhp-library-title" tabindex="-1"><?php esc_html_e( 'HTML 檔案庫', 'shortcode-for-html-page' ); ?> <span class="sfhp-count"><?php echo esc_html( number_format_i18n( $query->found_posts ) ); ?></span></h2>
				<p><?php esc_html_e( '將短代碼貼到區塊編輯器的「短代碼」區塊、傳統編輯器，或頁面編輯器的 Shortcode 元件。', 'shortcode-for-html-page' ); ?></p>
				<?php self::folder_tabs( $folders, $tab ); ?>
				<div class="sfhp-table-scroll"><table class="widefat striped sfhp-table">
					<thead><tr><th scope="col" class="sfhp-col-name"><?php esc_html_e( '項目名稱', 'shortcode-for-html-page' ); ?></th><th scope="col"><?php esc_html_e( '檔案名稱', 'shortcode-for-html-page' ); ?></th><th scope="col" class="sfhp-col-shortcode"><?php esc_html_e( 'Copy Shortcode', 'shortcode-for-html-page' ); ?></th><th scope="col" class="sfhp-col-size"><?php esc_html_e( '大小', 'shortcode-for-html-page' ); ?></th><th scope="col" class="sfhp-col-modified"><?php esc_html_e( '更新時間', 'shortcode-for-html-page' ); ?></th><th scope="col" class="sfhp-col-actions"><?php esc_html_e( '操作', 'shortcode-for-html-page' ); ?></th></tr></thead>
					<tbody>
					<?php if ( ! $query->posts ) : ?>
						<tr><td colspan="6" class="sfhp-empty"><?php echo esc_html( 'all' === $tab ? __( '還沒有 HTML 檔案。上傳第一個檔案後，即可取得短代碼。', 'shortcode-for-html-page' ) : __( '此分類尚無 HTML 項目。可移入現有項目，或上傳新檔案至此分類。', 'shortcode-for-html-page' ) ); ?></td></tr>
					<?php endif; ?>
					<?php foreach ( $query->posts as $document ) : ?>
						<tr>
							<td><div class="sfhp-item" data-saved="<?php esc_attr_e( '已儲存', 'shortcode-for-html-page' ); ?>" data-error="<?php esc_attr_e( '儲存失敗，請檢查連線後重試。', 'shortcode-for-html-page' ); ?>">
								<div class="sfhp-name-view"><span class="sfhp-item-name"><?php echo esc_html( Library::item_name( $document ) ); ?></span><button type="button" class="button-link sfhp-name-edit" aria-label="<?php esc_attr_e( '編輯項目名稱', 'shortcode-for-html-page' ); ?>" title="<?php esc_attr_e( '編輯項目名稱', 'shortcode-for-html-page' ); ?>"><span class="dashicons dashicons-edit" aria-hidden="true"></span></button></div>
								<form class="sfhp-name-form" action="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" method="post" hidden><input type="hidden" name="action" value="sfhp_rename"><input type="hidden" name="sfhp_id" value="<?php echo esc_attr( $document->ID ); ?>"><?php wp_nonce_field( 'sfhp_rename_' . $document->ID, '_wpnonce', false ); ?><label class="screen-reader-text" for="sfhp-name-<?php echo esc_attr( $document->ID ); ?>"><?php esc_html_e( '項目名稱', 'shortcode-for-html-page' ); ?></label><input type="text" id="sfhp-name-<?php echo esc_attr( $document->ID ); ?>" name="sfhp_item_name" value="<?php echo esc_attr( Library::item_name( $document ) ); ?>" maxlength="255" required><button type="submit" class="button sfhp-name-save"><?php esc_html_e( 'Save', 'shortcode-for-html-page' ); ?></button></form>
								<p class="sfhp-name-status" role="status" aria-live="polite"></p>
							</div></td>
							<td class="sfhp-filename"><strong><?php echo esc_html( $document->post_title ); ?></strong></td>
							<td><div class="sfhp-shortcodes">
								<div class="sfhp-shortcode" data-sfhp-mode="inline"><button type="button" class="button sfhp-copy" data-shortcode="<?php echo esc_attr( Library::shortcode( $document->ID, 'inline' ) ); ?>" aria-label="<?php echo esc_attr( sprintf( __( '複製 %s 的 HTML 短代碼', 'shortcode-for-html-page' ), $document->post_title ) ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'shortcode-for-html-page' ); ?>" data-failed="<?php esc_attr_e( 'Copy failed', 'shortcode-for-html-page' ); ?>"><?php esc_html_e( 'HTML', 'shortcode-for-html-page' ); ?></button></div>
							</div></td>
							<td><?php echo esc_html( size_format( (int) $document->post_excerpt ) ); ?></td>
							<td><?php echo esc_html( get_the_modified_date( 'Y-m-d H:i', $document ) ); ?></td>
							<td><div class="sfhp-actions">
								<div class="sfhp-category"><button type="button" class="button sfhp-category-toggle" popovertarget="sfhp-category-<?php echo esc_attr( $document->ID ); ?>"><?php esc_html_e( '分類', 'shortcode-for-html-page' ); ?></button>
									<?php $terms = get_the_terms( $document->ID, Library::FOLDER ); $folder_id = is_array( $terms ) && $terms ? (int) reset( $terms )->term_id : 0; ?>
									<form class="sfhp-move" id="sfhp-category-<?php echo esc_attr( $document->ID ); ?>" popover="auto" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><input type="hidden" name="action" value="sfhp_move"><input type="hidden" name="sfhp_id" value="<?php echo esc_attr( $document->ID ); ?>"><?php wp_nonce_field( 'sfhp_move_' . $document->ID, '_wpnonce', false ); self::tab_field( $tab ); ?><label for="sfhp-folder-<?php echo esc_attr( $document->ID ); ?>"><?php esc_html_e( '分類', 'shortcode-for-html-page' ); ?></label><?php self::folder_select( $folders, $folder_id, 'sfhp-folder-' . $document->ID ); ?><button type="submit" class="button button-small"><?php esc_html_e( '移動', 'shortcode-for-html-page' ); ?></button></form>
								</div>
								<?php if ( Upload::can_upload() ) : ?>
									<div class="sfhp-update"><button type="button" class="button sfhp-update-toggle" popovertarget="sfhp-update-menu-<?php echo esc_attr( $document->ID ); ?>"><?php esc_html_e( '更新', 'shortcode-for-html-page' ); ?></button>
										<form class="sfhp-update-form" id="sfhp-update-menu-<?php echo esc_attr( $document->ID ); ?>" popover="auto" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" enctype="multipart/form-data"><input type="hidden" name="action" value="sfhp_update"><input type="hidden" name="sfhp_id" value="<?php echo esc_attr( $document->ID ); ?>"><?php wp_nonce_field( 'sfhp_update_' . $document->ID ); self::tab_field( $tab ); ?><label class="screen-reader-text" for="sfhp-update-<?php echo esc_attr( $document->ID ); ?>"><?php esc_html_e( '選取替換的 HTML 檔案', 'shortcode-for-html-page' ); ?></label><input id="sfhp-update-<?php echo esc_attr( $document->ID ); ?>" type="file" name="sfhp_file" accept=".html,.htm" required><p class="description"><?php esc_html_e( '保留原 ID 與 shortcode。', 'shortcode-for-html-page' ); ?></p><button type="submit" class="button button-primary"><?php esc_html_e( '上傳更新', 'shortcode-for-html-page' ); ?></button></form>
									</div>
								<?php endif; ?>
								<form class="sfhp-download" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"><input type="hidden" name="action" value="sfhp_download"><input type="hidden" name="sfhp_id" value="<?php echo esc_attr( $document->ID ); ?>"><?php wp_nonce_field( 'sfhp_download_' . $document->ID ); ?><button class="button" type="submit"><?php esc_html_e( '下載', 'shortcode-for-html-page' ); ?></button></form>
								<form class="sfhp-delete" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" data-confirm="<?php esc_attr_e( '永久刪除此 HTML？使用此短代碼的頁面將不再顯示內容。', 'shortcode-for-html-page' ); ?>"><input type="hidden" name="action" value="sfhp_delete"><input type="hidden" name="sfhp_id" value="<?php echo esc_attr( $document->ID ); ?>"><?php wp_nonce_field( 'sfhp_delete_' . $document->ID ); self::tab_field( $tab ); ?><button class="button button-link-delete" type="submit"><?php esc_html_e( '刪除', 'shortcode-for-html-page' ); ?></button></form>
							</div></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
				<?php if ( $query->max_num_pages > 1 ) : ?>
					<nav class="sfhp-pagination" aria-label="<?php esc_attr_e( '檔案列表分頁', 'shortcode-for-html-page' ); ?>"><?php echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'sfhp_page', '%#%', add_query_arg( 'sfhp_tab', $tab, admin_url( 'tools.php?page=' . self::PAGE ) ) ), 'format' => '', 'current' => $page, 'total' => $query->max_num_pages ) ) ); ?></nav>
				<?php endif; ?>
			</section>
		<?php
	}
}
