<?php
if (!defined('WPINC')) {
    die;
}

class XCRM_User_Meta {
    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('show_user_profile', [$this, 'display_fields']);
        add_action('edit_user_profile', [$this, 'display_fields']);
    }

    public function display_fields($user) {
        $client_id = get_user_meta($user->ID, 'xcrm_client_id', true);
        $client_pid = get_user_meta($user->ID, 'xcrm_client_pid', true);
        ?>
        <h2>XForosh</h2>
        <table class="form-table">
            <tr>
                <th><label for="xcrm_client_id">Client ID</label></th>
                <td>
                    <input type="text" id="xcrm_client_id" value="<?php echo esc_attr($client_id); ?>" class="regular-text" readonly disabled>
                    <p class="description">این فیلد توسط سیستم XForosh مدیریت می‌شود.</p>
                </td>
            </tr>
            <tr>
                <th><label for="xcrm_client_pid">Client PID</label></th>
                <td>
                    <input type="text" id="xcrm_client_pid" value="<?php echo esc_attr($client_pid); ?>" class="regular-text" readonly disabled>
                    <p class="description">این فیلد توسط سیستم XForosh مدیریت می‌شود.</p>
                </td>
            </tr>
        </table>
        <?php
    }
}

XCRM_User_Meta::get_instance();
