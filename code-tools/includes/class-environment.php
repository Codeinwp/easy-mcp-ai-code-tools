<?php
namespace Easy_MCP_AI_Code_Tools;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Environment {

    const OVERRIDE = 'EASY_MCP_AI_DEV_MODE_TOOLS';

    const ENVIRONMENT_TYPES = array( 'staging', 'development', 'local' );

    const TLDS = array( 'local', 'localhost', 'staging', 'test', 'example', 'invalid', 'backup' );

    const LABELS = array(
        'dev',
        'local',
        'test',
        'staging',
        'stage',
        'stg',
        'wp-staging',
        'wpstaging',
        'development',
        'wptest',
        'backup',
        'preview',
        'preprod',
        'qa',
        'uat',
        'sandbox',
        'demo',
        'beta',
        'mirror',
    );

    const NUMBERED_LABEL = '/\Astaging[0-9]+\z/';

    const HOSTS = array(
        'wpengine.com',
        'wpenginepowered.com',
        'sg-host.com',
        'cloudwaysapps.com',
        'closte.com',
        'runcloud.link',
        'kinsta.cloud',
        'pantheonsite.io',
        'onrocket.site',
        'pressdns.com',
        'bigscoots-staging.com',
        'flywheelstaging.com',
        'wpstage.net',
        'wpserveur.net',
        'myftpupload.com',
        'myraidbox.de',
        'elementor.cloud',
        'lndo.site',
        'ddev.site',
        'instawp.co',
        'instawp.link',
        'instawp.xyz',
        'instawp.site',
        'instawp.dev',
        'tastewp.com',
        'mystagingwebsite.com',
        'wpcomstaging.com',
        'convesio.cloud',
        '10web.io',
        'plesk.page',
        'sandywp.dev',
        'sandywp.cc',
    );

    const HOST_PATTERN = '/(?:^|\.)(?:[a-z0-9]+-sandywp|s[0-9]+-tastewp)\.com\z/';

    public static function override_on(): bool {
        if ( defined( self::OVERRIDE ) ) {
            return self::is_true( constant( self::OVERRIDE ) );
        }
        $value = getenv( self::OVERRIDE );
        return false !== $value && self::is_true( $value );
    }

    public static function override_source(): string {
        return ! defined( self::OVERRIDE ) && false !== getenv( self::OVERRIDE ) ? 'environment' : 'constant';
    }

    public static function is_non_production(): bool {
        $home = \get_option( 'home' );
        return self::looks_non_production(
            \Easy_MCP_AI\Site_Host::normalize( is_string( $home ) && '' !== $home ? $home : (string) \home_url() ),
            function_exists( 'wp_get_environment_type' ) ? (string) \wp_get_environment_type() : ''
        );
    }

    public static function looks_non_production( string $host, string $environment_type ): bool {
        if ( in_array( $environment_type, self::ENVIRONMENT_TYPES, true ) ) {
            return true;
        }
        $host = strtolower( trim( $host ) );
        if ( '' === $host ) {
            return false;
        }
        if ( false === strpos( $host, '.' ) || false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
            return true;
        }
        $labels = explode( '.', $host );
        if ( in_array( end( $labels ), self::TLDS, true ) ) {
            return true;
        }
        $left = array_slice( $labels, 0, -2 );
        if ( array_intersect( $left, self::LABELS ) || preg_grep( self::NUMBERED_LABEL, $left ) ) {
            return true;
        }
        foreach ( self::HOSTS as $staging_host ) {
            if ( $host === $staging_host || substr( $host, -strlen( $staging_host ) - 1 ) === '.' . $staging_host ) {
                return true;
            }
        }
        return 1 === preg_match( self::HOST_PATTERN, $host );
    }

    private static function is_true( $value ): bool {
        return is_scalar( $value ) && true === filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
    }
}
