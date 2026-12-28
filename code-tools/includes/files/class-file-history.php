<?php
namespace Easy_MCP_AI_Code_Tools\Files;

use Easy_MCP_AI\History\Change_Context;
use Easy_MCP_AI\History\Change_Log_Repository;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class File_History {

    public static function record( string $tool, string $path, string $action, array $before, array $after ): void {
        try {
            $context = Change_Context::all();
            ( new Change_Log_Repository() )->insert(
                array(
                    'audit_id'        => isset( $context['audit_id'] ) ? (int) $context['audit_id'] : null,
                    'auth_source'     => (string) ( $context['auth_source'] ?? 'legacy' ),
                    'token_id'        => (int) ( $context['token_id'] ?? 0 ),
                    'oauth_client_id' => isset( $context['oauth_client_id'] ) ? (string) $context['oauth_client_id'] : null,
                    'wp_user_id'      => (int) ( $context['wp_user_id'] ?? \get_current_user_id() ),
                    'tool_name'       => $tool,
                    'ip_address'      => isset( $context['ip_address'] ) ? (string) $context['ip_address'] : null,
                    'action'          => $action,
                    'object_type'     => 'system',
                    'object_id'       => 'file:' . $path,
                    'object_subtype'  => 'file',
                    'before_value'    => $before,
                    'after_value'     => $after,
                )
            );
        } catch ( \Throwable $e ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( sprintf( 'Easy MCP AI Code Tools file history entry failed: %s', $e->getMessage() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional debug logging
            }
        }
    }
}
