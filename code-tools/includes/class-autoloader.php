<?php
namespace Easy_MCP_AI_Code_Tools;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Autoloader {

    const PREFIX = 'Easy_MCP_AI_Code_Tools\\';

    const FILE_PREFIXES = array( 'class-', 'trait-', 'interface-' );

    private static $registered = false;

    public static function register(): void {
        if ( self::$registered ) {
            return;
        }
        self::$registered = true;
        spl_autoload_register( array( __CLASS__, 'load' ) );
    }

    public static function load( $class ): void {
        $file = self::file_of( (string) $class );
        if ( null !== $file ) {
            require_once $file;
        }
    }

    public static function file_of( string $class ): ?string {
        if ( 0 !== strpos( $class, self::PREFIX ) ) {
            return null;
        }
        $parts = explode( '\\', substr( $class, strlen( self::PREFIX ) ) );
        $name  = self::slug( (string) array_pop( $parts ) );
        $dir   = __DIR__ . '/';
        foreach ( $parts as $part ) {
            $dir .= self::slug( $part ) . '/';
        }
        foreach ( self::FILE_PREFIXES as $prefix ) {
            if ( is_readable( $dir . $prefix . $name . '.php' ) ) {
                return $dir . $prefix . $name . '.php';
            }
        }
        return null;
    }

    private static function slug( string $segment ): string {
        return strtolower( str_replace( '_', '-', $segment ) );
    }
}
