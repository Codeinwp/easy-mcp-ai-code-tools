<?php
namespace Easy_MCP_AI_Code_Tools\Files;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Backups {

    const PREFIX = 'easy_mcp_ai_code_tools_backup_';

    const CLAIM_SECONDS = 120;

    const HISTORY_DENYLIST_FILTER = 'easy_mcp_ai_change_log_option_denylist';

    public static function option_name( string $rel ): string {
        return self::PREFIX . hash( 'sha256', $rel );
    }

    public static function get( string $rel ): ?array {
        \wp_cache_delete( self::option_name( $rel ), 'options' );
        \wp_cache_delete( 'notoptions', 'options' );
        $stored = \get_option( self::option_name( $rel ), null );
        if (
            ! is_array( $stored )
            || ! isset( $stored['path'], $stored['existed'], $stored['content'], $stored['time'] )
            || $rel !== $stored['path']
            || ! is_bool( $stored['existed'] )
            || ! is_string( $stored['content'] )
            || ! is_int( $stored['time'] )
            || ( isset( $stored['mode'] ) && ! is_int( $stored['mode'] ) )
        ) {
            return null;
        }
        $content = base64_decode( $stored['content'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- file bytes kept intact in an option.
        if ( false === $content ) {
            return null;
        }
        return array(
            'existed' => $stored['existed'],
            'content' => $content,
            'time'    => $stored['time'],
            'mode'    => $stored['mode'] ?? null,
        );
    }

    public static function save( string $rel, ?string $content, ?int $mode ): bool {
        return self::write(
            $rel,
            array(
                'existed' => null !== $content,
                'content' => (string) $content,
                'time'    => time(),
                'mode'    => $mode,
            )
        );
    }

    public static function put_back( string $rel, ?array $copy ): bool {
        if ( null === $copy ) {
            self::keep_out_of_history();
            \delete_option( self::option_name( $rel ) );
            return null === self::get( $rel );
        }
        return self::write( $rel, $copy );
    }

    private static function write( string $rel, array $copy ): bool {
        self::keep_out_of_history();
        \update_option(
            self::option_name( $rel ),
            array(
                'path'    => $rel,
                'existed' => $copy['existed'],
                'content' => base64_encode( $copy['content'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- file bytes kept intact in an option.
                'time'    => $copy['time'],
                'mode'    => $copy['mode'],
            ),
            false
        );
        return self::get( $rel ) === $copy;
    }

    public static function claim( string $rel, string $named = '' ): ?string {
        global $wpdb;
        $table = self::claims_table();
        $name  = self::claim_name( $rel );
        $mine  = time() . ':' . bin2hex( random_bytes( 8 ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the options API stores a name with an upsert, which lets two calls both win; the table name is wpdb's own.
        $inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $mine ) );
        if ( false === $inserted ) {
            throw new \RuntimeException( sprintf( 'The database did not accept the row that keeps %s to one call at a time, so nothing was written.', '' === $named ? '"' . $rel . '"' : $named ) );
        }
        if ( 1 === (int) $inserted ) {
            return $mine;
        }
        $held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$table} WHERE option_name = %s", $name ) );
        $taken = is_string( $held )
            && time() - (int) $held >= self::CLAIM_SECONDS
            && 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET option_value = %s WHERE option_name = %s AND option_value = %s", $mine, $name, $held ) );
        // phpcs:enable
        return $taken ? $mine : null;
    }

    public static function release( string $rel, string $claim ): void {
        global $wpdb;
        $table = self::claims_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- as in claim().
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE option_name = %s AND option_value = %s", self::claim_name( $rel ), $claim ) );
    }

    public static function claim_name( string $rel ): string {
        $folded = extension_loaded( 'mbstring' ) ? mb_convert_case( $rel, MB_CASE_FOLD, 'UTF-8' ) : strtolower( $rel );
        return self::PREFIX . 'claim_' . hash( 'sha256', $folded );
    }

    private static function claims_table(): string {
        global $wpdb;
        return $wpdb->base_prefix . 'options';
    }

    private static function keep_out_of_history(): void {
        if ( false === \has_filter( self::HISTORY_DENYLIST_FILTER, array( __CLASS__, 'history_denylist' ) ) ) {
            \add_filter( self::HISTORY_DENYLIST_FILTER, array( __CLASS__, 'history_denylist' ) );
        }
    }

    public static function history_denylist( $denylist ): array {
        return array_merge( array_values( (array) $denylist ), array( self::PREFIX ) );
    }

    public static function forget_all(): void {
        global $wpdb;
        self::keep_out_of_history();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the names are hashes, so only the table can list them.
        $names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX ) . '%' ) );
        foreach ( (array) $names as $name ) {
            \delete_option( (string) $name );
        }
        $claims = self::claims_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- claims left by requests that died, on a network in the main site's table.
        $left = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$claims} WHERE option_name LIKE %s", $wpdb->esc_like( self::PREFIX . 'claim_' ) . '%' ) );
        foreach ( (array) $left as $name ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the same table.
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$claims} WHERE option_name = %s", (string) $name ) );
        }
    }
}
