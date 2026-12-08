<?php
namespace Easy_MCP_AI_Code_Tools\Php;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Value_Export {

    const DEPTH = 4;

    const ITEMS = 50;

    const STRING_BYTES = 8192;

    const KEY_BYTES = 200;

    const MORE_KEY = '...';

    public static function of( $value ) {
        return self::export( $value, 0, array() );
    }

    private static function export( $value, int $depth, array $inside ) {
        if ( null === $value || is_bool( $value ) || is_int( $value ) ) {
            return $value;
        }
        if ( is_float( $value ) ) {
            return is_finite( $value ) ? $value : ( is_nan( $value ) ? 'NAN' : ( $value > 0 ? 'INF' : '-INF' ) );
        }
        if ( is_string( $value ) ) {
            return self::text( $value, self::STRING_BYTES );
        }
        if ( is_array( $value ) ) {
            return $depth >= self::DEPTH ? sprintf( '(array of %d)', count( $value ) ) : self::entries( $value, $depth, $inside );
        }
        if ( $value instanceof \Closure ) {
            return '(closure)';
        }
        if ( $value instanceof \UnitEnum ) {
            return sprintf( '(enum %s::%s)', get_class( $value ), $value->name );
        }
        if ( is_object( $value ) ) {
            if ( in_array( spl_object_id( $value ), $inside, true ) ) {
                return sprintf( '(object %s, shown above)', get_class( $value ) );
            }
            if ( $depth >= self::DEPTH ) {
                return sprintf( '(object %s)', get_class( $value ) );
            }
            $inside[] = spl_object_id( $value );
            return array(
                'object'     => get_class( $value ),
                'properties' => self::entries( get_object_vars( $value ), $depth, $inside ),
            );
        }
        return sprintf( '(%s)', is_resource( $value ) ? 'resource ' . get_resource_type( $value ) : gettype( $value ) );
    }

    public static function text( string $text, int $max ): string {
        if ( 1 !== preg_match( '//u', $text ) ) {
            return sprintf( '(binary string, %d bytes)', strlen( $text ) );
        }
        if ( strlen( $text ) <= $max ) {
            return $text;
        }
        $cut = function_exists( 'mb_strcut' ) ? mb_strcut( $text, 0, $max, 'UTF-8' ) : (string) preg_replace( '/[\x80-\xBF]*\z/', '', substr( $text, 0, $max ) );
        return $cut . sprintf( ' [cut: %1$d of %2$d bytes shown]', strlen( $cut ), strlen( $text ) );
    }

    private static function entries( array $entries, int $depth, array $inside ): array {
        $exported = array();
        foreach ( array_slice( $entries, 0, self::ITEMS, true ) as $key => $entry ) {
            $exported[ is_string( $key ) ? self::text( $key, self::KEY_BYTES ) : $key ] = self::export( $entry, $depth + 1, $inside );
        }
        $left_out = count( $entries ) - self::ITEMS;
        if ( $left_out > 0 ) {
            $exported[ self::MORE_KEY ] = sprintf( '%d more', $left_out );
        }
        return $exported;
    }
}
