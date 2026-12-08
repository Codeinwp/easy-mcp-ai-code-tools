<?php
namespace Easy_MCP_AI_Code_Tools\Php;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Engine {

    const VENDOR_NAMESPACE = 'Easy_MCP_AI_Code_Tools\\Vendor\\';

    const MISSING = 'The PHP runner\'s libraries are not installed (code-tools/vendor is missing), so nothing was run. Install the add-on from its release ZIP, or run `composer install` in the code-tools folder of a clone.';

    const OUTPUT_BYTES = 32768;

    const PSY_EXCEPTIONS = 'Psy\\Exception\\';

    const EXIT_DEFAULT = 'Goodbye';

    const EVAL_FILE = "eval()'d code";

    const LEVELS = array(
        E_WARNING         => 'Warning',
        E_USER_WARNING    => 'Warning',
        E_CORE_WARNING    => 'Warning',
        E_COMPILE_WARNING => 'Warning',
        E_NOTICE          => 'Notice',
        E_USER_NOTICE     => 'Notice',
        E_DEPRECATED      => 'Deprecated',
        E_USER_DEPRECATED => 'Deprecated',
    );

    private $autoloader;

    public function __construct( ?string $autoloader = null ) {
        $this->autoloader = null === $autoloader ? dirname( __DIR__, 2 ) . '/vendor/autoload.php' : $autoloader;
    }

    public function run( string $code ): array {
        $vendor  = $this->load();
        $signals = self::signals();
        try {
            return self::run_in_shell( $vendor, $code );
        } finally {
            self::restore_signals( $signals );
        }
    }

    private static function run_in_shell( string $vendor, string $code ): array {
        $reported = new \ArrayObject();
        try {
            $shell = self::shell( $vendor, $reported );
        } catch ( \Throwable $e ) {
            throw new \RuntimeException( sprintf( 'The PHP runner could not start (%s), so nothing was run.', $e->getMessage() ) );
        }

        $started = microtime( true );
        $ended   = 'returned';
        $value   = null;
        $stopped = null;
        $marker   = static function (): bool {
            return false;
        };
        $buffered = ob_start();
        $level    = ob_get_level();
        set_error_handler( $marker );
        try {
            $value = $shell->execute( $code, true );
        } catch ( \Throwable $e ) {
            if ( is_a( $e, $vendor . self::PSY_EXCEPTIONS . 'BreakException' ) ) {
                $ended   = 'exit';
                $stopped = self::exit_line( $e );
            } else {
                $ended   = 'threw';
                $stopped = self::stopper( $e, $vendor );
            }
        } finally {
            self::restore_error_handler( $marker );
            $stray = self::close_buffers( $buffered, $level );
        }
        $duration = microtime( true ) - $started;

        $scope    = $shell->getScopeVariables( false );
        $problems = array();
        foreach ( $reported as $warning ) {
            $problems[] = self::warning_line( $warning );
        }
        if ( null !== $stopped ) {
            $problems[] = Value_Export::text( $stopped, Value_Export::STRING_BYTES );
        }
        return array(
            'value'       => is_a( $value, $vendor . 'Psy\\CodeCleaner\\NoReturnValue' ) ? null : Value_Export::of( $value ),
            'output'      => Value_Export::text( ( isset( $scope['__out'] ) ? (string) $scope['__out'] : '' ) . $stray, self::OUTPUT_BYTES ),
            'problems'    => $problems,
            'ended'       => $ended,
            'duration_ms' => round( $duration * 1000, 1 ),
            'memory_peak' => memory_get_peak_usage( true ),
        );
    }

    public function installed(): bool {
        return is_readable( $this->autoloader );
    }

    private function load(): string {
        if ( ! $this->installed() ) {
            throw new \RuntimeException( self::MISSING );
        }
        require_once $this->autoloader;
        foreach ( array( self::VENDOR_NAMESPACE, '' ) as $vendor ) {
            if ( class_exists( $vendor . 'Psy\\Shell' ) ) {
                if ( ! defined( 'STDIN' ) ) {
                    define( 'STDIN', fopen( 'php://memory', 'r' ) );
                }
                return $vendor;
            }
        }
        throw new \RuntimeException( self::MISSING );
    }

