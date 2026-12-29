<?php
namespace Easy_MCP_AI_Code_Tools\Files;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Health_Check {

    const TIMEOUT = 10;

    const QUERY_ARG = 'easy_mcp_ai_code_tools_check';

    const MARKERS = array(
        '/class="wp-die-message"/'                                             => 'WordPress\'s critical-error page',
        '/There has been a critical error on this website/'                    => 'WordPress\'s critical-error page',
        '/<b>(?:Fatal|Parse) error<\/b>:/'                                      => 'a PHP fatal error',
        '/^(?:PHP )?(?:Fatal|Parse) error: .+ in .+(?::\d+| on line \d+)$/m' => 'a PHP fatal error',
    );

    public function run( array $query = array() ): array {
        try {
            $response = $this->request( \add_query_arg( array_merge( $query, array( self::QUERY_ARG => bin2hex( random_bytes( 6 ) ) ) ), \home_url( '/' ) ) );
        } catch ( \Throwable $e ) {
            return self::outcome( 'unchecked', 'the site could not request its own front page (' . $e->getMessage() . ')' );
        }
        if ( \is_wp_error( $response ) ) {
            return self::outcome( 'unchecked', 'the site could not request its own front page (' . $response->get_error_message() . ')' );
        }
        $code = (int) \wp_remote_retrieve_response_code( $response );
        $body = (string) \wp_remote_retrieve_body( $response );
        foreach ( self::MARKERS as $pattern => $name ) {
            if ( 1 === preg_match( $pattern, $body ) ) {
                return self::outcome( 'failed', sprintf( '%1$s (HTTP %2$d)', $name, $code ) );
            }
        }
        if ( $code >= 500 ) {
            return self::outcome( 'failed', sprintf( 'HTTP %d', $code ) );
        }
        if ( $code < 200 || $code >= 300 ) {
            return self::outcome( 'unchecked', sprintf( 'the front page answered HTTP %d, so the page itself was not seen', $code ) );
        }
        if ( 1 === preg_match( '/<html[\s>]/i', $body ) && false === stripos( $body, '</html>' ) ) {
            return self::outcome( 'unchecked', sprintf( 'the front page answered HTTP %d but ended before its closing </html>, as a page does when a PHP error stops it part-way', $code ) );
        }
        return self::outcome( 'ok', sprintf( 'HTTP %d', $code ) );
    }

    protected function request( string $url ) {
        return \wp_remote_get(
            $url,
            array(
                'timeout'     => self::TIMEOUT,
                'redirection' => 0,
                'sslverify'   => false,
                'headers'     => array( 'Cache-Control' => 'no-cache' ),
            )
        );
    }

    private static function outcome( string $state, string $detail ): array {
        return array(
            'state'  => $state,
            'detail' => $detail,
        );
    }
}
