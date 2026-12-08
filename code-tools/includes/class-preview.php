<?php
namespace Easy_MCP_AI_Code_Tools;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Preview {

    public static function measure( string $text ): string {
        return sprintf( '%1$s bytes, SHA-256 %2$s…', number_format( strlen( $text ) ), substr( hash( 'sha256', $text ), 0, 16 ) );
    }
}
