<?php
namespace Easy_MCP_AI_Code_Tools\Tools;

use Easy_MCP_AI\History\Change_Context;
use Easy_MCP_AI\History\Change_Log_Repository;
use Easy_MCP_AI\Tools\Privileged_Tool;
use Easy_MCP_AI_Code_Tools\Preview;
use Easy_MCP_AI_Code_Tools\Files\Backups;
use Easy_MCP_AI_Code_Tools\Files\Disk;
use Easy_MCP_AI_Code_Tools\Files\Health_Check;
use Easy_MCP_AI_Code_Tools\Files\Target;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Files_Write_Apply extends Privileged_Tool {

    const ACTIONS = array(
        'write'  => array( 'path', 'content' ),
        'edit'   => array( 'path', 'old', 'new', 'expect_count' ),
        'delete' => array( 'path' ),
        'revert' => array( 'path' ),
    );

    const MAX_BYTES = 1048576;

    private $target;
    private $health;

    public function __construct( ?Target $target = null, ?Health_Check $health = null ) {
        $this->target = $target;
        $this->health = $health;
    }

    public function get_name() {
        return 'wp_privileged_files_write_apply';
    }

    public function get_privileged_group() {
        return 'files_write';
    }

    public function get_description() {
        return 'Create, change or delete one theme or plugin file under wp-content: "add this function to my child theme\'s functions.php", "fix the footer template", "change this rule in style.css". `action` picks what to do. '
            . '"write" (`path`, `content`): create the file, or replace all of it. '
            . '"edit" (`path`, `old`, `new`, optional `expect_count`, default 1): replace exact text; `old` must match byte for byte, indentation and line endings included, and the call is refused, naming the number found, unless it is found exactly `expect_count` times. '
            . '"delete" (`path`): remove the file. '
            . '"revert" (`path`): put back what the file held before this tool last changed it; a file this tool created is removed. One copy is kept per file, and a revert can itself be reverted. A copy put back is checked like a write. '
            . 'Arguments of another action are refused. Paths are relative to wp-content, with / separators, in a folder that exists: no folder is created. File types: ' . implode( ', ', Target::EXTENSIONS ) . '; at most 1 MB. '
            . 'Never written: anything outside wp-content, mu-plugins, drop-ins (object-cache.php, db.php and the like), wp-config files, dot-files (.htaccess, .user.ini), a file the server could run as code under uploads, a symbolic link, and the files of the plugin that provides this tool. '
            . 'A PHP file is checked for syntax errors before it is saved, and refused with the error and its line. After content is saved (a write, an edit, a revert that puts a file back) the site\'s front page is requested once: when it answers with a server error or a PHP error, the previous file is put back and the call fails saying what the page answered. `checked` false means the page could not be judged (it could not be requested, or it ended part-way) and the change was kept: `check_note` says which. An error that only another page or an admin screen shows is not noticed: use "revert". '
            . '`changed` false means the file already was as asked. A file this tool wrote stays, and keeps running, after the tool is switched off.';
    }

    public function get_input_schema() {
        return array(
            'type'       => 'object',
            'properties' => array(
                'action'       => array(
                    'type'        => 'string',
                    'enum'        => array_keys( self::ACTIONS ),
                    'description' => 'write, edit, delete or revert.',
                ),
                'path'         => array(
                    'type'        => 'string',
                    'description' => 'The file, relative to wp-content, e.g. "themes/my-child-theme/functions.php".',
                ),
                'content'      => array(
                    'type'        => 'string',
                    'description' => 'write: the whole file, exactly as it is to be stored. At most 1 MB.',
                ),
                'old'          => array(
                    'type'        => 'string',
                    'description' => 'edit: the exact text to replace, as it is in the file.',
                ),
                'new'          => array(
                    'type'        => 'string',
                    'description' => 'edit: the text to put in its place; "" removes it.',
                ),
                'expect_count' => array(
                    'type'        => 'integer',
                    'description' => 'edit: how many times `old` must be in the file; every one is replaced. Default 1.',
                    'minimum'     => 1,
                ),
            ),
            'required'   => array( 'action', 'path' ),
        );
    }

    public function records_own_history() {
        return true;
    }

    protected function run( array $arguments ) {
        $rel = $this->plan( $arguments )['rel'];

        $claim = Backups::claim( $rel );
        if ( null === $claim ) {
            throw new \RuntimeException( sprintf( 'Another call is changing "%s" right now, so nothing was written. Send the call again in a moment.', $rel ) );
        }
        try {
            return $this->change( $this->plan( $arguments ) );
        } finally {
            Backups::release( $rel, $claim );
        }
    }

    private static function reply( array $plan ): array {
        $reply = array(
            'action'  => $plan['action'],
            'path'    => $plan['rel'],
            'changed' => $plan['before'] !== $plan['after'],
            'bytes'   => strlen( (string) $plan['after'] ),
            'checked' => false,
        );
        if ( 'edit' === $plan['action'] ) {
            $reply['replacements'] = $plan['replacements'];
        }
        return $reply;
    }

    private function change( array $plan ): array {
        $result = self::reply( $plan );
        if ( ! $result['changed'] ) {
            return $result;
        }
        $earlier = Backups::get( $plan['rel'] );
        if ( ! Backups::save( $plan['rel'], $plan['before'], Disk::mode( $plan['abs'] ) ) ) {
            throw new \RuntimeException( sprintf( 'The current state of "%s" could not be saved to the database for revert, so nothing was written. Check that the database accepts a row of that size (max_allowed_packet).', $plan['rel'] ) );
        }
        try {
            self::store( $plan['abs'], $plan['after'], null === $plan['copy'] ? null : $plan['copy']['mode'] );
        } catch ( \RuntimeException $e ) {
            if ( ! Backups::put_back( $plan['rel'], $earlier ) ) {
                throw new \RuntimeException( $e->getMessage() . ' The copy revert had for this path before the call could not be put back in the database: revert now gives the file as it is.' );
            }
            throw $e;
        }

        if ( null !== $plan['after'] ) {
            $outcome = $this->health()->run();
            if ( 'failed' === $outcome['state'] ) {
                $this->undo( $plan, $earlier, $outcome['detail'] );
            }
            $result['checked'] = 'ok' === $outcome['state'];
            if ( ! $result['checked'] ) {
                $result['check_note'] = 'The change was kept without a check: ' . $outcome['detail'] . '. Load the site to see that it works, and call revert if it does not.';
            }
        }
        $this->record( $plan );
        return $result;
    }

    private function undo( array $plan, ?array $earlier, string $answered ): void {
        try {
            self::store( $plan['abs'], $plan['before'], null );
        } catch ( \RuntimeException $e ) {
            throw new \RuntimeException( sprintf( 'After "%1$s" was saved the front page answered %2$s, and the previous file could not be put back (%3$s). Its copy is saved: call revert for this path.', $plan['rel'], $answered, $e->getMessage() ) );
        }
        $kept = Backups::put_back( $plan['rel'], $earlier );
        throw new \RuntimeException(
            ( $kept ? '' : 'The copy revert would put back could not be restored to what it was before this call, so revert may now put back the file as it is. ' )
            . sprintf( 'After "%1$s" was saved the front page answered %2$s, so %3$s and nothing is changed. ', $plan['rel'], $answered, null === $plan['before'] ? 'the new file was removed' : 'the previous file was put back' )
            . ( 'revert' === $plan['action'] ? 'The page fails with the saved copy in place: use action write to save a file that works.' : 'Find the error in what was sent, fix it and send it again.' )
        );
    }

    private function plan( array $arguments ): array {
        $action = $arguments['action'] ?? null;
        if ( ! is_string( $action ) || ! isset( self::ACTIONS[ $action ] ) ) {
            throw new \InvalidArgumentException( 'action is required: one of write, edit, delete, revert.' );
        }
        self::refuse_foreign( $action, $arguments );
        if ( null === $this->target ) {
            $this->target = Target::for_site();
        }
        $file = $this->target->resolve( self::text( $arguments, 'path' ) );
        $plan = array(
            'action'       => $action,
            'abs'          => $file['abs'],
            'rel'          => $file['rel'],
            'before'       => $file['exists'] ? self::current( $file['abs'], $file['rel'] ) : null,
            'after'        => null,
            'replacements' => 0,
            'copy'         => null,
        );
        if ( 'write' === $action ) {
            $plan['after'] = self::text( $arguments, 'content' );
        } elseif ( 'edit' === $action ) {
            $plan = self::plan_edit( $plan, $arguments );
        } elseif ( 'revert' === $action ) {
            $plan['copy'] = Backups::get( $file['rel'] );
            if ( null === $plan['copy'] ) {
                throw new \RuntimeException( sprintf( 'There is no saved copy of "%s": this tool has not changed that file on this site, so there is nothing to put back.', $file['rel'] ) );
            }
            $plan['after'] = $plan['copy']['existed'] ? $plan['copy']['content'] : null;
        }

        if ( null !== $plan['after'] && $plan['before'] !== $plan['after'] ) {
            if ( strlen( $plan['after'] ) > self::MAX_BYTES ) {
                throw new \RuntimeException( sprintf( 'The file would be %s bytes and this tool writes at most 1 MB (1,048,576 bytes), so nothing was written. Split it into smaller files.', number_format( strlen( $plan['after'] ) ) ) );
            }
            if ( 'php' === strtolower( (string) pathinfo( $file['rel'], PATHINFO_EXTENSION ) ) ) {
                self::refuse_broken_php( $plan['after'], 'revert' === $action );
            }
        }
        return $plan;
    }

    private static function plan_edit( array $plan, array $arguments ): array {
        $old = self::text( $arguments, 'old' );
        $new = self::text( $arguments, 'new' );
        if ( '' === $old ) {
            throw new \InvalidArgumentException( 'old is required for action edit: the exact text to replace. To create a file or replace all of it, use action write.' );
        }
        if ( $old === $new ) {
            throw new \InvalidArgumentException( 'old and new are the same text, so there is nothing to replace. Send the text as it should read in new.' );
        }
        $expected = $arguments['expect_count'] ?? 1;
        if ( is_string( $expected ) && preg_match( '/^\d+\z/', $expected ) ) {
            $expected = (int) $expected;
        }
        if ( ! is_int( $expected ) || $expected < 1 ) {
            throw new \InvalidArgumentException( 'expect_count must be a whole number from 1: how many times old is in the file.' );
        }
        if ( null === $plan['before'] ) {
            throw new \RuntimeException( sprintf( '"%s" does not exist, so there is nothing to edit. Use action write to create it.', $plan['rel'] ) );
        }
        $found = substr_count( $plan['before'], $old );
        if ( $found !== $expected ) {
            throw new \RuntimeException(
                0 === $found
                    ? sprintf( 'old was not found in "%s" (0 matches), so nothing was written. It must match the file byte for byte, indentation and line endings included: read the file and copy the text from it.', $plan['rel'] )
                    : sprintf( 'old was found %1$d times in "%2$s" and expect_count is %3$d, so nothing was written. Send a longer old that is in the file %3$d times, or expect_count %1$d to replace every one.', $found, $plan['rel'], $expected )
            );
        }
        $plan['after']        = str_replace( $old, $new, $plan['before'] );
        $plan['replacements'] = $found;
        return $plan;
    }

    private static function refuse_broken_php( string $code, bool $saved_copy ): void {
        try {
            token_get_all( $code, TOKEN_PARSE );
        } catch ( \ParseError $e ) {
            throw new \RuntimeException(
                sprintf( $saved_copy ? 'The saved copy has a PHP syntax error on line %1$d (%2$s), so it was not put back. ' : 'The PHP has a syntax error on line %1$d (%2$s), so nothing was written. ', $e->getLine(), $e->getMessage() )
                . ( $saved_copy ? 'Use action write to save a file that parses.' : 'Fix it and send the call again.' )
            );
        }
    }

    private static function current( string $abs, string $rel ): string {
        $size = @filesize( $abs ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the warning names server paths.
        if ( false !== $size && $size > self::MAX_BYTES ) {
            throw new \RuntimeException( sprintf( '"%1$s" is %2$s bytes, and this tool changes files of at most 1 MB (1,048,576 bytes), because it keeps a copy of each for revert. Nothing was written.', $rel, number_format( $size ) ) );
        }
        $content = Disk::read( $abs );
        if ( null === $content ) {
            throw new \RuntimeException( sprintf( '"%s" cannot be read by the web server, so nothing was written. Check the file\'s permissions.', $rel ) );
        }
        return $content;
    }

    private static function store( string $abs, ?string $content, ?int $mode ): void {
        if ( null === $content ) {
            Disk::remove( $abs );
            return;
        }
        Disk::put( $abs, $content, $mode );
    }

    private function health(): Health_Check {
        return $this->health ? $this->health : new Health_Check();
    }

    private static function refuse_foreign( string $action, array $arguments ): void {
        foreach ( $arguments as $key => $value ) {
            if ( 'action' === $key || in_array( $key, self::ACTIONS[ $action ], true ) || null === $value || '' === $value || array() === $value ) {
                continue;
            }
            throw new \InvalidArgumentException( sprintf( '%1$s is not an argument of action %2$s, which takes: %3$s.', $key, $action, implode( ', ', self::ACTIONS[ $action ] ) ) );
        }
    }

    private static function text( array $arguments, string $key ): string {
        if ( ! isset( $arguments[ $key ] ) || ! is_string( $arguments[ $key ] ) ) {
            throw new \InvalidArgumentException( sprintf( '%1$s is required for action %2$s, as text.', $key, (string) $arguments['action'] ) );
        }
        return $arguments[ $key ];
    }

    private function record( array $plan ): void {
        try {
            $context = Change_Context::all();
            ( new Change_Log_Repository() )->insert(
                array(
                    'audit_id'        => isset( $context['audit_id'] ) ? (int) $context['audit_id'] : null,
                    'auth_source'     => (string) ( $context['auth_source'] ?? 'legacy' ),
                    'token_id'        => (int) ( $context['token_id'] ?? 0 ),
                    'oauth_client_id' => isset( $context['oauth_client_id'] ) ? (string) $context['oauth_client_id'] : null,
                    'wp_user_id'      => (int) ( $context['wp_user_id'] ?? \get_current_user_id() ),
                    'tool_name'       => $this->get_name(),
                    'ip_address'      => isset( $context['ip_address'] ) ? (string) $context['ip_address'] : null,
                    'action'          => null === $plan['before'] ? 'create' : ( null === $plan['after'] ? 'delete' : 'update' ),
                    'object_type'     => 'system',
                    'object_id'       => 'file:' . $plan['rel'],
                    'object_subtype'  => 'file',
                    'before_value'    => self::state( $plan['rel'], $plan['before'] ),
                    'after_value'     => array_merge(
                        self::state( $plan['rel'], $plan['after'] ),
                        array(
                            'action' => $plan['action'],
                            'backup' => Backups::option_name( $plan['rel'] ),
                            'note'   => 'A file under wp-content. Undo is this tool\'s revert for the path while its saved copy (the option named in backup) is the one from this change.',
                        )
                    ),
                )
            );
        } catch ( \Throwable $e ) {
            if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
                error_log( sprintf( 'Easy MCP AI Code Tools file history entry failed: %s', $e->getMessage() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional debug logging
            }
        }
    }

    private static function state( string $rel, ?string $content ): array {
        return array(
            'path'   => $rel,
            'exists' => null !== $content,
            'bytes'  => strlen( (string) $content ),
            'sha256' => null === $content ? null : hash( 'sha256', $content ),
        );
    }

    protected function describe_payload( array $arguments ) {
        try {
            $plan = $this->plan( $arguments );
        } catch ( \InvalidArgumentException | \RuntimeException $e ) {
            return 'This call will be refused: ' . $e->getMessage();
        }
        $now   = null === $plan['before'] ? 'the file does not exist' : 'the file is ' . Preview::measure( $plan['before'] );
        $lines = array( sprintf( 'Action: %1$s wp-content/%2$s', $plan['action'], $plan['rel'] ), 'Now: ' . $now . '.' );
        if ( $plan['before'] === $plan['after'] ) {
            $lines[] = 'Result: nothing changes; the file already is as asked.';
            return implode( "\n", $lines );
        }
        switch ( $plan['action'] ) {
            case 'write':
                $lines[] = sprintf( 'Result: %1$s, %2$s. The new content is shown in full below, %3$s.', null === $plan['before'] ? 'a new file' : 'the whole file replaced', Preview::measure( (string) $plan['after'] ), null === $plan['before'] ? 'as it will be stored' : 'compared with the file as it is now' );
                break;
            case 'edit':
                $lines[] = sprintf( 'Result: %1$d of %1$d matches of old (%2$s) replaced with new (%3$s); the file becomes %4$s. Both texts are shown in full below.', $plan['replacements'], Preview::measure( (string) $arguments['old'] ), Preview::measure( (string) $arguments['new'] ), Preview::measure( (string) $plan['after'] ) );
                break;
            case 'delete':
                $lines[] = 'Result: the file is deleted. A copy is kept, so revert can put it back.';
                break;
            default:
                $lines[] = sprintf( 'Result: %1$s, the state saved on %2$s UTC before this tool last changed the file. The file as it is now becomes the saved copy.', null === $plan['after'] ? 'the file is removed, since it did not exist then' : 'the file is put back to ' . Preview::measure( $plan['after'] ), gmdate( 'Y-m-d H:i:s', $plan['copy']['time'] ) );
        }
        if ( null !== $plan['after'] ) {
            $lines[] = 'After saving, the front page is requested once; if it answers with an error the file as it is now is put back.';
        }
        return implode( "\n", $lines );
    }

    public function approval_details( array $arguments ): array {
        $action = $arguments['action'] ?? null;
        $path   = isset( $arguments['path'] ) && is_string( $arguments['path'] ) ? $arguments['path'] : '';
        if ( 'edit' === $action ) {
            return array(
                array(
                    'label'  => sprintf( 'Text replaced in %s', $path ),
                    'after'  => self::shown( $arguments['new'] ?? '' ),
                    'before' => self::shown( $arguments['old'] ?? '' ),
                ),
            );
        }
        if ( 'write' !== $action ) {
            return array();
        }
        $detail = array(
            'label' => sprintf( 'Content of %s', $path ),
            'after' => self::shown( $arguments['content'] ?? '' ),
        );
        try {
            $before = $this->plan( $arguments )['before'];
        } catch ( \InvalidArgumentException | \RuntimeException $e ) {
            $before = null;
        }
        if ( null !== $before ) {
            $detail['before'] = $before;
        }
        return array( $detail );
    }

    private static function shown( $value ): string {
        return is_string( $value ) ? $value : (string) \wp_json_encode( $value );
    }
}
