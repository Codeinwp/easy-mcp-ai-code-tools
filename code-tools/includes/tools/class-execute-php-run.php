<?php
namespace Easy_MCP_AI_Code_Tools\Tools;

use Easy_MCP_AI\Tools\Privileged_Tool;
use Easy_MCP_AI_Code_Tools\Php\Engine;
use Easy_MCP_AI_Code_Tools\Php\Hook_Job;
use Easy_MCP_AI_Code_Tools\Preview;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Execute_Php_Run extends Privileged_Tool {

    const HOOK_PATTERN = '/\A[^\s\p{Cc}]{1,200}\z/u';

    const REQUEST_TIMEOUT = 20;

    const SECOND_REQUEST_NOTE = 'The code ran in a second request to this site, outside this tool call, so change history did not record what it changed. The audit log holds this call and its code.';

    private $engine;

    public function __construct( ?Engine $engine = null ) {
        $this->engine = $engine;
    }

    public function get_name() {
        return 'wp_privileged_execute_php_run';
    }

    public function get_privileged_group() {
        return 'execute_php';
    }

    public function get_description() {
        return 'Run PHP inside WordPress as the connected user, like `wp eval`: "set the site icon", "change this Elementor widget and regenerate its CSS", "what does get_option( \'x\' ) hold". Send `code` without an opening <?php tag. '
            . 'Returns `value` (the last expression\'s value; no `return` needed), `output` (what the code printed), `problems` (warnings, notices and deprecations the code went on after, then the error or exception that stopped it, with its class and message) and `ended`: "returned", "threw" (an uncaught exception or error, or code that does not parse: read `problems`, fix the code, call again) or "exit" (the code called exit or die). '
            . 'Arrays and objects come back 4 levels deep and 50 entries each, an object as its class and public properties. A function or class that already exists cannot be declared again: nothing runs. Nothing is kept between calls: no variable, function or class. '
            . '`hook` runs the code at a WordPress hook: now when the hook has already fired in this request, otherwise in a second request to `url`, which reaches front-end hooks (wp, template_redirect, wp_footer) and admin_init through admin-ajax.php?action=none, but not a real wp-admin screen. `ran_at` says where it ran. '
            . 'The code can do anything PHP can do on this server: read and write files, change the database, call any function, send requests. Nothing in it is checked or blocked, and what it changed stays changed when a later line fails. A wp_send_json(), or a wp_die() that would end the request, is stopped and reported in `problems` like an exception, except in a second request, which it ends: the call is then an error, as it is after a fatal error.';
    }

    public function get_input_schema() {
        return array(
            'type'       => 'object',
            'properties' => array(
                'code' => array(
                    'type'        => 'string',
                    'description' => 'PHP to run, without an opening <?php tag. End with the expression whose value you want, e.g. "$post = get_post( 12 ); $post->post_title".',
                ),
                'hook' => array(
                    'type'        => 'string',
                    'description' => 'A WordPress hook to run the code at. One that has already fired in this request (plugins_loaded, init, wp_loaded, rest_api_init) runs the code now. Any other (wp, template_redirect, wp_head, wp_footer, admin_init) runs it in a second request to `url`, before every other callback on that hook; change history does not record what the code changes there. Omit to run the code now.',
                ),
                'url'  => array(
                    'type'        => 'string',
                    'description' => 'Only with a `hook` that has not fired yet: the page of this site the second request loads, as a full URL on the site\'s own address. Default the front page. For admin_init send the site\'s /wp-admin/admin-ajax.php?action=none: a wp-admin screen sends the request, which is not logged in, to the login page, and admin-ajax.php without an action stops before admin_init.',
                ),
            ),
            'required'   => array( 'code' ),
        );
    }

    public function get_annotations() {
        return array(
            'title'           => $this->get_title(),
            'readOnlyHint'    => false,
            'destructiveHint' => true,
            'openWorldHint'   => true,
        );
    }

    public function get_argument_targets( array $arguments ): array {
        return array(
            'code' => 'own',
            'hook' => 'own',
            'url'  => 'own',
        );
    }

    public function get_definition() {
        $definition = parent::get_definition();
        $definition['_meta'][ self::META_KEY ]['outside_change_history'] = 'Code that `hook` runs in a second request.';
        return $definition;
    }

    public function approval_refusal( array $arguments ): ?string {
        try {
            self::read( $arguments );
        } catch ( \InvalidArgumentException $e ) {
            return $e->getMessage();
        }
        return null;
    }

    public function approval_details( array $arguments ): array {
        try {
            $call = self::read( $arguments );
        } catch ( \InvalidArgumentException $e ) {
            return array();
        }
        return array(
            array(
                'label' => 'PHP code',
                'after' => $call['code'],
            ),
        );
    }

    protected function describe_payload( array $arguments ) {
        try {
            $call = self::read( $arguments );
        } catch ( \InvalidArgumentException $e ) {
            return 'Invalid arguments: ' . $e->getMessage();
        }
        if ( $call['second_request'] ) {
            $where = sprintf( 'Run this PHP at the hook `%1$s`, in a second request to %2$s (the hook has not fired in this one). Change history does not record what it changes there.', $call['hook'], $call['url'] );
        } elseif ( null !== $call['hook'] ) {
            $where = sprintf( 'Run this PHP now: the hook `%s` has already fired.', $call['hook'] );
        } else {
            $where = 'Run this PHP now.';
        }
        return $where . ' The code (' . Preview::measure( $call['code'] ) . ') is shown in full below.';
    }

    protected function run( array $arguments ) {
        $call = self::read( $arguments );
        if ( $call['second_request'] ) {
            return $this->run_in_second_request( $call );
        }
        return self::result( $this->engine()->run( $call['code'] ), null === $call['hook'] ? 'now' : $call['hook'] );
    }

    private static function read( array $arguments ): array {
        $code = isset( $arguments['code'] ) && is_string( $arguments['code'] ) ? self::without_php_tags( $arguments['code'] ) : '';
        if ( '' === trim( $code ) ) {
            throw new \InvalidArgumentException( '`code` is required: the PHP to run, as text. Nothing was run.' );
        }
        $hook = isset( $arguments['hook'] ) && '' !== $arguments['hook'] ? $arguments['hook'] : null;
        if ( null !== $hook && ( ! is_string( $hook ) || 1 !== preg_match( self::HOOK_PATTERN, $hook ) ) ) {
            throw new \InvalidArgumentException( '`hook` must be the name of a WordPress hook, such as "init": at most 200 characters, with no spaces. Nothing was run.' );
        }
        $url    = isset( $arguments['url'] ) && '' !== $arguments['url'] ? $arguments['url'] : null;
        $second = null !== $hook && ! Hook_Job::has_fired( $hook );
        if ( null !== $url && ! $second ) {
            throw new \InvalidArgumentException(
                null === $hook
                    ? '`url` goes only with a `hook` that has not fired yet: it is the page a second request loads to reach that hook. Send `hook` as well, or leave `url` out. Nothing was run.'
                    : sprintf( '`url` goes only with a `hook` that has not fired yet, and `%s` has already fired in this request, so the code would run now. Leave `url` out. Nothing was run.', $hook )
            );
        }
        return array(
            'code'           => $code,
            'hook'           => $hook,
            'url'            => $second ? self::same_site_url( $url ) : null,
            'second_request' => $second,
        );
    }

    private static function without_php_tags( string $code ): string {
        $code = (string) preg_replace( '/\A\s*<\?php(?=\s|\z)/i', '', $code );
        return (string) preg_replace( '/\?>\s*\z/', '', $code );
    }

    private static function same_site_url( $url ): string {
        $home = \home_url( '/' );
        if ( null === $url ) {
            return $home;
        }
        $site  = self::origin( $home );
        $given = is_string( $url ) ? self::origin( trim( $url ) ) : null;
        if ( null === $site || $given !== $site ) {
            throw new \InvalidArgumentException( sprintf( '`url` must be a full URL of a page on this site, starting with %s. Nothing was run.', null === $site ? $home : $site . '/' ) );
        }
        return (string) preg_replace( '/#.*\z/s', '', trim( $url ) );
    }

    private static function origin( string $url ): ?string {
        $parts = \wp_parse_url( $url );
        if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
            return null;
        }
        $scheme = strtolower( $parts['scheme'] );
        if ( 'http' !== $scheme && 'https' !== $scheme ) {
            return null;
        }
        $default = 'https' === $scheme ? 443 : 80;
        $port    = isset( $parts['port'] ) ? (int) $parts['port'] : $default;
        return $scheme . '://' . strtolower( $parts['host'] ) . ( $port === $default ? '' : ':' . $port );
    }

    private function run_in_second_request( array $call ): array {
        if ( ! $this->engine()->installed() ) {
            throw new \RuntimeException( Engine::MISSING );
        }
        $hook     = (string) $call['hook'];
        $url      = (string) $call['url'];
        $job      = Hook_Job::create( $call['code'], $hook, \get_current_user_id() );
        $response = $this->request(
            \add_query_arg(
                array(
                    Hook_Job::JOB_ARG   => $job['id'],
                    Hook_Job::TOKEN_ARG => $job['token'],
                ),
                $url
            )
        );
        $stored   = Hook_Job::collect( $job['id'] );
        $answered = \is_wp_error( $response )
            ? sprintf( 'did not answer (%s)', $response->get_error_message() )
            : sprintf( 'answered HTTP %d', (int) \wp_remote_retrieve_response_code( $response ) );

        switch ( $stored['state'] ) {
            case 'ran':
                return self::result( $stored['result'], $hook ) + array(
                    'second_request' => true,
                    'url'            => $url,
                    'http_status'    => \is_wp_error( $response ) ? null : (int) \wp_remote_retrieve_response_code( $response ),
                    'note'           => self::SECOND_REQUEST_NOTE,
                );
            case 'already_fired':
                throw new \RuntimeException( sprintf( '`%s` has already fired when a plugin loads, so no plugin can run code at it. Use `plugins_loaded` or a later hook. Nothing was run.', $hook ) );
            case 'never_fired':
                throw new \RuntimeException( sprintf( 'The second request to %1$s %2$s and ended before `%3$s` fired, so nothing was run. Send a `url` whose page fires that hook. For admin_init that is wp-admin/admin-ajax.php?action=none under the address of the site: a wp-admin screen sends a request that is not logged in to the login page, and admin-ajax.php without an action stops before admin_init.', $url, $answered, $hook ) );
            case 'ended_request':
                throw new \RuntimeException( sprintf( 'The code started at `%1$s` in a second request to %2$s and ended that request before it finished: %3$s. Anything it changed before that point stays changed, and change history did not record it.', $hook, $url, '' !== $stored['reason'] ? 'PHP stopped with a fatal error (' . rtrim( $stored['reason'], '.' ) . ')' : 'it called exit, die, wp_die() or wp_send_json(), or a function that does' ) );
            case 'refused':
                throw new \RuntimeException( '' !== $stored['reason'] ? $stored['reason'] : sprintf( 'The second request to %s did not run the code and gave no reason.', $url ) );
            case 'not_picked_up':
                throw new \RuntimeException( sprintf( 'The second request to %1$s %2$s, and WordPress did not pick the code up there, so nothing was run. A page cache, a firewall, a login wall in front of the site or a server that cannot reach its own address answers like this.', $url, $answered ) );
        }
        throw new \RuntimeException( sprintf( 'The second request to %1$s %2$s. It picked the code up and stored no result, so the code may have run in part or may still be running. Check what it was meant to change before you run it again.', $url, $answered ) );
    }

    protected function request( string $url ) {
        return \wp_remote_get(
            $url,
            array(
                'timeout'     => self::REQUEST_TIMEOUT,
                'redirection' => 0,
                'sslverify'   => false,
                'headers'     => array( 'Cache-Control' => 'no-cache' ),
            )
        );
    }

    private static function result( array $ran, string $ran_at ): array {
        return array(
            'value'       => $ran['value'] ?? null,
            'output'      => $ran['output'] ?? '',
            'problems'    => $ran['problems'] ?? array(),
            'ended'       => $ran['ended'] ?? '',
            'ran_at'      => $ran_at,
            'duration_ms' => $ran['duration_ms'] ?? 0,
            'memory_peak' => $ran['memory_peak'] ?? 0,
        );
    }

    private function engine(): Engine {
        if ( null === $this->engine ) {
            $this->engine = new Engine();
        }
        return $this->engine;
    }
}
