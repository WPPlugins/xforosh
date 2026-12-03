<?php
if (!defined('WPINC')) {
    die;
}

/**
 * Render a shared admin partial.
 *
 * @param string $name Partial file name (without .php) under admin/views/partials.
 * @param array  $vars Variables extracted into the partial scope.
 */
function xcrm_partial($name, $vars = []) {
    $file = XCRM_PLUGIN_DIR . 'admin/views/partials/' . $name . '.php';
    if (!file_exists($file)) {
        return;
    }
    extract($vars, EXTR_SKIP);
    include $file;
}
