<?php
namespace Easy_MCP_AI_Code_Tools\Sql;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Runner {

    const READ_SECONDS = 20;

    const TRANSACTIONAL_ENGINES = array( 'innodb' );

    const NOT_RUN = 'The statement was not run.';

    private $wpdb;

    public function __construct( $wpdb ) {
        $this->wpdb = $wpdb;
    }

    public function read( string $statement, int $max_rows ): array {
        $maria    = false !== stripos( (string) $this->wpdb->db_server_info(), 'MariaDB' );
        $variable = $maria ? 'max_statement_time' : 'max_execution_time';
        $limit    = $maria ? self::READ_SECONDS : self::READ_SECONDS * 1000;
        $previous = null;

        $retries = $this->hold_reconnect();
        try {
            $this->step( 'START TRANSACTION READ ONLY', self::NOT_RUN );
            try {
                $this->step( 'SELECT @@' . $variable . ' AS time_limit', self::NOT_RUN );
                $row   = isset( $this->wpdb->last_result[0] ) ? (array) $this->wpdb->last_result[0] : array();
                $value = $row['time_limit'] ?? null;
                if ( ! is_numeric( $value ) ) {
                    throw new \RuntimeException( sprintf( 'The database did not say what its statement time limit (%s) is, so a read cannot be given one. %s', $variable, self::NOT_RUN ) );
                }
                $previous = (string) $value;
                $this->step( 'SET SESSION ' . $variable . ' = ' . $limit, self::NOT_RUN );

                $this->send( $statement );
                return $this->result( $max_rows );
            } finally {
                if ( null !== $previous ) {
                    $this->query( 'SET SESSION ' . $variable . ' = ' . $previous );
                }
                $this->step( 'COMMIT', 'The read-only transaction may still be open on this request\'s connection.' );
            }
        } finally {
            $this->wpdb->reconnect_retries = $retries;
        }
    }

    public function stored_functions( array $names ): ?array {
        if ( array() === $names ) {
            return array();
        }
        $lookup = $this->wpdb->prepare(
            'SELECT DISTINCT UPPER(ROUTINE_NAME) AS name FROM information_schema.ROUTINES WHERE ROUTINE_TYPE = \'FUNCTION\' AND UPPER(ROUTINE_NAME) IN (' . implode( ', ', array_fill( 0, count( $names ), '%s' ) ) . ')',
            ...$names
        );
        if ( null !== $this->query( (string) $lookup ) ) {
            return null;
        }
        $found = array();
        foreach ( (array) $this->wpdb->last_result as $row ) {
            $found[] = (string) ( ( (array) $row )['name'] ?? '' );
        }
        return $found;
    }

    public function write( string $statement, int $max_rows ): array {
        $this->send( $statement );
        return array(
            'rows_affected' => (int) $this->wpdb->rows_affected,
            'result'        => empty( $this->wpdb->last_result ) ? null : $this->result( $max_rows ),
        );
    }

