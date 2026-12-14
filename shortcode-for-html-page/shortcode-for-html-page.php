<?php
/**
 * Plugin Name: Shortcode for HTML Page
 * Description: 上傳多份 HTML，透過 shortcode 將互動內容嵌入 WordPress 頁面。
 * Version: 0.7.1
 * Requires at least: 6.6
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: shortcode-for-html-page
 */

namespace SFHP;

defined( 'ABSPATH' ) || exit;

define( 'SFHP_VERSION', '0.7.1' );
define( 'SFHP_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-library.php';
require_once __DIR__ . '/includes/class-upload.php';
require_once __DIR__ . '/includes/class-shortcode.php';
require_once __DIR__ . '/includes/class-admin.php';

add_action( 'init', array( Library::class, 'register' ) );
add_shortcode( 'sfhp_html', array( Shortcode::class, 'render' ) );
add_shortcode( 'sfhp_html_inline', array( Shortcode::class, 'render_inline' ) );
add_filter( 'the_content', array( Shortcode::class, 'finish_inline' ), PHP_INT_MAX );
add_filter( 'template_include', array( Shortcode::class, 'prepare_template' ), PHP_INT_MAX );
Admin::register();
