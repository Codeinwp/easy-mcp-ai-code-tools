<?php
namespace Easy_MCP_AI_Code_Tools\Tools;

use Easy_MCP_AI\Tools\Privileged_Tool;
use Easy_MCP_AI_Code_Tools\Preview;
use Easy_MCP_AI_Code_Tools\Sql\Classifier;
use Easy_MCP_AI_Code_Tools\Sql\Runner;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Sql_Run extends Privileged_Tool {

    const DEFAULT_ROWS = 100;

    const MAX_ROWS = 1000;

    const TABLE_CHANGES = array( 'CREATE', 'ALTER', 'DROP', 'TRUNCATE', 'RENAME' );

    const DRY_RUN_NOTE = 'Dry run: the statement ran inside a transaction that was rolled back, so nothing was written.';

    const OTHER_NOTE = 'The statement ran. It is not an INSERT, UPDATE, DELETE or REPLACE, so the rows it changed, if any, were not counted.';

    private $runner;

    private $previews = array();

    private $classified = array();

    public function __construct( ?Runner $runner = null ) {
        $this->runner = $runner;
    }

    public function get_name() {
        return 'wp_privileged_sql_run';
    }

    public function get_privileged_group() {
        return 'sql';
    }

    public function get_description() {
        return 'Run one SQL statement on the site\'s database, one statement per call. A read (SELECT, SHOW, DESCRIBE, EXPLAIN, WITH) returns `columns` and `rows` and never waits for approval; any other statement, and a read that writes, locks or waits (INTO, FOR UPDATE, SLEEP, GET_LOCK and the like), follows the site\'s approval setting and returns `rows_affected` and `changed`. '
            . 'Every statement is allowed, on any table, and the audit log keeps it as sent; writes to the users tables and to this plugin\'s own tables are not in change history. '
            . '`dry_run` true previews an INSERT, UPDATE, DELETE or REPLACE: it runs in a transaction that is rolled back and reports the rows it would affect. A table change (CREATE, ALTER, DROP, TRUNCATE, RENAME) has no dry run and no undo.';
    }

    public function get_input_schema() {
        return array(
            'type'       => 'object',
            'properties' => array(
                'sql'      => array(
                    'type'        => 'string',
                    'description' => 'One SQL statement, with the site\'s own table names (SHOW TABLES lists them). A closing semicolon is allowed; a second statement is refused.',
                ),
                'dry_run'  => array(
                    'type'        => 'boolean',
                    'description' => 'For an INSERT, UPDATE, DELETE or REPLACE: run it in a transaction, report rows_affected and roll it back. Refused for a table change and for a table that is not InnoDB. Default false.',
                    'default'     => false,
                ),
                'max_rows' => array(
                    'type'        => 'integer',
                    'description' => 'Rows to return, 1 to 1000. Default 100; `truncated` is true when the statement returned more. A reply over 64 KB is cut, so select only the columns you need.',
                    'minimum'     => 1,
                    'maximum'     => self::MAX_ROWS,
                    'default'     => self::DEFAULT_ROWS,
                ),
            ),
            'required'   => array( 'sql' ),
        );
    }

    public function get_argument_targets( array $arguments ): array {
        return array(
            'sql'      => 'own',
            'max_rows' => 'own',
        );
    }

    protected function is_status_read( array $arguments ) {
        try {
            return Classifier::READ === $this->classification( $arguments )['kind'];
        } catch ( \InvalidArgumentException $e ) {
            return false;
        }
    }

    public function approval_refusal( array $arguments ): ?string {
        try {
            $this->plan( $arguments );
        } catch ( \InvalidArgumentException $e ) {
            return $e->getMessage();
        }
        return null;
    }

    public function approval_details( array $arguments ): array {
        if ( ! isset( $arguments['sql'] ) || ! is_string( $arguments['sql'] ) || '' === trim( $arguments['sql'] ) ) {
            return array();
        }
        return array(
            array(
                'label' => 'SQL statement',
                'after' => $arguments['sql'],
            ),
        );
    }

    protected function describe_payload( array $arguments ) {
        try {
            $classification = $this->classification( $arguments );
            $dry_run        = self::boolean_arg( $arguments, 'dry_run', false, 'Nothing was run.' );
        } catch ( \InvalidArgumentException $e ) {
            return 'Invalid arguments: ' . $e->getMessage();
        }
        $lines = array( self::kind_line( $classification ) );
        if ( Classifier::READ !== $classification['kind'] ) {
            $lines[] = $dry_run
                ? 'Mode: dry run. The statement runs in a transaction that is rolled back; approving this call writes nothing.'
                : 'Mode: live. The statement runs as sent; there is no undo.';
            $lines[] = $this->preview( $classification );
        }
        $lines[] = 'The statement (' . Preview::measure( (string) $arguments['sql'] ) . ') is shown in full below.';
        return implode( "\n", $lines );
    }

    private static function kind_line( array $classification ): string {
        $keyword = '' === $classification['keyword'] ? '' : ' (' . $classification['keyword'] . ')';
        if ( Classifier::READ === $classification['kind'] ) {
            return 'Kind: read' . $keyword . '. It runs in a read-only transaction and returns rows.';
        }
        if ( Classifier::ROW_CHANGE === $classification['kind'] ) {
            return 'Kind: row change' . $keyword . '.';
        }
        $kind = in_array( $classification['keyword'], self::TABLE_CHANGES, true ) ? 'table change' : 'other statement';
        return rtrim( 'Kind: ' . $kind . $keyword . '. ' . $classification['note'] );
    }

    private function preview( array $classification ): string {
        $key = $classification['statement'];
        if ( isset( $this->previews[ $key ] ) ) {
            return $this->previews[ $key ];
        }
        $reason = $this->runner()->no_dry_run_reason( $classification );
        if ( null !== $reason ) {
            $line = 'No dry run: ' . $reason . '.';
        } else {
            try {
                $rows = $this->runner()->dry_run( $classification['statement'] );
                $line = sprintf( 'Dry run: it would affect %d row(s). It ran in a transaction that was rolled back.', $rows );
            } catch ( \RuntimeException $e ) {
                $line = 'The dry run failed, so the rows it would affect are not known: ' . $e->getMessage() . ' The call can still be approved.';
            }
        }
        $this->previews[ $key ] = $line;
        return $line;
    }

    protected function run( array $arguments ) {
        try {
            return $this->run_plan( $this->plan( $arguments ) );
        } finally {
            $this->classified = array();
            $this->previews   = array();
        }
    }

    private function run_plan( array $plan ): array {
        $classification = $plan['classification'];
        $kind           = $classification['kind'];

        if ( Classifier::READ === $kind ) {
            return array( 'kind' => $kind ) + $this->runner()->read( $classification['statement'], $plan['max_rows'] );
        }
        if ( $plan['dry_run'] ) {
            return array(
                'kind'          => $kind,
                'dry_run'       => true,
                'rows_affected' => $this->runner()->dry_run( $classification['statement'] ),
                'changed'       => false,
                'note'          => self::DRY_RUN_NOTE,
            );
        }
        $done = $this->runner()->write( $classification['statement'], $plan['max_rows'] );
        if ( Classifier::ROW_CHANGE === $kind ) {
            return array(
                'kind'          => $kind,
                'rows_affected' => $done['rows_affected'],
                'changed'       => $done['rows_affected'] > 0,
            );
        }
        $out = array(
            'kind'    => $kind,
            'changed' => true,
            'note'    => ltrim( $classification['note'] . ' ' . self::OTHER_NOTE ),
        );
        return null === $done['result'] ? $out : $out + $done['result'];
    }

    private function plan( array $arguments ): array {
        $classification = $this->classification( $arguments );
        $max_rows       = self::max_rows( $arguments );
        $dry_run        = self::boolean_arg( $arguments, 'dry_run', false, 'Nothing was run.' );
        if ( $dry_run && Classifier::READ !== $classification['kind'] ) {
            $reason = $this->runner()->no_dry_run_reason( $classification );
            if ( null !== $reason ) {
                throw new \InvalidArgumentException( sprintf( 'There is no dry run for this statement: %s. Nothing was run; to run it, send it without dry_run.', $reason ) );
            }
        }
        return array(
            'classification' => $classification,
            'dry_run'        => $dry_run,
            'max_rows'       => $max_rows,
        );
    }

    private function classification( array $arguments ): array {
        if ( ! isset( $arguments['sql'] ) || ! is_string( $arguments['sql'] ) ) {
            throw new \InvalidArgumentException( Classifier::EMPTY_STATEMENT );
        }
        $sql = $arguments['sql'];
        if ( isset( $this->classified[ $sql ] ) ) {
            return $this->classified[ $sql ];
        }
        $classification = Classifier::classify( $sql );
        if ( null !== $classification['refusal'] ) {
            throw new \InvalidArgumentException( $classification['refusal'] );
        }
        if ( Classifier::READ === $classification['kind'] && array() !== $classification['calls'] ) {
            $stored = $this->runner()->stored_functions( $classification['calls'] );
            if ( array() !== $stored ) {
                $classification['kind'] = Classifier::OTHER;
                $classification['note'] = null === $stored
                    ? 'Treated as a write, not a read: the database could not say whether the functions it calls are stored functions.'
                    : 'Treated as a write, not a read: it calls the stored function ' . implode( ', ', $stored ) . ', which may change data.';
            }
        }
        $this->classified[ $sql ] = $classification;
        return $classification;
    }

    private static function max_rows( array $arguments ): int {
        if ( ! isset( $arguments['max_rows'] ) ) {
            return self::DEFAULT_ROWS;
        }
        $value = $arguments['max_rows'];
        if ( ! is_numeric( $value ) || (float) $value !== (float) (int) $value || (int) $value < 1 || (int) $value > self::MAX_ROWS ) {
            throw new \InvalidArgumentException( sprintf( 'max_rows must be a whole number from 1 to %d. Nothing was run.', self::MAX_ROWS ) );
        }
        return (int) $value;
    }

    private function runner(): Runner {
        if ( null === $this->runner ) {
            global $wpdb;
            $this->runner = new Runner( $wpdb );
        }
        return $this->runner;
    }
}
