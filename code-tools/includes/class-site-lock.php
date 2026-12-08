<?php
namespace Easy_MCP_AI_Code_Tools;

use Easy_MCP_AI\Site_Host;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Site_Lock {

    const OPTION = 'easy_mcp_ai_code_tools_site';

    public static function address_hash(): string {
        return class_exists( Site_Host::class ) ? (string) Site_Host::current_hash() : '';
    }

    public static function bind(): bool {
        $hash = self::address_hash();
        if ( '' === $hash ) {
            return false;
        }
        \update_option( self::OPTION, $hash, false );
        return self::holds();
    }

    public static function holds(): bool {
        $stored = \get_option( self::OPTION, '' );
        return is_string( $stored ) && Site_Host::matches_hash( $stored );
    }

    public static function is_set(): bool {
        $stored = \get_option( self::OPTION, '' );
        return is_string( $stored ) && '' !== $stored;
    }

    public static function forget(): void {
        \delete_option( self::OPTION );
    }
}
