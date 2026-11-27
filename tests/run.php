<?php
// Запуск: php tests/run.php
error_reporting(E_ALL);
set_error_handler(function ($n, $msg, $file, $line) { echo "PHP: $msg ($file:$line)\n"; exit(1); });
require __DIR__ . '/bootstrap.php';

$fail = 0;
$total = 0;
function is_($expected, $actual, $label) {
	global $fail, $total;
	$total++;
	if ($expected !== $actual) {
		$fail++;
		echo "FAIL $label\n  ждали:    " . var_export($expected, true) . "\n  получили: " . var_export($actual, true) . "\n";
	}
}

// Прогон через фильтр так, как его вызывает WordPress (4 аргумента, post_name уже заполнен ядром).
function save($title, $o = array()) {
	$o += array('status' => 'publish', 'name' => null, 'id' => 0, 'type' => 'post', 'date' => '2026-11-27 10:00:00');
	$name = $o['name'] === null ? (in_array($o['status'], array('draft', 'pending'), true) ? '' : sanitize_title($title)) : $o['name'];
	$data = array('post_title' => addslashes($title), 'post_name' => $name, 'post_type' => $o['type'], 'post_status' => $o['status'], 'post_date' => $o['date'], 'post_parent' => 0);
	$arr = array('ID' => $o['id']);
	$out = apply_filters('wp_insert_post_data', $data, $arr, $arr, (bool) $o['id']);
	return $out['post_name'];
}
function stored($id, $status, $name, $title, $gmt = '0000-00-00 00:00:00') {
	$GLOBALS['posts'][$id] = (object) array('post_status' => $status, 'post_name' => $name, 'post_title' => $title, 'post_date_gmt' => $gmt);
}
function opts($o) { $GLOBALS['options']['shsl_settings'] = $o + shsl_defaults(); }

$long = 'В Ольховке открыли новый детский сад для жителей микрорайона и соседних сёл';
$short = 'Урожай в районе';
$district = 'Постановление администрации муниципального образования Ивановский район от 12.05.2026 № 759 «Об утверждении порядка»';
$village = 'Решение Совета Ольховского сельского поселения Ивановского района от 3 марта 2026 года № 41/5 «О бюджете»';
$paragraph = 'Решение Совета Центрального сельского поселения № 12 § 3 «О налогах»';

// --- ядро
use_translit('ja');
is_('urozhaj-v-rajone', save($short), 'короткий не меняется, предлог остаётся');
is_('olhovke-otkryli-novyj-detskij-sad-zhitelej', save($long), 'длинный: 6 слов без предлогов');
is_('chto-izvestno-urozhae', shsl_short('«О» что известно, об урожае — и в', 3), 'предлог в кавычках и со знаками');
opts(array('max_words' => 3));
is_('olhovke-otkryli-novyj', save($long), 'настройка числа слов');
opts(array());
is_('v-i-na', shsl_short('В и на', 6), 'одни предлоги в коротком');
is_('v', shsl_short('В и', 1), 'одни предлоги в длинном: не пустой и не длиннее N');
is_('', shsl_short('!!!', 6), 'пустой заголовок');

foreach (array('ja', 'none') as $mode) {
	use_translit($mode);
	$s = urldecode(save('Приказ № 5 § 2 о школе'));
	is_(false, (bool) preg_match('/[№§]/u', $s), "№ и § не попадают в ярлык ($mode)");
	is_(5, count(explode('-', $s)), "№ и § не считаются словами ($mode)");
}
use_translit('ja');

is_('nepogody-po-novomu', shsl_short('Из-за непогоды по-новому', 3), '«из-за» выбрасывается, «по-новому» остаётся');

// --- документы: по умолчанию выключены
is_('postanovlenie-administracii-municipalnogo-obrazovanija-ivanovskij-rajon', save($district), 'модуль выключен');
opts(array('docs' => 1));
is_('postanovlenie-rajona-759-2026', save($district), 'документ района');
is_('reshenie-olhovskogo-sp-41-5-2026', save($village), 'документ СП, номер через дробь');
is_('reshenie-centralnogo-sp-12-3-2025', save($paragraph, array('date' => '2025-02-01 00:00:00')), '§ и год из даты записи');
is_('', shsl_doc_phrase('Решение принято: дороге быть', '2026'), 'без № — не документ');
is_('', shsl_doc_phrase('Решения № 5', '2026'), 'другое слово — не документ');
is_('', shsl_doc_phrase('О постановлении № 5', '2026'), 'не в начале — не документ');
$GLOBALS['taken'] = array('postanovlenie-rajona-759-2026');
is_('postanovlenie-rajona-759-2026-2', save($district), 'повтор получает -2');
$GLOBALS['taken'] = array();
opts(array());