    private static function shell( string $vendor, \ArrayObject $reported ) {
        $configuration_class = $vendor . 'Psy\\Configuration';
        $readline_class      = $vendor . 'Psy\\Readline\\Transient';
        $output_class        = $vendor . 'Symfony\\Component\\Console\\Output\\NullOutput';
        $shell_class         = $vendor . 'Psy\\Shell';

        $home          = \get_temp_dir() . 'easy-mcp-ai-code-tools-' . substr( md5( ABSPATH . \home_url() ), 0, 12 );
        $configuration = new $configuration_class(
            array(
                'configFile'       => '',
                'trustProject'     => 'never',
                'configDir'        => $home . '/config',
                'dataDir'          => $home . '/data',
                'runtimeDir'       => $home . '/run',
                'updateCheck'      => 'never',
                'usePcntl'         => false,
                'useReadline'      => false,
                'interactiveMode'  => constant( $configuration_class . '::INTERACTIVE_MODE_DISABLED' ),
                'colorMode'        => constant( $configuration_class . '::COLOR_MODE_DISABLED' ),
                'exceptionDetails' => static function ( \Throwable $e ) use ( $reported ) {
                    $reported->append( $e );
                    return null;
                },
            )
        );
        $configuration->setReadline( new $readline_class() );

        $output = new $output_class();
        $shell  = new $shell_class( $configuration );
        $shell->setOutput( $output );
        $shell->boot( null, $output );
        return $shell;
    }

    private static function warning_line( \Throwable $warning ): string {
        $level   = $warning instanceof \ErrorException ? $warning->getSeverity() : 0;
        $message = method_exists( $warning, 'getRawMessage' ) ? (string) $warning->getRawMessage() : $warning->getMessage();
        return Value_Export::text( ( self::LEVELS[ $level ] ?? 'Error' ) . ': ' . $message . self::where( $warning ), Value_Export::STRING_BYTES );
    }

    private static function stopper( \Throwable $e, string $vendor ): string {
        $class = get_class( $e );
        if ( 'InvalidArgumentException' === $class && ( new \ReflectionClass( $vendor . 'Psy\\Shell' ) )->getFileName() === $e->getFile() ) {
            return 'Parse error: ' . $e->getMessage() . ': the code stops inside a statement, a bracket or a string. Nothing was run.';
        }
        if ( $e instanceof \Easy_MCP_AI\MCP\Detailed_Tool_Error ) {
            return rtrim( $class . ': ' . $e->getMessage() . ' ' . $e->get_details() );
        }
        if ( 0 !== strpos( $class, $vendor . self::PSY_EXCEPTIONS ) || ! method_exists( $e, 'getRawMessage' ) ) {
            return $class . ': ' . $e->getMessage() . self::where( $e );
        }
        $kind = substr( $class, strlen( $vendor . self::PSY_EXCEPTIONS ) );
        if ( 'ParseErrorException' === $kind ) {
            return 'Parse error: ' . preg_replace( '/^PHP Parse error: /', '', $e->getMessage() ) . '. Nothing was run.';
        }
        if ( 'FatalErrorException' === $kind ) {
            return 'Fatal error: ' . $e->getRawMessage() . '. Nothing was run.';
        }
        return ( 'ErrorException' === $kind ? 'Error' : $kind ) . ': ' . $e->getRawMessage() . self::where( $e );
    }

    private static function where( \Throwable $e ): string {
        $file = $e->getFile();
        return '' === $file || false !== strpos( $file, self::EVAL_FILE ) ? '' : sprintf( ' in %1$s on line %2$d', $file, $e->getLine() );
    }

    private static function exit_line( \Throwable $exit ): string {
        $message = method_exists( $exit, 'getRawMessage' ) ? (string) $exit->getRawMessage() : '';
        if ( '' !== $message && self::EXIT_DEFAULT !== $message ) {
            return 'The code called exit with this message: ' . $message;
        }
        return 0 === $exit->getCode() ? 'The code called exit.' : sprintf( 'The code called exit with status %d.', $exit->getCode() );
    }

    private static function restore_error_handler( \Closure $marker ): void {
        for ( $i = 0; $i < 50; $i++ ) {
            $top = set_error_handler( null );
            restore_error_handler();
            restore_error_handler();
            if ( $top === $marker ) {
                return;
            }
        }
    }

    private static function signals(): ?array {
        if ( ! function_exists( 'pcntl_signal_get_handler' ) || ! function_exists( 'pcntl_async_signals' ) || ! function_exists( 'pcntl_signal' ) ) {
            return null;
        }
        return array(
            'async'     => pcntl_async_signals(),
            'interrupt' => pcntl_signal_get_handler( SIGINT ),
        );
    }

    private static function restore_signals( ?array $before ): void {
        if ( null === $before ) {
            return;
        }
        pcntl_signal( SIGINT, $before['interrupt'] );
        pcntl_async_signals( $before['async'] );
    }

    private static function close_buffers( bool $buffered, int $level ): string {
        while ( ob_get_level() > $level && ob_end_flush() ) {
            continue;
        }
        if ( ! $buffered || ob_get_level() !== $level ) {
            return '';
        }
        return (string) ob_get_clean();
    }
}
