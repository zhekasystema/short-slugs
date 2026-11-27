<?php
// Заглушки WordPress. sanitize_title упрощённо повторяет sanitize_title_with_dashes, включая лимит 200 байт.
define('ABSPATH', __DIR__ . '/');
$GLOBALS['filters'] = array();
$GLOBALS['options'] = array();
$GLOBALS['posts'] = array();
$GLOBALS['taken'] = array();
$GLOBALS['writes'] = 0;

function add_filter($tag, $cb, $prio = 10, $args = 1) { $GLOBALS['filters'][$tag][$prio][] = array($cb, $args); }
function add_action($tag, $cb, $prio = 10, $args = 1) { add_filter($tag, $cb, $prio, $args); }
function apply_filters($tag, $value) {
	$all = func_get_args();
	array_shift($all);
	if (empty($GLOBALS['filters'][$tag])) return $value;
	ksort($GLOBALS['filters'][$tag]);
	foreach ($GLOBALS['filters'][$tag] as $list) {
		foreach ($list as $f) {
			$all[0] = $value;
			$value = call_user_func_array($f[0], array_slice($all, 0, $f[1]));
		}
	}
	return $value;
}
function is_admin() { return false; }
function get_option($k, $d = false) { return isset($GLOBALS['options'][$k]) ? $GLOBALS['options'][$k] : $d; }
function get_post($id) { return isset($GLOBALS['posts'][$id]) ? $GLOBALS['posts'][$id] : null; }
function wp_unslash($v) { return stripslashes($v); }
function wp_unique_post_slug($slug, $id, $status, $type, $parent) {
	$out = $slug;
	for ($i = 2; in_array($out, $GLOBALS['taken'], true); $i++) $out = $slug . '-' . $i;
	return $out;
}

function sanitize_title($title) {
	$title = apply_filters('sanitize_title', strip_tags($title), $title, 'save');
	// Если загружена настоящая функция ядра, считаем ею.
	if (function_exists('sanitize_title_with_dashes')) return sanitize_title_with_dashes($title, '', 'save');
	$title = mb_strtolower(html_entity_decode($title, ENT_QUOTES, 'UTF-8'), 'UTF-8');
	$title = preg_replace('/[\x{00A0}\x{2013}\x{2014}\/]/u', '-', $title);
	$title = str_replace('.', '-', $title);
	$title = preg_replace('/[^\p{L}\p{N} _№§-]/u', '', $title);
	$out = '';
	foreach (preg_split('//u', $title, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
		$enc = strlen($ch) > 1 ? strtolower(rawurlencode($ch)) : $ch;
		if (strlen($out . $enc) > 200) break;
		$out .= $enc;
	}
	return trim(preg_replace('/-+/', '-', preg_replace('/\s+/', '-', $out)), '-');
}

// Два транслитератора с разными таблицами, подключаются как настоящие — фильтром на sanitize_title.
function t_table($ya, $ju) {
	return array('а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'jo','ж'=>'zh','з'=>'z','и'=>'i','й'=>'j','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'h','ц'=>'c','ч'=>'ch','ш'=>'sh','щ'=>'shh','ъ'=>'','ы'=>'y','ь'=>'','э'=>'je','ю'=>$ju,'я'=>$ya, '«'=>'', '»'=>'');
}
function use_translit($mode) {
	$GLOBALS['filters']['sanitize_title'] = array();
	if ($mode === 'none') return;
	$table = $mode === 'ja' ? t_table('ja', 'ju') : t_table('ya', 'yu');
	add_filter('sanitize_title', function ($t) use ($table) { return strtr(mb_strtolower($t, 'UTF-8'), $table); }, 9);
}

require dirname(__DIR__) . '/short-slugs.php';
require dirname(__DIR__) . '/includes/admin.php';
