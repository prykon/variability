<?php
/**
 * Plugin Name: Variability
 * Description: Create shortcodes that return custom variable values, manageable from the admin panel.
 * Version: 1.0.0
 * Author: Dario Manoukian
 * Requires at least: 5.0
 * Text Domain: variability
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'VARIABILITY_TABLE', 'variability_shortcodes' );
define( 'VARIABILITY_URL', plugin_dir_url( __FILE__ ) );
define( 'VARIABILITY_DIR', plugin_dir_path( __FILE__ ) );

// --- i18n ---

function variability_load_textdomain() {
    $locale   = determine_locale();
    $lang_dir = VARIABILITY_DIR . 'languages/';

    // Spanish variants (es_ES, es_MX, es_AR, …) use es_ES as fallback.
    // All other locales fall back to English (source strings).
    if ( str_starts_with( $locale, 'es_' ) ) {
        $specific = $lang_dir . "variability-{$locale}.mo";
        $mofile   = file_exists( $specific ) ? $specific : $lang_dir . 'variability-es_ES.mo';
        load_textdomain( 'variability', $mofile );
    }
}
add_action( 'init', 'variability_load_textdomain' );

// --- Installation ---

function variability_install() {
    global $wpdb;
    $table   = $wpdb->prefix . VARIABILITY_TABLE;
    $charset = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE IF NOT EXISTS $table (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        shortcode_name VARCHAR(191) NOT NULL UNIQUE,
        shortcode_value TEXT NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id)
    ) $charset;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}
register_activation_hook( __FILE__, 'variability_install' );

// --- Register all shortcodes from DB ---

function variability_register_shortcodes() {
    global $wpdb;
    $table = $wpdb->prefix . VARIABILITY_TABLE;
    $rows  = $wpdb->get_results( "SELECT shortcode_name, shortcode_value FROM $table" );

    foreach ( $rows as $row ) {
        $name  = $row->shortcode_name;
        $value = $row->shortcode_value;
        add_shortcode( $name, function() use ( $value ) {
            return esc_html( $value );
        } );
    }
}
add_action( 'init', 'variability_register_shortcodes' );

// --- Admin menu ---

function variability_admin_menu() {
    add_management_page(
        'Variability',
        'Variability',
        'manage_options',
        'variability',
        'variability_admin_page'
    );
}
add_action( 'admin_menu', 'variability_admin_menu' );

// --- Handle form submissions ---

function variability_handle_actions() {
    if ( ! current_user_can( 'manage_options' ) ) return;
    if ( ! isset( $_POST['variability_nonce'] ) ) return;

    global $wpdb;
    $table = $wpdb->prefix . VARIABILITY_TABLE;

    // Add
    if ( isset( $_POST['variability_action'] ) && $_POST['variability_action'] === 'save' ) {
        if ( ! wp_verify_nonce( $_POST['variability_nonce'], 'variability_save' ) ) {
            wp_die( __( 'Security check failed.', 'variability' ) );
        }

        $name  = sanitize_key( $_POST['shortcode_name'] );
        $value = sanitize_text_field( $_POST['shortcode_value'] );

        if ( empty( $name ) ) {
            wp_redirect( add_query_arg( 'variability_msg', 'empty_name', admin_url( 'tools.php?page=variability' ) ) );
            exit;
        }

        $wpdb->insert( $table, [ 'shortcode_name' => $name, 'shortcode_value' => $value ] );

        wp_redirect( add_query_arg( 'variability_msg', 'saved', admin_url( 'tools.php?page=variability' ) ) );
        exit;
    }

    // Delete
    if ( isset( $_POST['variability_action'] ) && $_POST['variability_action'] === 'delete' ) {
        if ( ! wp_verify_nonce( $_POST['variability_nonce'], 'variability_delete' ) ) {
            wp_die( __( 'Security check failed.', 'variability' ) );
        }
        $id = intval( $_POST['variability_id'] );
        $wpdb->delete( $table, [ 'id' => $id ] );
        wp_redirect( add_query_arg( 'variability_msg', 'deleted', admin_url( 'tools.php?page=variability' ) ) );
        exit;
    }
}
add_action( 'admin_init', 'variability_handle_actions' );

// --- Admin page ---

function variability_admin_page() {
    if ( ! current_user_can( 'manage_options' ) ) return;

    global $wpdb;
    $table = $wpdb->prefix . VARIABILITY_TABLE;
    $rows  = $wpdb->get_results( "SELECT * FROM $table ORDER BY shortcode_name ASC" );
    $msg   = $_GET['variability_msg'] ?? '';
    ?>
    <div class="wrap">
        <h1>
            <img src="<?php echo esc_url( VARIABILITY_URL . 'icon.png' ); ?>" alt="Variability" style="height:36px;vertical-align:middle;margin-right:10px;">
            Variability
        </h1>

        <?php if ( $msg === 'saved' ) : ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Variable saved.', 'variability' ); ?></p></div>
        <?php elseif ( $msg === 'deleted' ) : ?>
            <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Variable deleted.', 'variability' ); ?></p></div>
        <?php elseif ( $msg === 'empty_name' ) : ?>
            <div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Shortcode name cannot be empty.', 'variability' ); ?></p></div>
        <?php endif; ?>

        <h2><?php esc_html_e( 'Add New Variable', 'variability' ); ?></h2>
        <form method="post">
            <?php wp_nonce_field( 'variability_save', 'variability_nonce' ); ?>
            <input type="hidden" name="variability_action" value="save">
            <table class="form-table" role="presentation">
                <tr>
                    <th><label for="shortcode_name"><?php esc_html_e( 'Shortcode name', 'variability' ); ?></label></th>
                    <td>
                        <input
                            type="text"
                            id="shortcode_name"
                            name="shortcode_name"
                            value=""
                            class="regular-text"
                            placeholder="<?php esc_attr_e( 'e.g. sitewide_discount', 'variability' ); ?>"
                            required
                        >
                        <p class="description">
                            <?php
                            printf(
                                /* translators: %s: example shortcode tag */
                                esc_html__( 'Use only lowercase letters, numbers, and underscores. Used as %s.', 'variability' ),
                                '<code>[shortcode_name]</code>'
                            );
                            ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th><label for="shortcode_value"><?php esc_html_e( 'Value', 'variability' ); ?></label></th>
                    <td>
                        <input
                            type="text"
                            id="shortcode_value"
                            name="shortcode_value"
                            value=""
                            class="regular-text"
                            placeholder="<?php esc_attr_e( 'e.g. 30%', 'variability' ); ?>"
                        >
                    </td>
                </tr>
            </table>
            <?php submit_button( __( 'Add Variable', 'variability' ) ); ?>
        </form>

        <hr>

        <h2><?php esc_html_e( 'Existing Variables', 'variability' ); ?></h2>
        <?php if ( empty( $rows ) ) : ?>
            <p><?php esc_html_e( 'No variables yet.', 'variability' ); ?></p>
        <?php else : ?>
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Shortcode', 'variability' ); ?></th>
                    <th><?php esc_html_e( 'Value', 'variability' ); ?></th>
                    <th><?php esc_html_e( 'Actions', 'variability' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $rows as $row ) : ?>
                <tr>
                    <td><code>[<?php echo esc_html( $row->shortcode_name ); ?>]</code></td>
                    <td><?php echo esc_html( $row->shortcode_value ); ?></td>
                    <td>
                        <form method="post" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this variable?', 'variability' ) ); ?>')">
                            <?php wp_nonce_field( 'variability_delete', 'variability_nonce' ); ?>
                            <input type="hidden" name="variability_action" value="delete">
                            <input type="hidden" name="variability_id" value="<?php echo esc_attr( $row->id ); ?>">
                            <button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'variability' ); ?></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <div class="notice notice-info is-dismissible" style="padding:12px 16px;">
            <strong><?php esc_html_e( 'How to use:', 'variability' ); ?></strong>
            <?php esc_html_e( 'Create a variable below, then paste its shortcode anywhere in your posts, pages, or widgets.', 'variability' ); ?><br>
            <strong><?php esc_html_e( 'Example:', 'variability' ); ?></strong>
            <?php
            printf(
                /* translators: 1: shortcode name, 2: shortcode value, 3: shortcode tag, 4: shortcode value repeated */
                esc_html__( 'Add a variable with name %1$s and value %2$s, then write %3$s in your content — it will display %4$s wherever placed.', 'variability' ),
                '<code>' . esc_html__( 'sitewide_discount', 'variability' ) . '</code>',
                '<code>30%</code>',
                '<code>[' . esc_html__( 'sitewide_discount', 'variability' ) . ']</code>',
                '<em>30%</em>'
            );
            ?>
        </div>
    </div>
    <?php
}