    public function no_dry_run_reason( array $classification ): ?string {
        if ( Classifier::ROW_CHANGE !== $classification['kind'] ) {
            return 'only an INSERT, UPDATE, DELETE or REPLACE can be rolled back, and a table change commits at once';
        }
        $table = $classification['table'];
        if ( null === $table ) {
            return 'the table it writes could not be read from the statement (it names several tables, or has a form this tool does not parse)';
        }
        $shown  = ( '' === $table['schema'] ? '' : $table['schema'] . '.' ) . $table['name'];
        $select = 'SELECT t.ENGINE AS engine, (SELECT COUNT(*) FROM information_schema.TRIGGERS g WHERE g.EVENT_OBJECT_SCHEMA = t.TABLE_SCHEMA AND g.EVENT_OBJECT_TABLE = t.TABLE_NAME) AS triggers FROM information_schema.TABLES t WHERE ';
        $lookup = '' === $table['schema']
            ? $this->wpdb->prepare( $select . 't.TABLE_SCHEMA = DATABASE() AND t.TABLE_NAME = %s', $table['name'] )
            : $this->wpdb->prepare( $select . 't.TABLE_SCHEMA = %s AND t.TABLE_NAME = %s', $table['schema'], $table['name'] );
        $error  = $this->query( (string) $lookup );
        if ( null !== $error ) {
            return sprintf( 'the storage engine of table %1$s could not be read (%2$s)', $shown, $error );
        }
        $found = (array) $this->wpdb->last_result;
        if ( array() === $found ) {
            return sprintf( 'table %s was not found in information_schema.TABLES, so its storage engine is not known', $shown );
        }
        foreach ( $found as $row ) {
            $row    = (array) $row;
            $engine = (string) ( $row['engine'] ?? '' );
            if ( ! in_array( strtolower( $engine ), self::TRANSACTIONAL_ENGINES, true ) ) {
                return '' === $engine
                    ? sprintf( '%s has no storage engine of its own (a view)', $shown )
                    : sprintf( 'table %1$s uses the %2$s storage engine, and only InnoDB is known to roll a change back', $shown, $engine );
            }
            if ( ! isset( $row['triggers'] ) || ! is_numeric( $row['triggers'] ) || (int) $row['triggers'] > 0 ) {
                return sprintf( 'table %s has triggers, and what a trigger writes may not be rolled back', $shown );
            }
        }
        $stored = $this->stored_functions( $classification['calls'] );
        if ( null === $stored ) {
            return 'the database could not say whether the functions it calls are stored functions';
        }
        if ( array() !== $stored ) {
            return sprintf( 'it calls the stored function %s, and what a stored function writes may not be rolled back', implode( ', ', $stored ) );
        }
        return null;
    }

    public function dry_run( string $statement ): int {
        $retries = $this->hold_reconnect();
        try {
            $this->step( 'START TRANSACTION', self::NOT_RUN );
            try {
                $this->send( $statement );
                return (int) $this->wpdb->rows_affected;
            } finally {
                $this->step( 'ROLLBACK', 'The dry run may not have been rolled back: read the table before you run the statement again.' );
            }
        } finally {
            $this->wpdb->reconnect_retries = $retries;
        }
    }

    private function hold_reconnect(): int {
        $retries                       = (int) $this->wpdb->reconnect_retries;
        $this->wpdb->reconnect_retries = 0;
        return $retries;
    }

    private function result( int $max_rows ): array {
        $all     = (array) $this->wpdb->last_result;
        $columns = array();
        $rows    = array();
        foreach ( array_slice( $all, 0, $max_rows ) as $row ) {
            $row = (array) $row;
            if ( array() === $columns ) {
                $columns = array_map( 'strval', array_keys( $row ) );
            }
            $rows[] = array_values( $row );
        }
        return array(
            'columns'   => $columns,
            'rows'      => $rows,
            'row_count' => count( $rows ),
            'truncated' => count( $all ) > $max_rows,
        );
    }

    private function send( string $sql ): void {
        $error = $this->query( $sql );
        if ( null !== $error ) {
            throw new \RuntimeException( sprintf( 'The database refused the statement: %s. Correct it and send it again.', $error ) );
        }
    }

    private function step( string $sql, string $consequence ): void {
        $error = $this->query( $sql );
        if ( null !== $error ) {
            throw new \RuntimeException( sprintf( 'The database refused `%1$s`, which this tool runs around a statement: %2$s. %3$s', $sql, $error, $consequence ) );
        }
    }

    private function query( string $sql ): ?string {
        $suppressed = $this->wpdb->suppress_errors( true );
        try {
            $result = $this->wpdb->query( $sql );
        } finally {
            $this->wpdb->suppress_errors( $suppressed );
        }
        $error = rtrim( trim( (string) $this->wpdb->last_error ), '.' );
        if ( false !== $result && '' === $error ) {
            return null;
        }
        return '' === $error ? 'no message came back' : $error;
    }
}
