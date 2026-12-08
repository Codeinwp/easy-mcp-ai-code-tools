<?php
namespace Easy_MCP_AI_Code_Tools\Files;

use Easy_MCP_AI\Privileged\Files_Read\Resolver;
use Easy_MCP_AI\Tools\Privileged_Tool;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Target {

    const EXTENSIONS = array( 'php', 'css', 'scss', 'js', 'mjs', 'json', 'html', 'htm', 'twig', 'txt', 'md', 'svg', 'xml', 'yml', 'yaml', 'pot', 'po' );

    const EXECUTABLE = array( 'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'pht', 'cgi', 'pl', 'py', 'sh' );

    const DROP_INS = array(
        'advanced-cache.php',
        'db.php',
        'db-error.php',
        'install.php',
        'maintenance.php',
        'object-cache.php',
        'php-error.php',
        'fatal-error-handler.php',
        'sunrise.php',
        'blog-deleted.php',
        'blog-inactive.php',
        'blog-suspended.php',
    );

    const UPLOAD_SEGMENTS = array( 'uploads', 'blogs.dir' );

    const MU_PLUGINS = 'must-use plugins are never written';

    const OWN_FILES = 'Easy MCP AI and its Code Tools add-on never write their own files';

    private $root;

    private $protected = array();

    private $uploads = array();

    public function __construct( string $content_dir, array $protected = array(), array $uploads = array() ) {
        $root = self::real_dir( $content_dir );
        if ( null === $root ) {
            throw new \RuntimeException( 'The wp-content directory cannot be resolved, so no file can be written.' );
        }
        $this->root = $root;
        foreach ( $protected as $dir => $reason ) {
            $real = self::real_dir( (string) $dir );
            if ( null !== $real ) {
                $this->protected[ strtolower( $real ) ] = $reason;
            }
        }
        foreach ( $uploads as $dir ) {
            $real = self::real_dir( (string) $dir );
            if ( null !== $real ) {
                $this->uploads[] = strtolower( $real );
            }
        }
    }

    public static function for_site(): self {
        $protected = array_fill_keys( self::own_folders(), self::OWN_FILES );
        if ( defined( 'WPMU_PLUGIN_DIR' ) ) {
            $protected[ (string) WPMU_PLUGIN_DIR ] = self::MU_PLUGINS;
        }
        $uploads = array();
        if ( function_exists( 'wp_upload_dir' ) ) {
            $dir     = \wp_upload_dir( null, false );
            $uploads = empty( $dir['basedir'] ) ? array() : Resolver::upload_dirs( (string) $dir['basedir'], function_exists( 'is_multisite' ) && \is_multisite() );
        }
        return new self( (string) WP_CONTENT_DIR, $protected, $uploads );
    }

    public static function own_folders(): array {
        return array(
            dirname( (string) ( new \ReflectionClass( Privileged_Tool::class ) )->getFileName(), 3 ),
            dirname( __DIR__, 3 ),
        );
    }

    public function resolve( string $path ): array {
        $problem = Resolver::input_problem( $path, false );
        if ( null !== $problem || '/' === substr( $path, -1 ) ) {
            throw new \RuntimeException( self::input_refusal( $path, (string) $problem ) );
        }
        $segments = explode( '/', strtolower( $path ) );
        $name     = (string) end( $segments );
        $reason   = self::name_refusal( $segments, $name );
        if ( null !== $reason ) {
            throw self::refused( $path, $reason );
        }

        $slash  = strrpos( $path, '/' );
        $folder = false === $slash ? '' : substr( $path, 0, $slash + 1 );
        $real   = self::real_dir( $this->root . $folder );
        if ( null === $real ) {
            throw self::refused( $path, 'its folder does not exist. This tool creates files, not folders: write into an existing folder' );
        }
        if ( 0 !== strpos( $real, $this->root ) ) {
            throw self::refused( $path, 'it leads outside wp-content' );
        }
        if ( $this->crosses_link( $path ) ) {
            throw self::refused( $path, 'a part of it is a symbolic link, and this tool writes only to real files in real folders' );
        }
        $reason = $this->folder_refusal( strtolower( $real ), $name );
        if ( null !== $reason ) {
            throw self::refused( $path, $reason );
        }

        $abs = $real . substr( $path, strlen( $folder ) );
        clearstatcache( true, $abs );
        $exists = file_exists( $abs );
        if ( $exists && ! is_file( $abs ) ) {
            throw self::refused( $path, 'it is a folder, and only a file can be written, edited, deleted or reverted' );
        }
        if ( $exists ) {
            $stat = @stat( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an open_basedir warning names server paths.
            if ( ! is_array( $stat ) || 1 !== (int) $stat['nlink'] ) {
                throw self::refused( $path, 'the file has a second hard link, so it may be a file from elsewhere on the server' );
            }
        }
        return array(
            'abs'    => $abs,
            'rel'    => substr( $abs, strlen( $this->root ) ),
            'exists' => $exists,
        );
    }

    private static function name_refusal( array $segments, string $name ): ?string {
        if ( 'mu-plugins' === $segments[0] ) {
            return self::MU_PLUGINS;
        }
        if ( 0 === strpos( $name, 'wp-config' ) ) {
            return 'wp-config files are never written';
        }
        if ( 1 === count( $segments ) && in_array( $name, self::DROP_INS, true ) ) {
            return 'it is a drop-in that WordPress loads by name on every request';
        }
        $types = array_slice( explode( '.', $name ), 1 );
        if ( array() === $types || ! in_array( (string) end( $types ), self::EXTENSIONS, true ) ) {
            return 'its file type is not one this tool writes (' . implode( ', ', self::EXTENSIONS ) . ')';
        }
        if ( in_array( $segments[0], self::UPLOAD_SEGMENTS, true ) && self::runs_as_code( $name ) ) {
            return 'a file the server could run as code is never written under uploads';
        }
        return null;
    }

    private function folder_refusal( string $real, string $name ): ?string {
        foreach ( $this->protected as $dir => $reason ) {
            if ( 0 === strpos( $real, $dir ) ) {
                return $reason;
            }
        }
        foreach ( $this->uploads as $dir ) {
            if ( 0 === strpos( $real, $dir ) && self::runs_as_code( $name ) ) {
                return 'a file the server could run as code is never written under uploads';
            }
        }
        return null;
    }

    private static function runs_as_code( string $name ): bool {
        return array() !== array_intersect( array_slice( explode( '.', $name ), 1 ), self::EXECUTABLE );
    }

    private function crosses_link( string $path ): bool {
        $walked = rtrim( $this->root, '/' );
        foreach ( explode( '/', $path ) as $segment ) {
            $walked .= '/' . $segment;
            if ( is_link( $walked ) ) {
                return true;
            }
        }
        return false;
    }

    private static function refused( string $path, string $reason ): \RuntimeException {
        return new \RuntimeException( sprintf( '%1$s cannot be changed: %2$s. Nothing was written.', self::shown( $path ), $reason ) );
    }

    private static function shown( string $path ): string {
        return ( '' !== $path && strlen( $path ) <= 200 && ! preg_match( '/[^\x20-\x7e]/', $path ) ) ? '"' . $path . '"' : 'The path';
    }

    private static function input_refusal( string $path, string $problem ): string {
        $shown = self::shown( $path );
        if ( 'empty' === $problem ) {
            return 'path is required: a file under wp-content, for example "themes/my-child-theme/functions.php".';
        }
        if ( '' === $problem ) {
            return $shown . ' names a folder, and only a file can be written, edited, deleted or reverted. Nothing was written.';
        }
        return $shown . ' is not a path this tool takes. Send a path relative to wp-content with / separators, for example "themes/my-child-theme/functions.php": no leading /, no "..", no ":" or "\\", and no name that starts with a dot (.htaccess, .user.ini) or ends with a dot or a space. Nothing was written.';
    }

    private static function real_dir( string $dir ): ?string {
        $real = Resolver::real( $dir );
        return null !== $real && is_dir( $real ) ? rtrim( $real, '/' ) . '/' : null;
    }
}
