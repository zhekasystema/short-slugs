<?php
defined('ABSPATH') || exit;

/**
 * Решения и постановления: «вид + орган + номер + § + год». Всё различающее у них в конце заголовка,
 * поэтому простая обрезка даёт одинаковые адреса. Возвращает русскую фразу или '' (не документ).
 */
function shsl_doc_phrase($title, $year) {
	$t = html_entity_decode(strip_tags($title), ENT_QUOTES, 'UTF-8');
	$t = trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $t));
	if (!preg_match('/^(постановление|решение|распоряжение)(?!\p{L})/iu', $t, $type)) return '';
	if (!preg_match('~№\s*(\d+(?:[/-][\d\p{L}]{1,4}(?!\p{L}))?)~u', $t, $num)) return '';
	$parts = array($type[1]);
	// Орган определяем по словам «сельского поселения»: название бывает общим у района и поселения.
	if (preg_match('/(\p{L}+(?:ого|его))\s+сельского\s+поселения/iu', $t, $sp)) {
		$parts[] = $sp[1];
		$parts[] = 'сп';
	} elseif (preg_match('/район/iu', $t)) {
		$parts[] = 'района';
	}
	$parts[] = str_replace('/', '-', $num[1]);
	if (preg_match('/§\s*(\d+)/u', $t, $par)) $parts[] = $par[1];
	if (preg_match('/(?<!\d)(20\d\d)(?!\d)/u', $t, $y)) $year = $y[1];
	if ($year) $parts[] = $year;
	return implode(' ', $parts);
}
