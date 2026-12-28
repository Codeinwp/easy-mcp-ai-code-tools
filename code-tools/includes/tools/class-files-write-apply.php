<?php
namespace Easy_MCP_AI_Code_Tools\Tools;

use Easy_MCP_AI\Ascii;
use Easy_MCP_AI\MCP\Detailed_Runtime_Error;
use Easy_MCP_AI\MCP\Detailed_Tool_Error;
use Easy_MCP_AI\Tools\Privileged_Tool;
use Easy_MCP_AI_Code_Tools\Preview;
use Easy_MCP_AI_Code_Tools\Files\Backups;
use Easy_MCP_AI_Code_Tools\Files\Disk;
use Easy_MCP_AI_Code_Tools\Files\File_History;
use Easy_MCP_AI_Code_Tools\Files\Health_Check;
use Easy_MCP_AI_Code_Tools\Files\Target;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Files_Write_Apply extends Privileged_Tool {

    const ACTIONS = array(
        'write'  => array( 'path', 'folder', 'content', 'files' ),
        'edit'   => array( 'path', 'folder', 'old', 'new', 'expect_count' ),
        'delete' => array( 'path', 'folder' ),
        'revert' => array( 'path', 'folder' ),
    );

    const MAX_BYTES = 1048576;

    const MAX_FILES = 50;

    const MAX_CALL_BYTES = 4194304;

    private const STUCK_UNNAMED = ', each a file of this call that now holds the content it sent';

    private const LOST_COPIES = array( ' The copy revert had before the call could not be put back in the database for ', ': revert now gives each as it is.' );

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
        return 'Create, change or delete theme and plugin files under wp-content: "add this function to my child theme\'s functions.php", "fix the footer template", "add a small plugin with its script and stylesheet". `action` picks what to do, and each argument names the action it belongs to; an argument of another action is refused. '
            . '"write": create a file or replace all of it (`path`, `content`), or several files in one call (`files`); the folders a path lacks are created. '
            . '"edit": replace exact text in one file (`old`, `new`, `expect_count`). "delete": remove one file. "revert": put back what a file held before this tool last changed it; a file this tool created is removed. One copy is kept per file, and a revert can itself be reverted. '
            . 'Paths are relative to wp-content (or to `folder`), with / separators. File types: ' . implode( ', ', Target::EXTENSIONS ) . '; at most 1 MB a file. '
            . 'Never written: anything outside wp-content and `folder`, mu-plugins, drop-ins (object-cache.php, db.php and the like), wp-config files, dot-files (.htaccess, .user.ini), a file the server could run as code under uploads, a symbolic link, and the files of the plugin that provides this tool. '
            . 'A PHP file is checked for syntax errors before it is saved, and refused with the error and its line. After content is saved the site\'s front page is requested once: when it answers with a server error or a PHP error, every file of the call is put back and the call fails saying what the page answered. `checked` false means the page could not be judged and the change was kept: `check_note` says why. An error that only another page or an admin screen shows is not noticed: use "revert". '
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
                    'description' => 'The file, relative to wp-content, e.g. "themes/my-child-theme/functions.php". Required unless `files` is sent. Only write creates the folders it lacks.',
                ),
                'folder'       => array(
                    'type'        => 'string',
                    'description' => 'Any action: a folder outside wp-content that the site owner listed in wp-config.php (EASY_MCP_AI_FILE_FOLDERS), by its name; `path` is then relative to that folder. One file a call there, in a folder that exists: `files` is not taken and no folder is created. Only static files are written there (html, htm, css, js, mjs, json, txt, md, svg, xml), never one in WordPress\'s own folders; content that holds a <?php or <?= tag is refused, and write does not create an index.html beside an index.php. Leave out for wp-content.',
                ),
                'content'      => array(
                    'type'        => 'string',
                    'description' => 'write: the whole file, exactly as it is to be stored. At most 1 MB.',
                ),
                'files'        => array(
                    'type'        => 'array',
                    'description' => sprintf( 'write, in place of `path` and `content`: several files in one call, at most %d, and 4 MB of content together with the current content of the files they replace. All are written or none: one refused file, or a front page that fails afterwards, leaves every file as it was. While approvals are on, the approval page shows every file whole and refuses a call too large to show: send fewer files then.', self::MAX_FILES ),
                    'items'       => array(
                        'type'       => 'object',
                        'properties' => array(
                            'path'    => array(
                                'type'        => 'string',
                                'description' => 'The file, relative to wp-content.',
                            ),
                            'content' => array(
                                'type'        => 'string',
                                'description' => 'The whole file, exactly as it is to be stored. At most 1 MB.',
                            ),
                        ),
                        'required'   => array( 'path', 'content' ),
                    ),
                ),
                'old'          => array(
                    'type'        => 'string',
                    'description' => 'edit: the exact text to replace. It must match the file byte for byte, indentation and line endings included.',
                ),
                'new'          => array(
                    'type'        => 'string',
                    'description' => 'edit: the text to put in its place; "" removes it.',
                ),
                'expect_count' => array(
                    'type'        => 'integer',
                    'description' => 'edit: how many times `old` must be in the file; every one is replaced, and the call is refused, naming the number found, when it is another number. Default 1.',
                    'minimum'     => 1,
                ),
            ),
            'required'   => array( 'action' ),
        );
    }

    public function throttle_units( array $arguments ) {
        return self::count_items( $arguments, array( 'files' ) );
    }

    public function records_own_history() {
        return true;
    }

    protected function run( array $arguments ) {
        try {
            return $this->run_claimed( $arguments );
        } catch ( \RuntimeException $e ) {
            throw $e instanceof Detailed_Runtime_Error ? $e : Detailed_Runtime_Error::fitted( $e->getMessage(), $e );
        }
    }

    private function run_claimed( array $arguments ): array {
        $planned = $this->plans( $arguments );
        $claims  = array();
        try {
            foreach ( $planned as $plan ) {
                $claim = Backups::claim( $plan['key'], self::named( $plan ) );
                if ( null === $claim ) {
                    throw new \RuntimeException( sprintf( 'Another call is changing %s right now, so nothing was written. Send the call again in a moment.', self::named( $plan ) ) );
                }
                $claims[ $plan['key'] ] = $claim;
            }
            return $this->change( $this->plans( $arguments ), self::sent( $arguments, 'files' ) );
        } finally {
            foreach ( $claims as $key => $claim ) {
                Backups::release( (string) $key, $claim );
            }
        }
    }

    private static function named( array $plan ): string {
        return '' === $plan['folder'] ? '"' . $plan['rel'] . '"' : sprintf( 'the file in the listed folder "%s"', $plan['folder'] );
    }

    private static function reply( array $plans, bool $listed ): array {
        if ( ! $listed ) {
            $reply = array(
                'action'  => $plans[0]['action'],
                'path'    => $plans[0]['rel'],
                'changed' => $plans[0]['before'] !== $plans[0]['after'],
                'bytes'   => strlen( (string) $plans[0]['after'] ),
                'checked' => false,
            );
            if ( '' !== $plans[0]['folder'] ) {
                $reply['folder'] = $plans[0]['folder'];
            }
            if ( 'edit' === $plans[0]['action'] ) {
                $reply['replacements'] = $plans[0]['replacements'];
            }
            return $reply;
        }
        $files = array();
        foreach ( $plans as $plan ) {
            $files[] = array(
                'path'    => $plan['rel'],
                'changed' => $plan['before'] !== $plan['after'],
                'bytes'   => strlen( (string) $plan['after'] ),
                'created' => null === $plan['before'],
            );
        }
        return array(
            'action'          => $plans[0]['action'],
            'changed'         => in_array( true, array_column( $files, 'changed' ), true ),
            'checked'         => false,
            'files'           => $files,
            'folders_created' => array(),
        );
    }

    private function change( array $plans, bool $listed ): array {
        $result  = self::reply( $plans, $listed );
        $changes = array_values(
            array_filter(
                $plans,
                static function ( array $plan ): bool {
                    return $plan['before'] !== $plan['after'];
                }
            )
        );
        if ( array() === $changes ) {
            return $result;
        }
        $done = array(
            'copies'  => array(),
            'keys'    => array(),
            'folders' => array(),
            'files'   => array(),
        );
        try {
            $this->apply( $changes, $done );
        } catch ( \RuntimeException $e ) {
            throw Detailed_Runtime_Error::fitted( self::after_failed_write( Detailed_Runtime_Error::whole_text( $e ), self::roll_back( $done ), count( $changes ) ), $e );
        }

        if ( array() !== array_filter( array_column( $changes, 'after' ), 'is_string' ) ) {
            $outcome = $this->health()->run();
            if ( 'failed' === $outcome['state'] ) {
                throw new \RuntimeException( self::after_failed_check( $changes, self::roll_back( $done ), $outcome['detail'] ) );
            }
            $result['checked'] = 'ok' === $outcome['state'];
            if ( ! $result['checked'] ) {
                $result['check_note'] = 'The change was kept without a check: ' . $outcome['detail'] . '. Load the site to see that it works, and call revert if it does not.';
            }
        }
        foreach ( $changes as $plan ) {
            $this->record( $plan );
        }
        if ( $listed || array() !== $done['folders'] ) {
            $root                      = strlen( $changes[0]['abs'] ) - strlen( $changes[0]['rel'] );
            $result['folders_created'] = array_map(
                static function ( string $folder ) use ( $root ): string {
                    return substr( $folder, $root );
                },
                $done['folders']
            );
        }
        return $result;
    }

    private function apply( array $changes, array &$done ): void {
        foreach ( $changes as $plan ) {
            $done['copies'][ $plan['rel'] ] = Backups::get( $plan['key'] );
            $done['keys'][ $plan['rel'] ]   = $plan['key'];
            try {
                $saved = Backups::save( $plan['key'], $plan['before'], Disk::mode( $plan['abs'] ) );
            } catch ( \Throwable $e ) {
                throw Detailed_Runtime_Error::fitted( $e->getMessage(), $e );
            }
            if ( ! $saved ) {
                throw new \RuntimeException( sprintf( 'The current state of "%s" could not be saved to the database for revert, so nothing was written. Check that the database accepts a row of that size (max_allowed_packet).', $plan['rel'] ) );
            }
        }
        foreach ( $changes as $plan ) {
            try {
                foreach ( array_diff( $plan['make'], $done['folders'] ) as $folder ) {
                    Disk::make_dir( $folder );
                    $done['folders'][] = $folder;
                }
            } catch ( \RuntimeException $e ) {
                throw Detailed_Runtime_Error::fitted( self::about( $plan['rel'], count( $changes ) > 1 ) . $e->getMessage(), $e );
            }
            if ( array() !== $plan['make'] ) {
                $this->target()->resolve( $plan['rel'] );
            }
            try {
                self::store( $plan['abs'], $plan['after'], null === $plan['copy'] ? null : $plan['copy']['mode'] );
            } catch ( \RuntimeException $e ) {
                throw Detailed_Runtime_Error::fitted( self::about( $plan['rel'], count( $changes ) > 1 ) . $e->getMessage(), $e );
            }
            $done['files'][] = $plan;
        }
    }

    private static function about( string $rel, bool $several ): string {
        return $several ? sprintf( '"%s": ', $rel ) : '';
    }

    private static function roll_back( array $done ): array {
        $stuck = array();
        foreach ( array_reverse( $done['files'] ) as $plan ) {
            try {
                self::store( $plan['abs'], $plan['before'], null );
            } catch ( \RuntimeException $e ) {
                $stuck[ $plan['rel'] ] = $e->getMessage();
            }
        }
        foreach ( array_reverse( $done['folders'] ) as $folder ) {
            Disk::remove_dir( $folder );
        }
        $lost = array();
        foreach ( array_diff_key( $done['copies'], $stuck ) as $rel => $earlier ) {
            try {
                $back = Backups::put_back( $done['keys'][ $rel ], $earlier );
            } catch ( \Throwable $e ) {
                $back = Backups::get( $done['keys'][ $rel ] ) === $earlier;
            }
            if ( ! $back ) {
                $lost[] = (string) $rel;
            }
        }
        return array(
            'stuck' => $stuck,
            'lost'  => $lost,
        );
    }

    private static function after_failed_write( string $failure, array $left, int $changes ): string {
        if ( 1 === $changes ) {
            return $failure . ( array() === $left['lost'] ? '' : ' The copy revert had for this path before the call could not be put back in the database: revert now gives the file as it is.' );
        }
        return $failure . self::left_behind( ' These were written before it and could not be put back. Their copies are saved, so call revert for each: ', $left, strlen( $failure ) );
    }

    private static function left_behind( string $before, array $left, int $taken ): string {
        $lost = self::quoted( $left['lost'] );
        $least = self::naming( self::LOST_COPIES[0], $lost, ', ', '', self::LOST_COPIES[1], Detailed_Tool_Error::MAX_DETAILS );
        $files = self::naming( $before, self::with_reasons( $left['stuck'] ), '; ', self::STUCK_UNNAMED, '.', $taken + strlen( $least ) );
        return $files . self::naming( self::LOST_COPIES[0], $lost, ', ', '', self::LOST_COPIES[1], $taken + strlen( $files ) );
    }

    private static function after_failed_check( array $changes, array $left, string $answered ): string {
        $one = 1 === count( $changes ) ? $changes[0] : null;
        if ( array() !== $left['stuck'] ) {
            return null !== $one
                ? sprintf( 'After "%1$s" was saved the front page answered %2$s, and the previous file could not be put back (%3$s). Its copy is saved: call revert for this path.', $one['rel'], $answered, (string) reset( $left['stuck'] ) )
                : self::left_behind( sprintf( 'After the %1$d files were saved the front page answered %2$s, and some could not be put back. Their copies are saved, so call revert for each; every other file is as it was before the call. Not put back: ', count( $changes ), $answered ), $left, 0 );
        }
        if ( null !== $one ) {
            return ( array() === $left['lost'] ? '' : 'The copy revert would put back could not be restored to what it was before this call, so revert may now put back the file as it is. ' )
                . sprintf( 'After "%1$s" was saved the front page answered %2$s, so %3$s and nothing is changed. ', $one['rel'], $answered, null === $one['before'] ? 'the new file was removed' : 'the previous file was put back' )
                . ( 'revert' === $one['action'] ? 'The page fails with the saved copy in place: use action write to save a file that works.' : 'Find the error in what was sent, fix it and send it again.' );
        }
        $undone = sprintf( 'After the %1$d files were saved the front page answered %2$s, so every file was put back as it was, a new one removed, and nothing is changed. Find the error in what was sent, fix it and send it again.', count( $changes ), $answered );
        return self::naming( 'The copies revert would put back could not be restored to what they were before this call for ', self::quoted( $left['lost'] ), ', ', '', ', so revert may now put those files back as they are. ', strlen( $undone ) ) . $undone;
    }

    private static function naming( string $before, array $names, string $glue, string $rest, string $after, int $taken ): string {
        if ( array() === $names ) {
            return '';
        }
        $room = Detailed_Tool_Error::MAX_DETAILS - $taken - strlen( $before . $after );
        for ( $kept = count( $names ); $kept > 0; --$kept ) {
            $said = implode( $glue, array_merge( array_slice( $names, 0, $kept ), $kept < count( $names ) ? array( sprintf( 'and %d more', count( $names ) - $kept ) . $rest ) : array() ) );
            if ( strlen( $said ) <= $room ) {
                return $before . $said . $after;
            }
        }
        return $before . sprintf( '%d files, not named for length', count( $names ) ) . $rest . $after;
    }

    private static function quoted( array $paths ): array {
        return array_map(
            static function ( string $path ): string {
                return '"' . $path . '"';
            },
            $paths
        );
    }

    private static function with_reasons( array $reasons ): array {
        $said = array();
        $last = null;
        foreach ( $reasons as $rel => $reason ) {
            $said[] = sprintf( '"%1$s" (%2$s)', $rel, $reason === $last ? 'the same' : $reason );
            $last   = $reason;
        }
        return $said;
    }

    private function plans( array $arguments ): array {
        $action = $arguments['action'] ?? null;
        if ( ! is_string( $action ) || ! isset( self::ACTIONS[ $action ] ) ) {
            throw new \InvalidArgumentException( 'action is required: one of write, edit, delete, revert.' );
        }
        self::refuse_foreign( $action, $arguments );
        if ( ! self::sent( $arguments, 'files' ) ) {
            return array( $this->plan( $action, $arguments ) );
        }
        if ( '' !== self::folder( $arguments ) ) {
            throw new \InvalidArgumentException( 'Nothing was written: files is not taken with folder. A call that names a folder writes one file: send path and content.' );
        }
        $items = self::listed( $arguments );
        $held  = (int) array_sum( array_map( 'strlen', array_column( $items, 'content' ) ) );
        $plans = array();
        $named = array();
        foreach ( $items as $item ) {
            $plan = $this->plan( $action, $item, true );
            $name = Backups::claim_name( $plan['rel'] );
            if ( isset( $named[ $name ] ) ) {
                throw Detailed_Runtime_Error::for_validation( sprintf( '"%s" is in files twice, so nothing was written. Name each file once.', $plan['rel'] ) );
            }
            $named[ $name ] = true;
            $held += $plan['before'] === $plan['after'] ? 0 : strlen( (string) $plan['before'] );
            if ( $held > self::MAX_CALL_BYTES ) {
                throw new \RuntimeException( sprintf( 'The files of this call and the files they replace hold more than 4 MB (4,194,304 bytes) together, counted up to "%s", so nothing was written. Send them in more than one call.', $plan['rel'] ) );
            }
            $plans[] = $plan;
        }
        return $plans;
    }

    private static function listed( array $arguments ): array {
        foreach ( array( 'path', 'content' ) as $key ) {
            if ( self::sent( $arguments, $key ) ) {
                throw new \InvalidArgumentException( sprintf( '%s is sent beside files. Send files alone to write several files, or path and content alone to write one.', $key ) );
            }
        }
        $files = $arguments['files'];
        if ( ! is_array( $files ) || array_values( $files ) !== $files ) {
            throw new \InvalidArgumentException( 'files must be a list of items, each with a path and a content.' );
        }
        if ( count( $files ) > self::MAX_FILES ) {
            throw new \RuntimeException( sprintf( 'files has %1$d items and one call writes at most %2$d, so nothing was written. Send the rest in another call.', count( $files ), self::MAX_FILES ) );
        }
        $bytes = 0;
        foreach ( $files as $index => $item ) {
            if ( ! is_array( $item ) || ! isset( $item['path'], $item['content'] ) || ! is_string( $item['path'] ) || ! is_string( $item['content'] ) ) {
                throw new \InvalidArgumentException( sprintf( 'files[%d] needs a path and a content, both as text.', $index ) );
            }
            if ( 2 !== count( $item ) ) {
                throw new \InvalidArgumentException( sprintf( 'files[%d] has more than a path and a content, and an item takes only those two.', $index ) );
            }
            $bytes += strlen( $item['content'] );
        }
        if ( $bytes > self::MAX_CALL_BYTES ) {
            throw new \RuntimeException( sprintf( 'The files hold %s bytes together and one call writes at most 4 MB (4,194,304 bytes), so nothing was written. Send them in more than one call.', number_format( $bytes ) ) );
        }
        return $files;
    }

    private function plan( string $action, array $arguments, bool $listed = false ): array {
        $file = $this->target()->resolve( self::text( $action, $arguments, 'path' ), 'write' === $action, self::folder( $arguments ) );
        $plan = array(
            'action'       => $action,
            'abs'          => $file['abs'],
            'rel'          => $file['rel'],
            'folder'       => $file['folder'],
            'key'          => $file['key'],
            'make'         => $file['make'],
            'before'       => $file['exists'] ? self::current( $file['abs'], $file['rel'] ) : null,
            'after'        => null,
            'replacements' => 0,
            'copy'         => null,
        );
        if ( 'write' === $action ) {
            $plan['after'] = self::text( $action, $arguments, 'content' );
        } elseif ( 'edit' === $action ) {
            $plan = self::plan_edit( $plan, $arguments );
        } elseif ( 'revert' === $action ) {
            $plan['copy'] = Backups::get( $file['key'] );
            if ( null === $plan['copy'] ) {
                throw new \RuntimeException( sprintf( 'There is no saved copy of "%s": this tool has not changed that file on this site, so there is nothing to put back.', $file['rel'] ) );
            }
            $plan['after'] = $plan['copy']['existed'] ? $plan['copy']['content'] : null;
        }

        if ( null !== $plan['after'] && $plan['before'] !== $plan['after'] ) {
            $about = self::about( $file['rel'], $listed );
            if ( strlen( $plan['after'] ) > self::MAX_BYTES ) {
                throw new \RuntimeException( $about . sprintf( 'The file would be %s bytes and this tool writes at most 1 MB (1,048,576 bytes), so nothing was written. Split it into smaller files.', number_format( strlen( $plan['after'] ) ) ) );
            }
            if ( 'php' === strtolower( (string) pathinfo( $file['rel'], PATHINFO_EXTENSION ) ) ) {
                self::refuse_broken_php( $plan['after'], 'revert' === $action, $about );
            }
            if ( '' !== $plan['folder'] ) {
                self::refuse_not_static( $plan );
            }
        }
        return $plan;
    }

    private static function refuse_not_static( array $plan ): void {
        if ( 'revert' === $plan['action'] ) {
            return;
        }
        if ( false !== strpos( Ascii::lower( $plan['after'] ), '<?php' ) || false !== strpos( $plan['after'], '<?=' ) ) {
            throw new \RuntimeException( sprintf( 'Nothing was written in the listed folder "%1$s": the content holds an opening PHP tag (<?php or <?=), and only static files are written there.%2$s', $plan['folder'], Target::echo_of( $plan['rel'], 'Path' ) ) );
        }
        if ( null === $plan['before'] && in_array( Ascii::lower( basename( $plan['abs'] ) ), array( 'index.html', 'index.htm' ), true ) && file_exists( dirname( $plan['abs'] ) . '/index.php' ) ) {
            throw new \RuntimeException( sprintf( 'Nothing was written in the listed folder "%1$s": the new file\'s folder has an index.php, and many servers would serve the new file in place of the page index.php serves there.%2$s', $plan['folder'], Target::echo_of( $plan['rel'], 'Path' ) ) );
        }
    }

    private static function plan_edit( array $plan, array $arguments ): array {
        $old = self::text( 'edit', $arguments, 'old' );
        $new = self::text( 'edit', $arguments, 'new' );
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

    private static function refuse_broken_php( string $code, bool $saved_copy, string $about ): void {
        try {
            token_get_all( $code, TOKEN_PARSE );
        } catch ( \ParseError $e ) {
            throw new \RuntimeException(
                $about . sprintf( $saved_copy ? 'The saved copy has a PHP syntax error on line %1$d (%2$s), so it was not put back. ' : 'The PHP has a syntax error on line %1$d (%2$s), so nothing was written. ', $e->getLine(), $e->getMessage() )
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

    private function target(): Target {
        if ( null === $this->target ) {
            $this->target = Target::for_site();
        }
        return $this->target;
    }

    private static function refuse_foreign( string $action, array $arguments ): void {
        foreach ( array_keys( $arguments ) as $key ) {
            if ( 'action' === $key || in_array( $key, self::ACTIONS[ $action ], true ) || ! self::sent( $arguments, (string) $key ) ) {
                continue;
            }
            throw new \InvalidArgumentException( sprintf( '%1$s is not an argument of action %2$s, which takes: %3$s.', $key, $action, implode( ', ', self::ACTIONS[ $action ] ) ) );
        }
    }

    private static function sent( array $arguments, string $key ): bool {
        return isset( $arguments[ $key ] ) && '' !== $arguments[ $key ] && array() !== $arguments[ $key ];
    }

    private static function folder( array $arguments ): string {
        $folder = $arguments['folder'] ?? '';
        if ( ! is_string( $folder ) ) {
            throw new \InvalidArgumentException( 'folder must be text: the name of a folder the site owner listed.' );
        }
        return $folder;
    }

    private static function text( string $action, array $arguments, string $key ): string {
        if ( ! isset( $arguments[ $key ] ) || ! is_string( $arguments[ $key ] ) ) {
            throw new \InvalidArgumentException( sprintf( '%1$s is required for action %2$s, as text.', $key, $action ) );
        }
        return $arguments[ $key ];
    }

    private function record( array $plan ): void {
        File_History::record(
            $this->get_name(),
            ( '' === $plan['folder'] ? '' : $plan['folder'] . ':' ) . $plan['rel'],
            null === $plan['before'] ? 'create' : ( null === $plan['after'] ? 'delete' : 'update' ),
            self::state( $plan['rel'], $plan['before'] ),
            array_merge(
                self::state( $plan['rel'], $plan['after'] ),
                array(
                    'action' => $plan['action'],
                    'backup' => Backups::option_name( $plan['key'] ),
                    'note'   => ( '' === $plan['folder'] ? 'A file under wp-content.' : sprintf( 'A file in the listed folder "%s".', $plan['folder'] ) ) . ' Undo is this tool\'s revert for the path while its saved copy (the option named in backup) is the one from this change.',
                )
            )
        );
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
            $plans = $this->plans( $arguments );
        } catch ( \InvalidArgumentException | \RuntimeException $e ) {
            return 'This call will be refused: ' . Detailed_Runtime_Error::whole_text( $e );
        }
        if ( self::sent( $arguments, 'files' ) ) {
            return self::describe_list( $plans );
        }
        $plan  = $plans[0];
        $now   = null === $plan['before'] ? 'the file does not exist' : 'the file is ' . Preview::measure( $plan['before'] );
        $where = '' === $plan['folder'] ? 'wp-content/' . $plan['rel'] : sprintf( '%1$s in the listed folder "%2$s"', $plan['rel'], $plan['folder'] );
        $lines = array( sprintf( 'Action: %1$s %2$s', $plan['action'], $where ), 'Now: ' . $now . '.' );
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

    private static function describe_list( array $plans ): string {
        $new      = 0;
        $replaced = 0;
        $bytes    = 0;
        $folders  = array();
        foreach ( $plans as $plan ) {
            $new      += null === $plan['before'] ? 1 : 0;
            $replaced += null !== $plan['before'] && $plan['before'] !== $plan['after'] ? 1 : 0;
            $bytes    += strlen( (string) $plan['after'] );
            foreach ( $plan['make'] as $folder ) {
                $folders[ substr( $folder, strlen( $plan['abs'] ) - strlen( $plan['rel'] ) ) ] = true;
            }
        }
        $lines = array( sprintf( 'Action: write %1$d files under wp-content, %2$s bytes together: %3$d new, %4$d replaced, %5$d already as asked.', count( $plans ), number_format( $bytes ), $new, $replaced, count( $plans ) - $new - $replaced ) );
        if ( 0 === $new + $replaced ) {
            $lines[] = 'Result: nothing changes; every file already is as asked.';
            return implode( "\n", $lines );
        }
        if ( array() !== $folders ) {
            $lines[] = 'Folders created: ' . implode( ', ', array_keys( $folders ) ) . '.';
        }
        $lines[] = 'Result: all of them are written, or none. Each is shown in full below, a replaced one compared with the file as it is now.';
        $lines[] = 'After saving, the front page is requested once; if it answers with an error every file is put back as it is now.';
        return implode( "\n", $lines );
    }

    public function approval_details( array $arguments ): array {
        $action = $arguments['action'] ?? null;
        $path   = isset( $arguments['path'] ) && is_string( $arguments['path'] ) ? $arguments['path'] : '';
        if ( isset( $arguments['folder'] ) && is_string( $arguments['folder'] ) && '' !== $arguments['folder'] ) {
            $path .= sprintf( ' (listed folder "%s")', $arguments['folder'] );
        }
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
        try {
            $plans = $this->plans( $arguments );
        } catch ( \InvalidArgumentException | \RuntimeException $e ) {
            $plans = array();
        }
        if ( ! self::sent( $arguments, 'files' ) ) {
            $detail = array(
                'label' => sprintf( 'Content of %s', $path ),
                'after' => self::shown( $arguments['content'] ?? '' ),
            );
            if ( isset( $plans[0]['before'] ) ) {
                $detail['before'] = $plans[0]['before'];
            }
            return array( $detail );
        }
        if ( array() === $plans ) {
            return array(
                array(
                    'label' => 'files',
                    'after' => self::shown( $arguments['files'] ),
                ),
            );
        }
        $details = array();
        foreach ( $plans as $plan ) {
            $detail = array(
                'label' => sprintf( null === $plan['before'] ? 'New file %s' : ( $plan['before'] === $plan['after'] ? 'Already as asked: %s' : 'Replaces %s' ), $plan['rel'] ),
                'after' => (string) $plan['after'],
            );
            if ( null !== $plan['before'] && $plan['before'] !== $plan['after'] ) {
                $detail['before'] = $plan['before'];
            }
            $details[] = $detail;
        }
        return $details;
    }

    private static function shown( $value ): string {
        return is_string( $value ) ? $value : (string) \wp_json_encode( $value );
    }
}
