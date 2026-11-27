<?php
defined('ABSPATH') || exit;

define('SHSL_OPTION', 'shsl_settings');
define('SHSL_MAX_BYTES', 200); // столько WordPress оставляет в ярлыке

function shsl_defaults() {
	return array('max_words' => 6, 'post_types' => array('post'), 'docs' => 0);
}

function shsl_settings() {
	$saved = get_option(SHSL_OPTION, array());
	return array_merge(shsl_defaults(), is_array($saved) ? $saved : array());
}

// Предлоги и союзы. Выбрасываются из заголовка ДО транслитерации, поэтому не зависят от транслитератора.
function shsl_stop_words() {
	$words = array('в', 'во', 'на', 'и', 'с', 'со', 'о', 'об', 'от', 'по', 'за', 'к', 'ко', 'из', 'у', 'до', 'для', 'при', 'как', 'а', 'из-за', 'из-под');
	return apply_filters('shsl_stop_words', $words);
}

function shsl_tokens($text) {
	$text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
	$tokens = preg_split('/[\s\x{00A0}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
	return is_array($tokens) ? $tokens : array();
}

function shsl_drop_stop_words($text) {
	$quoted = array();
	foreach (shsl_stop_words() as $word) $quoted[] = preg_quote($word, '/');
	if (!$quoted) return implode(' ', shsl_tokens($text));
	// Слово целиком, вокруг допускаются кавычки и знаки препинания; «из-за» и «по-новому» остаются.
	$re = '/^[^\p{L}\p{N}]*(?:' . implode('|', $quoted) . ')[^\p{L}\p{N}]*$/iu';
	return implode(' ', preg_grep($re, shsl_tokens($text), PREG_GREP_INVERT));
}

/**
 * Части ярлыка. Транслитератор (если есть) срабатывает внутри sanitize_title().
 * Без него WordPress кодирует кириллицу в %xx и обрезает всю строку на 200 байтах (это около 33 букв),
 * поэтому в таком случае кодируем по одному слову.
 */
function shsl_parts($text) {
	// № и § WordPress из ярлыка сам не убирает.
	$text = preg_replace('/(№|§|&sect;|&#8470;|&#167;)+/u', ' ', $text);
	$slug = sanitize_title($text);
	if (strpos($slug, '%') !== false) {
		$slug = implode('-', array_map('sanitize_title', shsl_tokens($text)));
	}
	return array_values(array_filter(explode('-', $slug), 'strlen'));
}

// Склеивает части, отбрасывая целые слова с конца, пока ярлык не влезет в лимит.
function shsl_join(array $parts) {
	while (count($parts) > 1 && strlen(implode('-', $parts)) > SHSL_MAX_BYTES) {
		array_pop($parts);
	}
	return implode('-', $parts);
}

// Обычные записи: не больше $max слов; в длинных сначала выбрасываем предлоги и союзы.
function shsl_short($title, $max) {
	$parts = shsl_parts($title);
	if (count($parts) > $max) {
		$reduced = shsl_parts(shsl_drop_stop_words($title));
		$parts = array_slice($reduced ? $reduced : $parts, 0, $max);
	}
	return shsl_join($parts);
}

// Новый ярлык по заголовку. Эта же функция работает в пробном прогоне.
function shsl_make_slug($title, $year, array $settings) {
	if (!empty($settings['docs'])) {
		$doc = shsl_doc_phrase($title, $year);
		if ($doc !== '') return shsl_join(shsl_parts($doc));
	}
	return shsl_short($title, max(1, (int) $settings['max_words']));
}

// Ярлык составил сам WordPress из заголовка (возможно, с хвостом -2), а не набрал редактор.
function shsl_is_auto($name, $title) {
	if ($name === '') return true;
	$auto = sanitize_title($title);
	if ($auto === '') return false;
	if ($name === $auto) return true;
	if (!preg_match('/^(.+)-\d+$/', $name, $m)) return false;
	// Второе условие: WordPress укоротил очень длинный ярлык, чтобы поместился хвост.
	return $m[1] === $auto || (strlen($name) >= 180 && strpos($auto, $m[1]) === 0);
}

// Был ли у записи уже выданный или выбранный адрес.
function shsl_address_is_taken($old) {
	if (in_array($old->post_status, array('publish', 'future', 'private', 'trash'), true)) return true;
	if ($old->post_name === '') return false;
	// Ярлык есть и дата по Гринвичу заполнена: запись уже публиковали и сняли (или задали ей дату).
	if ($old->post_date_gmt !== '0000-00-00 00:00:00') return true;
	return !shsl_is_auto($old->post_name, $old->post_title);
}

// Укорачиваем ярлык только до первой публикации: выданный адрес не меняется.
function shsl_filter_post_data($data, $postarr) {
	if (defined('WP_IMPORTING') && WP_IMPORTING) return $data;
	$settings = shsl_settings();
	if (!in_array($data['post_type'], (array) $settings['post_types'], true)) return $data;
	if (!in_array($data['post_status'], array('publish', 'future'), true)) return $data;

	$id = empty($postarr['ID']) ? 0 : (int) $postarr['ID'];
	if ($id) {
		$old = get_post($id);
		if ($old && shsl_address_is_taken($old)) return $data;
	}

	$title = wp_unslash($data['post_title']);
	if (!shsl_is_auto($data['post_name'], $title)) return $data;

	$year = substr((string) $data['post_date'], 0, 4);
	$short = shsl_make_slug($title, $year === '0000' ? '' : $year, $settings);
	if ($short !== '' && $short !== $data['post_name']) {
		$parent = isset($data['post_parent']) ? (int) $data['post_parent'] : 0;
		$data['post_name'] = wp_unique_post_slug($short, $id, $data['post_status'], $data['post_type'], $parent);
	}
	return $data;
}
