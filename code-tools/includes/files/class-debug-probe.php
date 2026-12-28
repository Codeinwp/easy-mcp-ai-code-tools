<?php
namespace Easy_MCP_AI_Code_Tools\Files;

use Easy_MCP_AI_Code_Tools\Php\Hook_Job;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Debug_Probe {

    const TTL = 60;

    const ID_ARG    = 'easy_mcp_ai_code_probe';
    const TOKEN_ARG = 'easy_mcp_ai_code_probe_token';

    const PROBE_TRANSIENT  = 'easy_mcp_ai_code_probe_';
    const ANSWER_TRANSIENT = 'easy_mcp_ai_code_probe_answer_';

    public function create(): array {
        $id    = bin2hex( random_bytes( 16 ) );
        $token = bin2hex( random_bytes( 32 ) );
        \set_transient( self::PROBE_TRANSIENT . $id, hash( 'sha256', $token ), self::TTL );
        return array(
            'id'    => $id,
            'token' => $token,
        );
    }

    public static function answer_from_request(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token is the proof, compared below.
        $id    = isset( $_GET[ self::ID_ARG ] ) ? $_GET[ self::ID_ARG ] : null;
        $token = isset( $_GET[ self::TOKEN_ARG ] ) ? $_GET[ self::TOKEN_ARG ] : null;
        // phpcs:enable
        if ( ! is_string( $id ) || ! is_string( $token ) || 1 !== preg_match( Hook_Job::ID_PATTERN, $id ) || 1 !== preg_match( Hook_Job::TOKEN_PATTERN, $token ) ) {
            return;
        }
        $hash = \get_transient( self::PROBE_TRANSIENT . $id );
        if ( ! is_string( $hash ) || ! hash_equals( $hash, hash( 'sha256', $token ) ) ) {
            return;
        }
        if ( ! \delete_transient( self::PROBE_TRANSIENT . $id ) ) {
            return;
        }
        \set_transient( self::ANSWER_TRANSIENT . $id, self::now(), self::TTL );
    }

    public function collect( string $id ): ?array {
        $answer = Hook_Job::fresh( self::ANSWER_TRANSIENT . $id );
        \delete_transient( self::ANSWER_TRANSIENT . $id );
        \delete_transient( self::PROBE_TRANSIENT . $id );
        if ( ! is_array( $answer ) || ! isset( $answer['error_log'] ) || ! is_string( $answer['error_log'] ) ) {
            return null;
        }
        foreach ( Config_Editor::NAMES as $name ) {
            if ( ! array_key_exists( $name, $answer ) ) {
                return null;
            }
        }
        return $answer;
    }

    public static function now(): array {
        return array(
            'WP_DEBUG'         => WP_DEBUG,
            'WP_DEBUG_LOG'     => WP_DEBUG_LOG,
            'WP_DEBUG_DISPLAY' => WP_DEBUG_DISPLAY,
            'error_log'        => (string) ini_get( 'error_log' ),
        );
    }
}
