<?php
namespace Easy_MCP_AI_Code_Tools\Php;

use Easy_MCP_AI_Code_Tools\Yoast_Permalink_Cleanup;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Hook_Job {

    const TTL = 60;

    const JOB_ARG   = 'easy_mcp_ai_code_job';
    const TOKEN_ARG = 'easy_mcp_ai_code_token';

    const ID_PATTERN    = '/\A[a-f0-9]{32}\z/';
    const TOKEN_PATTERN = '/\A[a-f0-9]{64}\z/';

    const FATAL_TYPES = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

    const JOB_TRANSIENT    = 'easy_mcp_ai_code_job_';
    const RESULT_TRANSIENT = 'easy_mcp_ai_code_job_result_';

    private $id;

    private $job;

    private $started = false;

    private $answered = false;

    private $previous_user = null;

    private $wpcode_cache_armed = false;

    private function __construct( string $id, array $job ) {
        $this->id  = $id;
        $this->job = $job;
    }

    public static function create( string $code, string $hook, int $user_id ): array {
        $id    = bin2hex( random_bytes( 16 ) );
        $token = bin2hex( random_bytes( 32 ) );
        \set_transient(
            self::JOB_TRANSIENT . $id,
            array(
                'code'       => $code,
                'hook'       => $hook,
                'user'       => $user_id,
                'token_hash' => hash( 'sha256', $token ),
            ),
            self::TTL
        );
        return array(
            'id'    => $id,
            'token' => $token,
        );
    }

    public static function attach_from_request(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- the token is the proof, compared below.
        $id    = isset( $_GET[ self::JOB_ARG ] ) ? $_GET[ self::JOB_ARG ] : null;
        $token = isset( $_GET[ self::TOKEN_ARG ] ) ? $_GET[ self::TOKEN_ARG ] : null;
        // phpcs:enable
        if ( ! is_string( $id ) || ! is_string( $token ) || 1 !== preg_match( self::ID_PATTERN, $id ) || 1 !== preg_match( self::TOKEN_PATTERN, $token ) ) {
            return;
        }
        $job = \get_transient( self::JOB_TRANSIENT . $id );
        if ( ! self::is_job( $job ) || ! hash_equals( $job['token_hash'], hash( 'sha256', $token ) ) ) {
            return;
        }
        if ( ! \delete_transient( self::JOB_TRANSIENT . $id ) ) {
            return;
        }

        $run = new self( $id, $job );
        if ( self::has_fired( $job['hook'] ) ) {
            $run->answer( array( 'state' => 'already_fired' ) );
            return;
        }
        \add_filter( 'redirect_canonical', '__return_false', PHP_INT_MAX );
        Yoast_Permalink_Cleanup::keep_this_url();
        \add_action( $job['hook'], array( $run, 'run' ), PHP_INT_MIN );
        \add_action( 'shutdown', array( $run, 'restore_user' ), PHP_INT_MIN, 0 );
        \add_action( 'shutdown', array( $run, 'answer_unfinished' ), PHP_INT_MAX, 0 );
        \add_action( 'shutdown', array( $run, 'release_wpcode_cache' ), PHP_INT_MAX, 0 );
    }

    public static function has_fired( string $hook ): bool {
        return \did_action( $hook ) > 0 || ( function_exists( 'did_filter' ) && \did_filter( $hook ) > 0 );
    }

    public function restore_user(): void {
        if ( null === $this->previous_user ) {
            return;
        }
        $previous            = $this->previous_user;
        $this->previous_user = null;
        \wp_set_current_user( $previous );
    }

    public function run( $value = null ) {
        if ( $this->started ) {
            return $value;
        }
        $this->started = true;
        $this->answer( $this->execute() );
        return $value;
    }

    public function answer_unfinished(): void {
        if ( $this->answered ) {
            return;
        }
        if ( ! $this->started ) {
            $this->answer( array( 'state' => 'never_fired' ) );
            return;
        }
        $error = error_get_last();
        $this->answer(
            array(
                'state'  => 'ended_request',
                'reason' => is_array( $error ) && ( $error['type'] & self::FATAL_TYPES ) ? Value_Export::text( (string) $error['message'], 500 ) : '',
            )
        );
    }

    public static function collect( string $id ): array {
        $stored  = self::fresh( self::RESULT_TRANSIENT . $id );
        $pending = false !== self::fresh( self::JOB_TRANSIENT . $id );
        \delete_transient( self::RESULT_TRANSIENT . $id );
        \delete_transient( self::JOB_TRANSIENT . $id );

        $state = is_array( $stored ) && isset( $stored['state'] ) ? $stored['state'] : null;
        if ( 'ran' === $state && isset( $stored['result'] ) && is_array( $stored['result'] ) ) {
            return array(
                'state'  => 'ran',
                'result' => $stored['result'],
            );
        }
        if ( in_array( $state, array( 'already_fired', 'never_fired' ), true ) ) {
            return array( 'state' => $state );
        }
        if ( in_array( $state, array( 'ended_request', 'refused' ), true ) ) {
            return array(
                'state'  => $state,
                'reason' => isset( $stored['reason'] ) && is_string( $stored['reason'] ) ? $stored['reason'] : '',
            );
        }
        return array( 'state' => $pending ? 'not_picked_up' : 'lost' );
    }

    public static function forget_all(): void {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the names end in random ids, so only the table can list them.
        $names = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $wpdb->esc_like( '_transient_' . self::JOB_TRANSIENT ) . '%',
                $wpdb->esc_like( '_transient_timeout_' . self::JOB_TRANSIENT ) . '%'
            )
        );
        foreach ( (array) $names as $name ) {
            \delete_option( (string) $name );
        }
    }

    private function execute(): array {
        if ( ! function_exists( 'wp_set_current_user' ) ) {
            return array(
                'state'  => 'refused',
                'reason' => sprintf( 'WordPress has not loaded its user functions when `%s` fires, so the code could not run as you there and nothing was run. Use `plugins_loaded` or a later hook.', $this->job['hook'] ),
            );
        }
        if ( false === \get_userdata( $this->job['user'] ) ) {
            return array(
                'state'  => 'refused',
                'reason' => 'The user this call ran as no longer exists, so nothing was run.',
            );
        }
        $this->previous_user = \get_current_user_id();
        if ( function_exists( 'wpcode_get_snippet' ) && class_exists( \Easy_MCP_AI\Compat\Wpcode_Cache::class ) ) {
            \Easy_MCP_AI\Compat\Wpcode_Cache::arm();
            $this->wpcode_cache_armed = true;
        }
        try {
            \wp_set_current_user( $this->job['user'] );
            return array(
                'state'  => 'ran',
                'result' => ( new Engine() )->run( $this->job['code'] ),
            );
        } catch ( \RuntimeException $e ) {
            return array(
                'state'  => 'refused',
                'reason' => $e->getMessage(),
            );
        } finally {
            $this->restore_user();
            $this->release_wpcode_cache();
        }
    }

    public function release_wpcode_cache(): void {
        if ( ! $this->wpcode_cache_armed ) {
            return;
        }
        \Easy_MCP_AI\Compat\Wpcode_Cache::release();
        $this->wpcode_cache_armed = false;
    }

    private function answer( array $answer ): void {
        $this->answered = true;
        \set_transient( self::RESULT_TRANSIENT . $this->id, $answer, self::TTL );
    }

    public static function fresh( string $name ) {
        if ( \wp_using_ext_object_cache() ) {
            return \wp_cache_get( $name, 'transient', true );
        }
        foreach ( array( '_transient_' . $name, '_transient_timeout_' . $name, 'notoptions', 'alloptions' ) as $key ) {
            \wp_cache_delete( $key, 'options' );
        }
        return \get_transient( $name );
    }

    private static function is_job( $job ): bool {
        return is_array( $job )
            && isset( $job['code'], $job['hook'], $job['user'], $job['token_hash'] )
            && is_string( $job['code'] )
            && is_string( $job['hook'] ) && '' !== $job['hook']
            && is_int( $job['user'] ) && $job['user'] > 0
            && is_string( $job['token_hash'] );
    }
}
