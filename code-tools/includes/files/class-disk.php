<?php
namespace Easy_MCP_AI_Code_Tools\Files;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Disk {

    public static function read( string $abs ): ?string {
        $content = @file_get_contents( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file; the warning names server paths.
        return false === $content ? null : $content;
    }

    public static function mode( string $abs ): ?int {
        clearstatcache( true, $abs );
        $mode = is_file( $abs ) ? @fileperms( $abs ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the warning names server paths.
        return false === $mode ? null : $mode & 0777;
    }

    public static function put( string $abs, string $content, ?int $mode ): void {
        $temporary = dirname( $abs ) . '/.code-tools-' . bin2hex( random_bytes( 8 ) ) . '.tmp';
        // phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- plain file calls on purpose (WP_Filesystem may be FTP); warnings name server paths.
        $handle = @fopen( $temporary, 'xb' );
        if ( false === $handle ) {
            throw new \RuntimeException( 'The folder cannot be written by the web server, so nothing was changed. Check the folder\'s permissions.' );
        }
        $written = @fwrite( $handle, $content );
        @fclose( $handle );
        clearstatcache( true, $temporary );
        $existing = is_file( $abs ) ? @fileperms( $abs ) : false;
        $mode     = false !== $existing ? $existing & 0777 : $mode;
        $saved    = strlen( $content ) === $written && strlen( $content ) === @filesize( $temporary );
        if ( $saved && null !== $mode && ( @fileperms( $temporary ) & 0777 ) !== $mode && ! @chmod( $temporary, $mode ) ) {
            @unlink( $temporary );
            throw new \RuntimeException( 'The file could not be given the permissions it had, so nothing was changed.' );
        }
        if ( ! $saved || ! @rename( $temporary, $abs ) ) {
            @unlink( $temporary );
            throw new \RuntimeException( 'The file could not be saved whole (the disk may be full), so nothing was changed.' );
        }
        // phpcs:enable
        self::forget( $abs );
    }

    public static function make_dir( string $abs ): void {
        // phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions -- plain file calls on purpose (WP_Filesystem may be FTP); warnings name server paths.
        clearstatcache( true, dirname( $abs ) );
        $parent = @fileperms( dirname( $abs ) );
        if ( ! @mkdir( $abs ) ) {
            throw new \RuntimeException( 'A folder the path needs could not be created by the web server, so nothing was changed. Check the permissions of the folder it goes in.' );
        }
        clearstatcache( true, $abs );
        if ( false !== $parent && ( @fileperms( $abs ) & 0777 ) !== ( $parent & 0777 ) ) {
            @chmod( $abs, $parent & 0777 );
        }
        // phpcs:enable
    }

    public static function remove_dir( string $abs ): void {
        @rmdir( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the warning names server paths.
        clearstatcache( true, $abs );
    }

    public static function remove( string $abs ): void {
        @unlink( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- the warning names server paths.
        self::forget( $abs );
        if ( file_exists( $abs ) ) {
            throw new \RuntimeException( 'The file could not be deleted by the web server, so nothing was changed. Check the folder\'s permissions.' );
        }
    }

    private static function forget( string $abs ): void {
        clearstatcache( true, $abs );
        if ( function_exists( 'opcache_invalidate' ) ) {
            @opcache_invalidate( $abs, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- warns where opcache.restrict_api shuts the caller out.
        }
    }
}
