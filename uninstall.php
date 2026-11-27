<?php
// Удаляется только настройка. Ярлыки записей остаются как есть.
defined('WP_UNINSTALL_PLUGIN') || exit;
delete_option('shsl_settings');
