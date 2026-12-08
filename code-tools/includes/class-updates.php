<?php
namespace Easy_MCP_AI_Code_Tools;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Updates {

    const PRODUCT_SLUG = 'easy-mcp-ai-code-tools';

    const PRODUCT_KEY = 'easy_mcp_ai_code_tools';

    private static $file = '';

    public static function register( string $file ): void {
        if ( self::PRODUCT_SLUG !== basename( dirname( $file ) ) || file_exists( dirname( $file ) . '/easy-mcp-ai.php' ) ) {
            return;
        }
        self::$file = $file;

        \add_filter( 'themeisle_sdk_products', array( __CLASS__, 'register_product' ), PHP_INT_MAX );
        \add_filter( 'themeisle_sdk_disable_featured_plugins', array( __CLASS__, 'featured_plugins_off' ) );
        foreach ( self::policy() as $hook => $callback ) {
            \add_filter( $hook, $callback );
        }

        \add_action( 'init', array( __CLASS__, 'keep_consent_unanswered' ) );
    }

    public static function register_product( $products ): array {
        $products   = is_array( $products ) ? array_values( $products ) : array();
        $products[] = self::$file;

        return $products;
    }

    public static function policy(): array {
        return array(
            self::PRODUCT_KEY . '_hide_license_field'         => '__return_true',
            self::PRODUCT_KEY . '_hide_license_notices'       => '__return_true',

            self::PRODUCT_SLUG . '_sdk_enable_logger'         => '__return_false',
            self::PRODUCT_SLUG . '_sdk_enable_crash_reporter' => '__return_false',

            self::PRODUCT_SLUG . '_load_dashboard_widget'     => '__return_false',
        );
    }

    public static function featured_plugins_off( $off ) {
        foreach ( self::other_products() as $file ) {
            if ( ! self::header_says_yes( $file, 'WordPress Available' ) ) {
                return $off;
            }
        }

        return true;
    }

    public static function keep_consent_unanswered(): void {
        $free = array();
        foreach ( self::other_products() as $file ) {
            if ( self::header_says_yes( $file, 'Requires License' ) ) {
                return;
            }
            if ( self::header_says_yes( $file, 'WordPress Available' ) ) {
                $free[] = $file;
            }
        }

        foreach ( $free as $file ) {
            $key = str_replace( '-', '_', strtolower( trim( basename( dirname( $file ) ) ) ) );
            \add_filter( 'default_option_' . $key . '_logger_flag', array( __CLASS__, 'consent_not_given' ) );
        }
    }

    public static function consent_not_given(): string {
        return 'no';
    }

    private static function other_products(): array {
        $files = array();
        foreach ( (array) \apply_filters( 'themeisle_sdk_products', array() ) as $file ) {
            if ( is_string( $file ) && self::$file !== $file && is_file( $file ) ) {
                $files[] = $file;
            }
        }

        return $files;
    }

    private static function header_says_yes( string $file, string $header ): bool {
        $headers = \get_file_data( $file, array( 'value' => $header ) );

        return 'yes' === $headers['value'];
    }

    public static function forget(): void {
        \delete_option( self::PRODUCT_KEY . '_install' );
        \delete_option( self::PRODUCT_SLUG . '_version' );
        \delete_option( self::PRODUCT_KEY . '_license_data' );
        \delete_option( self::PRODUCT_KEY . '_crash_data' );
        \delete_transient( self::PRODUCT_KEY . '_license_data' );
    }
}
