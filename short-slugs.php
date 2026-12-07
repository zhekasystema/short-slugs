<?php
/**
 * Plugin Name: Short Slugs — короткие ярлыки записей
 * Plugin URI:  https://github.com/zhekasystema/short-slugs
 * Description: Новые записи получают короткий ярлык: не больше N слов, без предлогов и союзов; отдельный режим для постановлений и решений. Уже выданные адреса не меняются.
 * Version: 1.0.0
 * Requires PHP: 7.1
 * Author:      Евгений Федь
 * Author URI:  https://zhekasystema.ru/uslugi/sayty/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */
defined('ABSPATH') || exit;

require __DIR__ . '/includes/docs.php';
require __DIR__ . '/includes/core.php';

// Приоритет 20: после транслитераторов, которые сами заполняют post_name в этом же фильтре.
add_filter('wp_insert_post_data', 'shsl_filter_post_data', 20, 2);

if (is_admin()) {
	require __DIR__ . '/includes/admin.php';
}
