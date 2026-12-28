<?php
namespace Easy_MCP_AI_Code_Tools\Tools;

use Easy_MCP_AI\Tools\Privileged_Tool;
use Easy_MCP_AI\Tools\Site_Health\Site_Health_Guard;
use Easy_MCP_AI_Code_Tools\Preview;
use Easy_MCP_AI_Code_Tools\Files\Backups;
use Easy_MCP_AI_Code_Tools\Files\Config_Editor;
use Easy_MCP_AI_Code_Tools\Files\Config_File;
use Easy_MCP_AI_Code_Tools\Files\Debug_Probe;
use Easy_MCP_AI_Code_Tools\Files\Disk;
use Easy_MCP_AI_Code_Tools\Files\File_History;
use Easy_MCP_AI_Code_Tools\Files\Health_Check;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Files_Write_Debug_Mode extends Privileged_Tool {

    const ARGUMENTS = array(
        'debug' => 'WP_DEBUG',
        'log'   => 'WP_DEBUG_LOG',
    );

    const DISPLAY = 'WP_DEBUG_DISPLAY';

    private $file;
    private $health;
    private $probe;
    private $live;

    public function __construct( ?Config_File $file = null, ?Health_Check $health = null, ?Debug_Probe $probe = null, ?callable $live = null ) {
        $this->file   = $file;
        $this->health = $health;
        $this->probe  = $probe;
        $this->live   = null === $live ? array( Debug_Probe::class, 'now' ) : $live;
    }

    public function get_name() {
        return 'wp_privileged_files_write_debug_mode';
    }

    public function get_privileged_group() {
        return 'files_write';
    }

    public function get_covers(): string {
        return 'turn on debug logging, enable WP_DEBUG, WP_DEBUG_LOG, debug.log, wp config set';
    }

    public function get_description() {
        return 'Switch WordPress debugging on or off by setting WP_DEBUG and WP_DEBUG_LOG in wp-config.php: "turn on the debug log", "there is no error log", "switch debugging off again". '
            . '`debug` sets WP_DEBUG and `log` sets WP_DEBUG_LOG, each true or false; send one or both. A call with neither changes nothing and returns each constant as the file states it (`in_file`) and as it is in effect, the log\'s path, and whether the file can be changed. '
            . 'WP_DEBUG_LOG does nothing while WP_DEBUG is off, so `log` true is refused then. Turning WP_DEBUG on also adds WP_DEBUG_DISPLAY false when nothing sets it, so errors go to the log and are not printed into pages. Off sets a constant to false; nothing is removed. '
            . 'Only these statements change; a missing one is added above the "That\'s all, stop editing!" comment. Refused, with the reason: a constant defined twice or with a value the file works out, a constant something other than wp-config.php decides, a file that is a link or that the web server cannot replace. '
            . 'The changed file is checked for syntax errors before it is saved. The front page is requested before and after: when it starts failing, or a new request does not read the constants as asked, the previous file is put back and the call fails. `checked` false means no new request could be read and the change was kept: `check_note` says why. '
            . '`changed` false means the file already was as asked. The log (`log_path`) can be readable from the web: switch logging off when done.';
    }

    public function get_input_schema() {
        return array(
            'type'       => 'object',
            'properties' => array(
                'debug' => array(
                    'type'        => 'boolean',
                    'description' => 'WP_DEBUG: true switches WordPress debugging on, false switches it off.',
                ),
                'log'   => array(
                    'type'        => 'boolean',
                    'description' => 'WP_DEBUG_LOG: true logs PHP errors to wp-content/debug.log (WP_DEBUG must be on or sent as true), false stops logging.',
                ),
            ),
        );
    }

    public function records_own_history() {
        return true;
    }

    protected function is_status_read( array $arguments ) {
        try {
            return array() === self::asked( $arguments );
        } catch ( \InvalidArgumentException $e ) {
            return false;
        }
    }

    protected function run( array $arguments ) {
        $plan = $this->plan( $arguments );
        if ( array() === $plan['asked'] ) {
            return $this->status( $plan );
        }
        if ( array() === $plan['writes'] ) {
            return self::reply( $plan, $plan['live'], null );
        }

        $claim = Backups::claim( Config_File::NAME );
        if ( null === $claim ) {
            throw new \RuntimeException( 'Another call is changing wp-config.php right now, so nothing was changed. Send the call again in a moment.' );
        }
        try {
            return $this->change( $this->plan( $arguments ) );
        } finally {
            Backups::release( Config_File::NAME, $claim );
        }
    }

    private function change( array $plan ): array {
        if ( array() === $plan['writes'] ) {
            return self::reply( $plan, $plan['live'], null );
        }
        $was = $this->health()->run();
        Disk::put( $plan['abs'], $plan['after'], null );

        $probe   = $this->probe()->create();
        $outcome = $this->health()->run(
            array(
                Debug_Probe::ID_ARG    => $probe['id'],
                Debug_Probe::TOKEN_ARG => $probe['token'],
            )
        );
        $seen    = $this->probe()->collect( $probe['id'] );

        if ( 'failed' === $outcome['state'] && 'failed' !== $was['state'] ) {
            $this->undo( $plan, sprintf( 'After wp-config.php was saved the front page answered %s', $outcome['detail'] ), '' );
        }
        if ( null !== $seen ) {
            $this->refuse_unread( $plan, $seen );
        }
        $this->record( $plan );
        return self::reply( $plan, $seen, $outcome );
    }

    private function refuse_unread( array $plan, array $seen ): void {
        foreach ( $plan['asked'] + $plan['writes'] as $name => $value ) {
            if ( (bool) $seen[ $name ] === $value ) {
                continue;
            }
            $read = sprintf( 'wp-config.php was saved with %1$s %2$s, but a new request still read it as %3$s', $name, self::said( $value ), self::said( $seen[ $name ] ) );
            $this->undo(
                $plan,
                $read,
                $this->file()->keeps_old_copy( $plan['abs'] )
                    ? ' PHP\'s OPcache would not drop the copy of the file it compiled earlier (opcache.restrict_api), so a new request may still run that copy. Clear OPcache on the server, or change the file there.'
                    : ' Either something other than wp-config.php decides the constant (a file PHP loads before it, the server environment), or the file sets it only under a condition. Change it there.'
            );
        }
    }

    private function undo( array $plan, string $why, string $advice ): void {
        try {
            Disk::put( $plan['abs'], $plan['before'], null );
        } catch ( \RuntimeException $e ) {
            $reason = str_replace( ', so nothing was changed', '', $e->getMessage() );
            throw new \RuntimeException( sprintf( '%1$s, and the previous file could not be put back (%2$s). The file holds the change. To undo it by hand: %3$s', $why, $reason, implode( ' ', self::restore_steps( $plan['lines'] ) ) ) );
        }
        throw new \RuntimeException( $why . ', so the previous file was put back and nothing is changed.' . $advice );
    }

    private static function restore_steps( array $lines ): array {
        $steps = array();
        foreach ( $lines as $line ) {
            $steps[] = null === $line['before'] ? sprintf( 'remove "%s".', $line['after'] ) : sprintf( 'change "%1$s" back to "%2$s".', $line['after'], $line['before'] );
        }
        return $steps;
    }

    private function plan( array $arguments ): array {
        $asked = self::asked( $arguments );
        $abs   = $this->file()->locate();
        if ( null === $abs ) {
            throw new \RuntimeException( 'No wp-config.php was found where WordPress loads it from (the WordPress folder, or the folder above it), so there is nothing to change.' );
        }
        $source = $this->file()->content( $abs );
        $plan   = array(
            'abs'     => $abs,
            'before'  => $source,
            'after'   => $source,
            'asked'   => $asked,
            'writes'  => array(),
            'lines'   => array(),
            'defines' => self::parsed( $source ),
            'live'    => call_user_func( $this->live ),
        );
        if ( array() === $asked ) {
            return $plan;
        }
        $plan['writes'] = $this->writes( $asked, $plan['defines'], $plan['live'] );
        if ( array() === $plan['writes'] ) {
            return $plan;
        }
        $problem = $this->file()->problem( $abs );
        if ( null !== $problem ) {
            throw new \RuntimeException( sprintf( 'wp-config.php cannot be changed: %s. Nothing was changed.', $problem ) );
        }
        $edited = Config_Editor::with( $source, $plan['writes'] );
        try {
            token_get_all( $edited['source'], TOKEN_PARSE );
        } catch ( \ParseError $e ) {
            throw new \RuntimeException( sprintf( 'The changed wp-config.php would have a PHP syntax error on line %d, so nothing was changed. Edit the file on the server.', $e->getLine() ) );
        }
        $plan['after'] = $edited['source'];
        $plan['lines'] = $edited['lines'];
        return $plan;
    }

    private static function asked( array $arguments ): array {
        $asked = array();
        foreach ( self::ARGUMENTS as $argument => $constant ) {
            $value = $arguments[ $argument ] ?? null;
            if ( null === $value || '' === $value ) {
                continue;
            }
            if ( ! is_bool( $value ) ) {
                throw new \InvalidArgumentException( sprintf( '%s must be true or false. Nothing was changed.', $argument ) );
            }
            $asked[ $constant ] = $value;
        }
        return $asked;
    }

    private static function parsed( string $source ): array {
        try {
            return Config_Editor::defines( $source );
        } catch ( \ParseError $e ) {
            throw new \RuntimeException( sprintf( 'wp-config.php has a PHP syntax error on line %d as it is, so this tool does not change it. Nothing was changed.', $e->getLine() ) );
        }
    }

    private function writes( array $asked, array $defines, array $live ): array {
        $writes = array();
        foreach ( $asked as $name => $value ) {
            if ( $this->is_on( $name, Config_Editor::one( $defines, $name ), $live ) !== $value ) {
                $writes[ $name ] = $value;
            }
        }
        if ( true === ( $asked['WP_DEBUG_LOG'] ?? null ) && ! ( $asked['WP_DEBUG'] ?? (bool) $live['WP_DEBUG'] ) ) {
            throw new \InvalidArgumentException( 'WP_DEBUG_LOG does nothing while WP_DEBUG is off. Send debug: true as well. Nothing was changed.' );
        }
        if ( true === ( $writes['WP_DEBUG'] ?? null ) && array() === $defines[ self::DISPLAY ] && true === $live[ self::DISPLAY ] ) {
            $writes[ self::DISPLAY ] = false;
        }
        return $writes;
    }

    private function is_on( string $name, ?array $define, array $live ): bool {
        $stated = null === $define ? $this->core_default( $name ) : $define['value'];
        if ( $stated !== $live[ $name ] ) {
            throw new \RuntimeException(
                sprintf(
                    '%1$s is %2$s on this site, but wp-config.php %3$s %4$s. So the file does not decide it: a file it includes, the server environment, or an earlier copy of the file that PHP still runs does, and changing wp-config.php would change nothing. Nothing was changed.',
                    $name,
                    self::said( $live[ $name ] ),
                    null === $define ? 'does not define it and WordPress\'s own default is' : 'states',
                    self::said( $stated )
                )
            );
        }
        return (bool) $live[ $name ];
    }

    protected function core_default( string $name ): bool {
        if ( 'WP_DEBUG' !== $name ) {
            return false;
        }
        if ( function_exists( 'wp_get_development_mode' ) && (bool) \wp_get_development_mode() ) {
            return true;
        }
        $environment = \wp_get_environment_type();
        return 'development' === $environment || ( 'local' === $environment && version_compare( \get_bloginfo( 'version' ), '7.2', '>=' ) );
    }

    private static function reply( array $plan, ?array $seen, ?array $outcome ): array {
        $constants = array();
        foreach ( array_keys( $plan['asked'] + $plan['writes'] ) as $name ) {
            $unchanged          = isset( $plan['defines'][ $name ][0] ) ? $plan['defines'][ $name ][0]['statement'] : null;
            $constants[ $name ] = array(
                'before'    => isset( $plan['lines'][ $name ] ) ? $plan['lines'][ $name ]['before'] : $unchanged,
                'after'     => isset( $plan['lines'][ $name ] ) ? $plan['lines'][ $name ]['after'] : $unchanged,
                'in_effect' => null === $seen ? null : self::shown( $seen[ $name ] ),
            );
        }
        $now   = null === $seen ? array_merge( $plan['live'], $plan['writes'] ) : $seen;
        $path  = self::log_path( $now );
        $reply = array(
            'changed'   => array() !== $plan['writes'],
            'file'      => Config_File::NAME,
            'constants' => $constants,
            'log_path'  => null === $path ? null : Site_Health_Guard::display_path( $path ),
        );
        if ( null !== $outcome ) {
            $reply['checked'] = null !== $seen;
        }
        if ( null !== $outcome && null === $seen ) {
            $reply['check_note'] = 'unchecked' === $outcome['state']
                ? 'The change was kept without a check: ' . $outcome['detail'] . '. Load the site to see that it works.'
                : sprintf( 'The change was kept, but the request that would read the constants did not reach the add-on (the front page answered %s): a page cache may have answered, or the site fails before its plugins load.', $outcome['detail'] );
        }
        $reply['notes'] = self::notes( $now, $path, $seen, $outcome );
        return $reply;
    }

    private static function notes( array $now, ?string $path, ?array $seen, ?array $outcome ): array {
        $notes = array();
        if ( $now['WP_DEBUG'] && $now[ self::DISPLAY ] ) {
            $notes[] = 'WP_DEBUG_DISPLAY is on, so PHP errors are printed into pages and can break the replies of this connection. Set it to false in wp-config.php.';
        }
        if ( null !== $path ) {
            $notes[] = sprintf( 'PHP errors are logged to %s. A log inside the WordPress folder can be readable from the web: switch logging off when you are done.', Site_Health_Guard::display_path( $path ) );
        }
        if ( null !== $path && null !== $seen && null !== $outcome && $seen['error_log'] !== $path ) {
            $notes[] = 'In the checked request PHP\'s error_log was not that file, so something on this site overrides how WordPress applies these constants (the enable_wp_debug_mode_checks filter does).';
        }
        if ( null !== $outcome && null !== $seen && 'failed' === $outcome['state'] ) {
            $notes[] = sprintf( 'The front page answers %s, as it did before the change.', $outcome['detail'] );
        }
        return $notes;
    }

    private function status( array $plan ): array {
        $constants = array();
        foreach ( Config_Editor::NAMES as $name ) {
            $constants[ $name ] = array(
                'in_file'   => array_column( $plan['defines'][ $name ], 'statement' ),
                'in_effect' => self::shown( $plan['live'][ $name ] ),
            );
        }
        $problem = $this->file()->problem( $plan['abs'] );
        $path    = self::log_path( $plan['live'] );
        $reply   = array(
            'changed'    => false,
            'file'       => Config_File::NAME,
            'can_change' => null === $problem,
            'constants'  => $constants,
            'log_path'   => null === $path ? null : Site_Health_Guard::display_path( $path ),
        );
        if ( null !== $problem ) {
            $reply['cannot_change'] = ucfirst( $problem ) . '.';
        }
        return $reply;
    }

    private static function log_path( array $constants ): ?string {
        $log = $constants['WP_DEBUG_LOG'];
        if ( ! $constants['WP_DEBUG'] || ! is_scalar( $log ) ) {
            return null;
        }
        if ( in_array( strtolower( (string) $log ), array( 'true', '1' ), true ) ) {
            return WP_CONTENT_DIR . '/debug.log';
        }
        return is_string( $log ) && '' !== $log ? $log : null;
    }

    private static function shown( $value ) {
        return is_string( $value ) ? Site_Health_Guard::display_path( $value ) : $value;
    }

    private static function said( $value ): string {
        return is_string( $value ) ? '"' . Site_Health_Guard::display_path( $value ) . '"' : strtolower( var_export( $value, true ) );
    }

    private function file(): Config_File {
        if ( null === $this->file ) {
            $this->file = new Config_File( (string) ABSPATH );
        }
        return $this->file;
    }

    private function health(): Health_Check {
        return $this->health ? $this->health : new Health_Check();
    }

    private function probe(): Debug_Probe {
        return $this->probe ? $this->probe : new Debug_Probe();
    }

    private function record( array $plan ): void {
        File_History::record(
            $this->get_name(),
            Config_File::NAME,
            'update',
            array(
                'path'  => Config_File::NAME,
                'lines' => array_column( $plan['lines'], 'before' ),
            ),
            array(
                'path'  => Config_File::NAME,
                'lines' => array_column( $plan['lines'], 'after' ),
                'note'  => 'wp-config.php. No copy of the file is kept: undo is this tool\'s opposite call, or these statements put back by hand.',
            )
        );
    }

    protected function describe_payload( array $arguments ) {
        try {
            $plan = $this->plan( $arguments );
        } catch ( \InvalidArgumentException | \RuntimeException $e ) {
            return 'This call will be refused: ' . $e->getMessage();
        }
        if ( array() === $plan['asked'] ) {
            return 'Reads the debug constants of wp-config.php. Nothing changes.';
        }
        if ( array() === $plan['writes'] ) {
            return 'Nothing changes: wp-config.php already is as asked.';
        }
        $lines = array( sprintf( 'File: wp-config.php, now %s.', Preview::measure( $plan['before'] ) ) );
        foreach ( $plan['lines'] as $line ) {
            $lines[] = null === $line['before']
                ? sprintf( 'Added: %s', $line['after'] )
                : sprintf( 'Line %1$d: %2$s becomes %3$s', (int) $line['line'], $line['before'], $line['after'] );
        }
        $path = self::log_path( array_merge( $plan['live'], $plan['writes'] ) );
        if ( null !== $path ) {
            $lines[] = sprintf( 'PHP errors will be logged to %s, which can be readable from the web.', Site_Health_Guard::display_path( $path ) );
        }
        $lines[] = 'The front page is requested before and after saving. If it starts failing, or a new request does not read the constants as asked, the file as it is now is put back.';
        return implode( "\n", $lines );
    }
}
