<?php
namespace Easy_MCP_AI_Code_Tools;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Plugin {

    const CONTRACT = 1;

    const TOOL_CLASSES_FILTER = 'easy_mcp_ai_privileged_tool_classes';

    const UNAVAILABLE_ACTION = 'easy_mcp_ai_privileged_tool_unavailable';

    const TOOLS = array(
        'wp_privileged_sql_run'                => Tools\Sql_Run::class,
        'wp_privileged_execute_php_run'        => Tools\Execute_Php_Run::class,
        'wp_privileged_files_write_apply'      => Tools\Files_Write_Apply::class,
        'wp_privileged_files_write_debug_mode' => Tools\Files_Write_Debug_Mode::class,
    );

    const TOOL_NAMES = array( 'wp_privileged_sql_run', 'wp_privileged_execute_php_run', 'wp_privileged_files_write_apply', 'wp_privileged_files_write_debug_mode' );

    const BIND_ACTION = 'easy_mcp_ai_code_tools_bind';

    const CAPABILITY = 'manage_options';

    private static $booted = false;

    private static $file = '';

    public static function boot( string $file ): void {
        if ( self::$booted ) {
            return;
        }
        self::$booted = true;
        self::$file   = $file;

        \add_filter( self::TOOL_CLASSES_FILTER, array( __CLASS__, 'tool_classes' ) );
        \add_action( self::UNAVAILABLE_ACTION, array( Availability::class, 'answer' ), 10, 2 );

        \register_activation_hook( $file, array( Site_Lock::class, 'bind' ) );
        \register_uninstall_hook( $file, array( __CLASS__, 'uninstall' ) );
        Updates::register( $file );

        \add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
        \add_filter( 'all_plugins', array( __CLASS__, 'plugin_rows' ) );
        \add_action( 'admin_post_' . self::BIND_ACTION, array( __CLASS__, 'handle_bind' ) );

        Php\Hook_Job::attach_from_request();
        Files\Debug_Probe::answer_from_request();
        Yoast_Permalink_Cleanup::register();

        if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\\WP_CLI' ) ) {
            \WP_CLI::add_command( 'easy-mcp-ai-code-tools', Cli::class );
        }
    }

    public static function contract_ok(): bool {
        $groups = '\\Easy_MCP_AI\\Privileged\\Privileged_Groups';
        return class_exists( $groups ) && defined( $groups . '::CONTRACT_VERSION' ) && self::CONTRACT === constant( $groups . '::CONTRACT_VERSION' );
    }

    public static function tool_classes( $classes ) {
        if ( ! self::contract_ok() ) {
            return $classes;
        }
        return array_merge( is_array( $classes ) ? array_values( $classes ) : array(), array_values( self::TOOLS ) );
    }

    private static function setting( string $name ) {
        $config = '\\Easy_MCP_AI\\Config';
        return class_exists( $config ) ? $config::get( $name ) : null;
    }

    private static function branded( string $text ): string {
        $config = '\\Easy_MCP_AI\\Config';
        return class_exists( $config ) ? (string) $config::brand( $text ) : $text;
    }

    public static function plugin_rows( $plugins ) {
        if ( is_array( $plugins ) && self::setting( 'hide_plugin_row' ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
            unset( $plugins[ \plugin_basename( self::$file ) ] );
        }
        return $plugins;
    }

    public static function render_notice(): void {
        if ( ! \current_user_can( self::CAPABILITY ) || self::setting( 'hide_admin' ) ) {
            return;
        }
        if ( ! self::contract_ok() ) {
            printf(
                '<div class="notice notice-error"><p>%s</p></div>',
                \esc_html( self::branded( 'Easy MCP AI Code Tools is not running: it needs the matching version of Easy MCP AI, active on this site. Install the two from the same release.' ) )
            );
            return;
        }
        if ( Environment::override_on() || Site_Lock::holds() ) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%1$s</p><form method="post" action="%2$s"><input type="hidden" name="action" value="%3$s" />%4$s<p><button type="submit" class="button">%5$s</button></p></form></div>',
            \esc_html(
                self::branded(
                    Site_Lock::is_set()
                        ? 'Easy MCP AI Code Tools was set up on another site address, so its tools are off on this one.'
                        : 'Easy MCP AI Code Tools is not bound to this site\'s address yet, so its tools are off.'
                )
            ),
            \esc_url( \admin_url( 'admin-post.php' ) ),
            \esc_attr( self::BIND_ACTION ),
            \wp_nonce_field( self::BIND_ACTION, '_wpnonce', true, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core's nonce field markup.
            \esc_html( 'Bind to this site' )
        );
    }

    public static function handle_bind(): void {
        if ( ! \current_user_can( self::CAPABILITY ) ) {
            \wp_die( \esc_html( 'You are not allowed to do this.' ), '', array( 'response' => 403 ) );
        }
        \check_admin_referer( self::BIND_ACTION );
        Site_Lock::bind();
        \wp_safe_redirect( \wp_get_referer() ? \wp_get_referer() : \admin_url() );
        exit;
    }

    public static function uninstall(): void {
        Site_Lock::forget();
        Php\Hook_Job::forget_all();
        Files\Backups::forget_all();
        Updates::forget();
    }
}
