<?php
namespace Easy_MCP_AI_Code_Tools\Files;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Config_File {

    const NAME = 'wp-config.php';

    const MAX_BYTES = 1048576;

    private $wordpress;

    public function __construct( string $wordpress ) {
        $this->wordpress = rtrim( $wordpress, '/\\' ) . '/';
    }

    public function locate(): ?string {
        clearstatcache();
        if ( file_exists( $this->wordpress . self::NAME ) ) {
            return $this->wordpress . self::NAME;
        }
        $above = dirname( $this->wordpress ) . '/';
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- as core asks: an open_basedir warning names server paths.
        if ( @file_exists( $above . self::NAME ) && ! @file_exists( $above . 'wp-settings.php' ) ) {
            return $above . self::NAME;
        }
        return null;
    }

    public function problem( string $abs ): ?string {
        if ( is_link( $abs ) ) {
            return 'it is a symbolic link, which a deployment manages. Change the file the link points to';
        }
        $stat = @stat( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an open_basedir warning names server paths.
        if ( ! is_array( $stat ) ) {
            return 'the server would not say how many paths lead to it, so this tool cannot tell that replacing it is safe';
        }
        if ( 1 !== (int) $stat['nlink'] ) {
            return 'it has a second hard link, so another path on the server is the same file';
        }
        if ( ! is_writable( $abs ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- a plain file check: WP_Filesystem may be FTP.
            return 'the web server may not write it (the file is read-only). Change its permissions, or edit it on the server';
        }
        if ( ! is_writable( dirname( $abs ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- as above.
            return 'the web server may not write its folder, and this tool replaces the file whole so that a reader never sees half of it. Edit it on the server';
        }
        return null;
    }

    public function content( string $abs ): string {
        $size = @filesize( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the warning names server paths.
        if ( false !== $size && $size > self::MAX_BYTES ) {
            throw new \RuntimeException( sprintf( 'wp-config.php is %s bytes, and this tool changes files of at most 1 MB (1,048,576 bytes). Nothing was changed.', number_format( $size ) ) );
        }
        $content = Disk::read( $abs );
        if ( null === $content ) {
            throw new \RuntimeException( 'wp-config.php cannot be read by the web server, so nothing was changed. Check the file\'s permissions.' );
        }
        return $content;
    }

    public function keeps_old_copy( string $abs ): bool {
        return function_exists( 'opcache_invalidate' )
            && true === filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN )
            && ! @opcache_invalidate( $abs, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- warns where opcache.restrict_api shuts the caller out.
    }
}
