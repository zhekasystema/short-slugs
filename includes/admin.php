<?php
defined('ABSPATH') || exit;

add_action('admin_menu', function () {
	add_options_page('Короткие ярлыки', 'Короткие ярлыки', 'manage_options', 'short-slugs', 'shsl_admin_page');
});

add_action('admin_init', function () {
	register_setting('shsl', SHSL_OPTION, array('sanitize_callback' => 'shsl_sanitize_settings'));
});

function shsl_sanitize_settings($input) {
	$input = is_array($input) ? $input : array();
	$types = isset($input['post_types']) ? array_map('sanitize_key', (array) $input['post_types']) : array();
	return array(
		'max_words'  => min(20, max(1, isset($input['max_words']) ? (int) $input['max_words'] : 6)),
		'post_types' => array_values(array_intersect($types, get_post_types(array('public' => true)))),
		'docs'       => empty($input['docs']) ? 0 : 1,
	);
}

/**
 * Пробный прогон: только читает. Берёт последние опубликованные записи и показывает,
 * какой ярлык они получили бы как новые.
 */
function shsl_dry_run($limit, array $settings) {
	if (empty($settings['post_types'])) return array();
	$posts = get_posts(array(
		'post_type'        => $settings['post_types'],
		'post_status'      => 'publish',
		'posts_per_page'   => $limit,
		'orderby'          => 'date',
		'order'            => 'DESC',
		'suppress_filters' => true,
	));
	$rows = array();
	$seen = array();
	foreach ($posts as $post) {
		$new = shsl_make_slug($post->post_title, substr($post->post_date, 0, 4), $settings);
		$seen[$new] = isset($seen[$new]) ? $seen[$new] + 1 : 1;
		$rows[] = array('title' => $post->post_title, 'old' => $post->post_name, 'new' => $new);
	}
	foreach ($rows as $i => $row) {
		$rows[$i]['repeat'] = $seen[$row['new']] > 1;
	}
	return $rows;
}

function shsl_admin_page() {
	if (!current_user_can('manage_options')) return;
	$s = shsl_settings();
	$name = SHSL_OPTION;
	?>
	<div class="wrap">
	<h1>Короткие ярлыки</h1>
	<p>Действует только на новые записи до первой публикации. Уже выданные адреса не меняются.</p>
	<form method="post" action="options.php">
		<?php settings_fields('shsl'); ?>
		<table class="form-table">
			<tr><th><label for="shsl-max">Слов в ярлыке, не больше</label></th>
				<td><input id="shsl-max" type="number" min="1" max="20" name="<?php echo esc_attr($name); ?>[max_words]" value="<?php echo (int) $s['max_words']; ?>"></td></tr>
			<tr><th>Типы записей</th><td>
				<?php foreach (get_post_types(array('public' => true), 'objects') as $type) :
					if ($type->name === 'attachment') continue; ?>
					<label><input type="checkbox" name="<?php echo esc_attr($name); ?>[post_types][]" value="<?php echo esc_attr($type->name); ?>" <?php checked(in_array($type->name, (array) $s['post_types'], true)); ?>> <?php echo esc_html($type->label); ?></label><br>
				<?php endforeach; ?>
			</td></tr>
			<tr><th>Официальные документы</th><td>
				<label><input type="checkbox" name="<?php echo esc_attr($name); ?>[docs]" value="1" <?php checked(!empty($s['docs'])); ?>> Ярлык «вид-орган-номер-§-год» для заголовков, которые начинаются с «Постановление», «Решение», «Распоряжение» и содержат «№»</label>
			</td></tr>
		</table>
		<?php submit_button(); ?>
	</form>

	<h2>Пробный прогон</h2>
	<p>Ничего не записывает. Считает по сохранённым настройкам.</p>
	<?php $limit = isset($_GET['shsl_limit']) ? min(2000, max(1, (int) $_GET['shsl_limit'])) : 200; ?>
	<form method="get">
		<input type="hidden" name="page" value="short-slugs">
		<?php wp_nonce_field('shsl_dry', '_shsl_nonce', false); ?>
		<label>Последних записей: <input type="number" name="shsl_limit" min="1" max="2000" value="<?php echo (int) $limit; ?>"></label>
		<?php submit_button('Прогнать', 'secondary', '', false); ?>
	</form>
	<?php
	if (isset($_GET['shsl_limit'])) {
		check_admin_referer('shsl_dry', '_shsl_nonce');
		$rows = shsl_dry_run($limit, $s);
		$repeats = count(array_filter(array_column($rows, 'repeat')));
		?>
		<p>Записей: <?php echo count($rows); ?>. С повторяющимся новым ярлыком: <?php echo (int) $repeats; ?> (при публикации получат -2, -3).</p>
		<table class="widefat striped">
			<thead><tr><th>Заголовок</th><th>Нынешний ярлык (не изменится)</th><th>Был бы у новой записи</th></tr></thead>
			<tbody>
			<?php foreach ($rows as $row) : ?>
				<tr><td><?php echo esc_html($row['title']); ?></td>
					<td><code><?php echo esc_html(urldecode($row['old'])); ?></code></td>
					<td><code><?php echo esc_html(urldecode($row['new'])); ?></code><?php echo $row['repeat'] ? ' <strong>повтор</strong>' : ''; ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}
	?>
	</div>
	<?php
}