// --- ярлык редактора и автоматический
is_('moj-yarlyk', save($long, array('name' => 'moj-yarlyk')), 'ярлык редактора сохраняется');
is_('a-b-c-d-e-f-g-h-i-j', save($long, array('name' => 'a-b-c-d-e-f-g-h-i-j')), 'длинный ярлык редактора не режется');
is_('olhovke', save($long, array('name' => 'olhovke')), 'ярлык-начало заголовка тоже ручной');
is_('olhovke-otkryli-novyj-detskij-sad-zhitelej', save($long, array('name' => sanitize_title($long) . '-2')), 'хвост -2 от WordPress');
$huge = str_repeat('Очень длинный заголовок ', 20);
$cut = substr(sanitize_title($huge), 0, 197) . '-2';
is_(true, shsl_is_auto($cut, $huge), 'обрезанный WordPress длинный ярлык с хвостом');

// --- только до первой публикации
$full = sanitize_title($long);
$want = 'olhovke-otkryli-novyj-detskij-sad-zhitelej';
foreach (array('publish', 'future', 'private', 'trash') as $st) {
	stored(5, $st, $full, $long, '2026-01-01 00:00:00');
	is_($full, save($long, array('id' => 5, 'name' => $full)), "запись в статусе $st не трогается");
}
is_('', save($long, array('status' => 'draft')), 'черновик не трогается');
stored(6, 'draft', '', $long);
is_($want, save($long, array('id' => 6)), 'черновик без ярлыка → публикация');
is_($want, save($long, array('id' => 6, 'status' => 'future')), 'отложенная публикация');
stored(7, 'draft', $full, $long);
is_($want, save($long, array('id' => 7, 'name' => $full)), 'черновик с автоярлыком (так делают транслитераторы)');
stored(8, 'draft', $full, $long, '2026-01-01 00:00:00');
is_($full, save($long, array('id' => 8, 'name' => $full)), 'снятая с публикации: старый адрес остаётся');
stored(9, 'draft', 'svoj-adres', $long);
is_('svoj-adres', save($long, array('id' => 9, 'name' => 'svoj-adres')), 'свой ярлык в черновике');
is_($full, save($long, array('type' => 'page')), 'тип не из настройки не трогается');
opts(array('post_types' => array('page')));
is_($want, save($long, array('type' => 'page')), 'выбранный тип обрабатывается');
opts(array());

// --- транслитераторы и без них
$title = 'Для жителей и гостей: ярмарка в центре села пройдёт в субботу';
use_translit('ja');
is_('zhitelej-gostej-jarmarka-centre-sela-projdjot', save($title), 'транслитератор ja');
use_translit('ya');
is_('zhitelej-gostej-yarmarka-centre-sela-projdjot', save($title), 'транслитератор ya');
use_translit('none');
$slug = save($title);
is_('жителей-гостей-ярмарка-центре-села', implode('-', array_slice(explode('-', urldecode($slug)), 0, 5)), 'без транслитератора: слова целые, предлогов нет');
is_(true, strlen($slug) <= 200, 'без транслитератора: не длиннее 200 байт');
foreach (array($title, $long, $short, $huge) as $t) {
	$s = save($t);
	is_(true, (bool) preg_match('//u', urldecode($s)) && !preg_match('/%(?![0-9a-f]{2})/', $s), "кириллица не разорвана: $t");
}
is_('урожай-в-районе', urldecode(save($short)), 'без транслитератора: короткий целиком');
opts(array('docs' => 1));
is_('решение-ольховского-сп-41-5-2026', urldecode(save($village)), 'без транслитератора: документ');
opts(array());

// --- пробный прогон ничего не пишет
function get_posts($a) {
	$p = array('post_title' => 'Урожай в районе', 'post_date' => '2026-01-01 00:00:00', 'post_name' => '15');
	return array((object) $p, (object) $p);
}
use_translit('ja');
$before = serialize(array($GLOBALS['options'], $GLOBALS['posts']));
$rows = shsl_dry_run(10, shsl_settings());
is_(array('title' => 'Урожай в районе', 'old' => '15', 'new' => 'urozhaj-v-rajone', 'repeat' => true), $rows[0], 'пробный прогон');
is_($before, serialize(array($GLOBALS['options'], $GLOBALS['posts'])), 'данные не изменились');

// --- синтаксис не новее PHP 7.1 (грубая проверка по тексту)
foreach (array_merge(array(dirname(__DIR__) . '/short-slugs.php', dirname(__DIR__) . '/uninstall.php'), glob(dirname(__DIR__) . '/includes/*.php')) as $file) {
	is_(0, preg_match('/\bfn\s*\(|\?\?=|\?->|\bmatch\s*\(|str_contains|str_starts_with|str_ends_with|array_key_first|array_key_last|(public|private|protected)\s+\??[a-z]+\s+\$/m', file_get_contents($file), $m), 'PHP 7.1: ' . basename($file) . ' ' . implode(' ', $m));
}

echo $fail ? "Провалено $fail из $total\n" : "OK: $total проверок\n";
exit($fail ? 1 : 0);
