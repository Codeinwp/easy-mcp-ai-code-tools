<?php
namespace Easy_MCP_AI_Code_Tools\Files;

use Easy_MCP_AI\Ascii;
use Easy_MCP_AI\Privileged\File_Folders;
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

    const NO_FOLDERS = 'This version of Easy MCP AI lists no folders outside wp-content, so `folder` cannot be used: update Easy MCP AI. Nothing was written.';

    private $root;

    private $protected = array();

    private $uploads = array();

    private $folders;

    public function __construct( string $content_dir, array $protected = array(), array $uploads = array(), ?File_Folders $folders = null ) {
        $root = self::real_dir( $content_dir );
        if ( null === $root ) {
            throw new \RuntimeException( 'The wp-content directory cannot be resolved, so no file can be written.' );
        }
        $this->root    = $root;
        $this->folders = $folders;
        foreach ( $protected as $dir => $reason ) {
            $future = self::future_dir( (string) $dir );
            if ( null !== $future ) {
                $this->protected[ strtolower( $future ) ] = $reason;
            }
        }
        foreach ( $uploads as $dir ) {
            $future = self::future_dir( (string) $dir );
            if ( null !== $future ) {
                $this->uploads[] = strtolower( $future );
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
            $dir       = \wp_upload_dir( null, false );
            $multisite = function_exists( 'is_multisite' ) && \is_multisite();
            $uploads   = empty( $dir['basedir'] ) ? array() : self::upload_dirs( (string) $dir['basedir'], $multisite, $multisite && ! defined( 'MULTISITE' ) && ! \get_site_option( 'ms_files_rewriting' ) );
        }
        return new self( (string) WP_CONTENT_DIR, $protected, $uploads, class_exists( File_Folders::class ) ? File_Folders::for_site() : null );
    }

    public static function upload_dirs( string $basedir, bool $multisite, bool $numbered ): array {
        $dirs = Resolver::upload_dirs( $basedir, $multisite );
        if ( $numbered ) {
            $dirs[] = (string) preg_replace( '#/\d+/?\z#', '', $basedir );
        }
        return array_values( array_unique( $dirs ) );
    }

    public static function own_folders(): array {
        return array(
            dirname( (string) ( new \ReflectionClass( Privileged_Tool::class ) )->getFileName(), 3 ),
            dirname( __DIR__, 3 ),
        );
    }

    public function resolve( string $path, bool $may_create = false, string $folder = '' ): array {
        $root    = $this->root_of( $folder );
        $problem = Resolver::input_problem( $path, false );
        if ( null !== $problem || '/' === substr( $path, -1 ) ) {
            throw self::input_refusal( $path, (string) $problem, $folder );
        }
        $segments = explode( '/', Ascii::lower( $path ) );
        $name     = (string) end( $segments );
        $reason   = '' === $folder ? self::name_refusal( $segments, $name ) : self::listed_name_refusal( $name );
        if ( null !== $reason ) {
            throw self::refused( $path, $reason, $folder );
        }

        $slash   = strrpos( $path, '/' );
        $parent  = false === $slash ? '' : substr( $path, 0, $slash + 1 );
        $missing = array();
        $real    = self::real_dir( $root . $parent );
        for ( $above = explode( '/', rtrim( $parent, '/' ) ); null === $real && array() !== $above; ) {
            array_unshift( $missing, (string) array_pop( $above ) );
            $real = self::real_dir( $root . implode( '/', $above ) );
        }
        if ( null === $real || 0 !== strpos( $real, $root ) ) {
            throw self::refused( $path, '' === $folder ? 'it leads outside wp-content' : 'it leads outside the listed folder', $folder );
        }
        if ( self::crosses_link( $root, $path ) ) {
            throw self::refused( $path, 'a part of it is a symbolic link, and this tool writes only to real files in real folders', $folder );
        }
        if ( array() !== $missing && file_exists( $real . $missing[0] ) ) {
            throw self::refused( $path, 'a part of it is a file, where the path needs a folder', $folder );
        }
        $make = array();
        foreach ( $missing as $segment ) {
            $make[] = ( array() === $make ? $real : end( $make ) . '/' ) . $segment;
        }
        $real   = array() === $make ? $real : end( $make ) . '/';
        $reason = $this->folder_refusal( strtolower( $real ), $name );
        if ( null === $reason && '' !== $folder && null !== $this->folders && $this->folders->in_wordpress( $real ) ) {
            $reason = 'a listed folder does not reach WordPress\'s own folders. For a file under wp-content, leave `folder` out';
        }
        if ( null !== $reason ) {
            throw self::refused( $path, $reason, $folder );
        }
        if ( array() !== $make && '' !== $folder ) {
            throw self::refused( $path, 'its folder does not exist, and no folder is created in a listed folder', $folder );
        }
        if ( array() !== $make && ! $may_create ) {
            throw self::refused( $path, 'its folder does not exist. Only action write creates folders', $folder );
        }

        $abs = $real . substr( $path, strlen( $parent ) );
        clearstatcache( true, $abs );
        $exists = file_exists( $abs );
        if ( $exists && ! is_file( $abs ) ) {
            throw self::refused( $path, 'it is a folder, and only a file can be written, edited, deleted or reverted', $folder );
        }
        if ( $exists ) {
            $stat = @stat( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an open_basedir warning names server paths.
            if ( ! is_array( $stat ) || 1 !== (int) $stat['nlink'] ) {
                throw self::refused( $path, 'the file has a second hard link, so it may be a file from elsewhere on the server', $folder );
            }
        }
        $rel = substr( $abs, strlen( $root ) );
        return array(
            'abs'    => $abs,
            'rel'    => $rel,
            'exists' => $exists,
            'make'   => $make,
            'folder' => $folder,
            'key'    => '' === $folder ? $rel : $abs,
        );
    }

    private function root_of( string $folder ): string {
        if ( '' === $folder ) {
            return $this->root;
        }
        if ( null === $this->folders ) {
            throw new \RuntimeException( self::NO_FOLDERS );
        }
        $dir = $this->folders->dir( $folder );
        if ( null === $dir ) {
            throw new \RuntimeException( $this->folders->not_listed( $folder ) );
        }
        return $dir;
    }

    private static function listed_name_refusal( string $name ): ?string {
        if ( 0 === strpos( $name, 'wp-config' ) ) {
            return 'wp-config files are never written';
        }
        if ( 'auth.json' === $name ) {
            return 'auth.json holds credentials and is never written in a listed folder';
        }
        $types = array_slice( explode( '.', $name ), 1 );
        if ( array() === $types || ! in_array( (string) end( $types ), File_Folders::EXTENSIONS, true ) ) {
            return 'only static files are written there (' . implode( ', ', File_Folders::EXTENSIONS ) . ')';
        }
        if ( self::runs_as_code( $name ) ) {
            return 'a file the server could run as code is never written in a listed folder';
        }
        return null;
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

    private static function crosses_link( string $root, string $path ): bool {
        $walked = rtrim( $root, '/' );
        foreach ( explode( '/', $path ) as $segment ) {
            $walked .= '/' . $segment;
            if ( is_link( $walked ) ) {
                return true;
            }
        }
        return false;
    }

    private static function refused( string $path, string $reason, string $folder ): \RuntimeException {
        if ( '' !== $folder ) {
            return new \RuntimeException( sprintf( 'Nothing was written in the listed folder "%1$s" for the path sent: %2$s.%3$s', $folder, $reason, self::echo_of( $path, 'Sent' ) ) );
        }
        return new \RuntimeException( sprintf( '%1$s cannot be changed: %2$s. Nothing was written.', self::shown( $path ), $reason ) );
    }

    private static function echoed( string $path ): bool {
        return '' !== $path && strlen( $path ) <= 200 && ! preg_match( '/[^\x20-\x7e]/', $path );
    }

    public static function echo_of( string $path, string $label ): string {
        return self::echoed( $path ) ? ' ' . $label . ': "' . $path . '".' : '';
    }

    private static function shown( string $path ): string {
        return self::echoed( $path ) ? '"' . $path . '"' : 'The path';
    }

    private static function input_refusal( string $path, string $problem, string $folder ): \RuntimeException {
        $listed  = '' !== $folder;
        $example = $listed ? '"about/index.html"' : '"themes/my-child-theme/functions.php"';
        if ( 'empty' === $problem ) {
            return new \RuntimeException( sprintf( 'path is required: a file under %1$s, for example %2$s.', $listed ? 'the listed folder "' . $folder . '"' : 'wp-content', $example ) );
        }
        $is = '' === $problem
            ? 'names a folder, and only a file can be written, edited, deleted or reverted'
            : sprintf( 'is not a path this tool takes. Send a path relative to %1$s with / separators, for example %2$s: no leading /, no "..", no ":" or "\\", and no name that starts with a dot (.htaccess, .user.ini) or ends with a dot or a space', $listed ? 'that folder' : 'wp-content', $example );
        return $listed
            ? self::refused( $path, 'it ' . $is, $folder )
            : new \RuntimeException( self::shown( $path ) . ' ' . $is . '. Nothing was written.' );
    }

    private static function future_dir( string $dir ): ?string {
        $dir  = rtrim( str_replace( '\\', '/', $dir ), '/' );
        $rest = '';
        while ( '' !== $dir ) {
            $real = self::real_dir( $dir );
            if ( null !== $real ) {
                return $real . $rest;
            }
            $slash = (int) strrpos( $dir, '/' );
            $rest  = substr( $dir, $slash + 1 ) . '/' . $rest;
            $dir   = substr( $dir, 0, $slash );
        }
        return null;
    }

    private static function real_dir( string $dir ): ?string {
        $real = Resolver::real( $dir );
        return null !== $real && is_dir( $real ) ? rtrim( $real, '/' ) . '/' : null;
    }
}
