<?php
namespace Easy_MCP_AI_Code_Tools\Sql;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Classifier {

    const READ = 'read';

    const ROW_CHANGE = 'row_change';

    const OTHER = 'other';

    const READ_KEYWORDS = array( 'SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN', 'WITH' );

    const ROW_KEYWORDS = array( 'INSERT', 'UPDATE', 'DELETE', 'REPLACE' );

    const FUNCTIONS = array(
        'SLEEP',
        'BENCHMARK',
        'GET_LOCK',
        'RELEASE_LOCK',
        'RELEASE_ALL_LOCKS',
        'LOAD_FILE',
        'NEXTVAL',
        'SETVAL',
        'MASTER_POS_WAIT',
        'MASTER_GTID_WAIT',
        'SOURCE_POS_WAIT',
        'WAIT_FOR_EXECUTED_GTID_SET',
    );

    const EMPTY_STATEMENT = 'sql is required: one SQL statement. Nothing was run.';

    const SECOND_STATEMENT = 'sql holds more than one statement, and this tool runs one statement per call. Nothing was run; send each statement in its own call.';

    const RUNNING_COMMENT = '/*!*/';

    const NAME = '(?:`\d+`|[A-Za-z0-9_$]+)';

    const MAX_CALLS = 60;

    public static function classify( string $sql ): array {
        $scan = self::scan( $sql );
        $body = trim( null === $scan['end_masked'] ? $scan['masked'] : substr( $scan['masked'], 0, $scan['end_masked'] ) );
        $out  = array(
            'kind'      => self::OTHER,
            'keyword'   => '',
            'statement' => '',
            'note'      => '',
            'table'     => null,
            'calls'     => array(),
            'refusal'   => null,
        );
        if ( '' === $body || null === $scan['start'] ) {
            $out['refusal'] = self::EMPTY_STATEMENT;
            return $out;
        }
        $end              = null === $scan['end'] ? strlen( $sql ) : $scan['end'];
        $out['statement'] = rtrim( substr( $sql, $scan['start'], $end - $scan['start'] ) );
        if ( null !== $scan['end_masked'] && '' !== trim( substr( $scan['masked'], $scan['end_masked'] + 1 ) ) ) {
            $out['refusal'] = self::SECOND_STATEMENT;
            return $out;
        }
        if ( preg_match( '/^[\s(]*([A-Za-z_][A-Za-z0-9_$]*)/', $body, $m ) ) {
            $out['keyword'] = strtoupper( $m[1] );
        }
        if ( in_array( $out['keyword'], self::READ_KEYWORDS, true ) ) {
            $calls   = self::calls( $body, $scan['names'] );
            $blocker = self::read_blocker( $out['keyword'], $body, $scan, $calls );
            if ( '' === $blocker ) {
                $out['kind']  = self::READ;
                $out['calls'] = $calls;
            } else {
                $out['note'] = 'Treated as a write, not a read: ' . $blocker . '.';
            }
            return $out;
        }
        if ( in_array( $out['keyword'], self::ROW_KEYWORDS, true ) && preg_match( '/^(?:insert|delete|update|replace)\s/i', $out['statement'] ) ) {
            $out['kind']  = self::ROW_CHANGE;
            $out['calls'] = self::calls( $body, $scan['names'] );
            if ( ! $scan['runs'] && ! $scan['open'] && ! $scan['unsure'] ) {
                $out['table'] = self::table( $out['keyword'], $body, $scan['names'] );
            }
        }
        return $out;
    }

    private static function scan( string $sql ): array {
        $out    = array(
            'masked'     => '',
            'names'      => array(),
            'start'      => null,
            'end'        => null,
            'end_masked' => null,
            'runs'       => false,
            'open'       => false,
            'unsure'     => (bool) preg_match( '/\x00|[\x80-\xff][\\\\`]|--[\x80-\xff]/', $sql ),
        );
        $length = strlen( $sql );
        $i      = 0;
        while ( $i < $length ) {
            $char = $sql[ $i ];
            $next = $i + 1 < $length ? $sql[ $i + 1 ] : '';

            if ( '/' === $char && '*' === $next ) {
                $close = strpos( $sql, '*/', $i + 2 );
                $text  = false === $close ? substr( $sql, $i ) : substr( $sql, $i, $close + 2 - $i );
                if ( false === $close ) {
                    $out['open'] = true;
                }
                if ( preg_match( '~/\*(?:M?!|\+)~', $text ) ) {
                    $out['runs']    = true;
                    $out['start']   = null === $out['start'] ? $i : $out['start'];
                    $out['masked'] .= self::RUNNING_COMMENT;
                } else {
                    $out['masked'] .= ' ';
                }
                $i += strlen( $text );
                continue;
            }

            if ( '#' === $char || ( '-' === $char && '-' === $next && self::ends_dashes( $i + 2 < $length ? $sql[ $i + 2 ] : "\0" ) ) ) {
                $stop = strpos( $sql, "\n", $i );
                $text = false === $stop ? substr( $sql, $i ) : substr( $sql, $i, $stop - $i );
                if ( preg_match( '/\r(?!$)/', $text ) ) {
                    $out['unsure'] = true;
                }
                $out['masked'] .= ' ';
                $i             += strlen( $text );
                continue;
            }

            if ( "'" === $char || '"' === $char || '`' === $char ) {
                $out['start'] = null === $out['start'] ? $i : $out['start'];
                $quoted       = self::quoted( $sql, $i, $char );
                if ( $quoted['open'] ) {
                    $out['open'] = true;
                }
                if ( $quoted['unsure'] ) {
                    $out['unsure'] = true;
                }
                if ( "'" === $char ) {
                    $out['masked'] .= "''";
                } else {
                    $out['masked'] .= $char . count( $out['names'] ) . $char;
                    $out['names'][] = $quoted['text'];
                }
                $i = $quoted['after'];
                continue;
            }

            if ( ';' === $char && null === $out['end'] ) {
                $out['end']        = $i;
                $out['end_masked'] = strlen( $out['masked'] );
            }
            if ( null === $out['start'] && false === strpos( " \t\n\r\x0B\x0C", $char ) ) {
                $out['start'] = $i;
            }
            $out['masked'] .= $char;
            ++$i;
        }
        return $out;
    }

    private static function ends_dashes( string $char ): bool {
        $byte = ord( $char );
        return $byte <= 32 || 127 === $byte;
    }

    private static function quoted( string $sql, int $from, string $quote ): array {
        $length = strlen( $sql );
        $text   = '';
        $unsure = false;
        $i      = $from + 1;
        while ( $i < $length ) {
            $char = $sql[ $i ];
            if ( '\\' === $char && '`' !== $quote ) {
                $unsure = $unsure || ( $i + 1 < $length && $quote === $sql[ $i + 1 ] );
                $text  .= substr( $sql, $i, 2 );
                $i     += 2;
                continue;
            }
            if ( $quote === $char ) {
                if ( $i + 1 < $length && $quote === $sql[ $i + 1 ] ) {
                    $text .= $quote;
                    $i    += 2;
                    continue;
                }
                return array(
                    'text'   => $text,
                    'after'  => $i + 1,
                    'open'   => false,
                    'unsure' => $unsure,
                );
            }
            $text .= $char;
            ++$i;
        }
        return array(
            'text'   => $text,
            'after'  => $length,
            'open'   => true,
            'unsure' => $unsure,
        );
    }

    private static function read_blocker( string $keyword, string $body, array $scan, array $calls ): string {
        if ( $scan['runs'] ) {
            return 'it holds a comment the server runs (one that opens with /*! or /*M!, or an optimizer hint, /*+)';
        }
        if ( $scan['open'] ) {
            return 'a quote or a comment in it is not closed';
        }
        if ( $scan['unsure'] ) {
            return 'its text reads differently under another server setting (a backslash before a quote, a NUL byte, or a non-ASCII character next to a backslash, backtick or `--`); write a quote inside a string as two quotes';
        }
        if ( preg_match( '/\bINTO\b/i', $body ) ) {
            return 'it has INTO';
        }
        if ( preg_match( '/\bFOR\s+(?:UPDATE|SHARE)\b|\bLOCK\s+IN\s+SHARE\s+MODE\b/i', $body ) ) {
            return 'it locks rows (FOR UPDATE, FOR SHARE or LOCK IN SHARE MODE)';
        }
        if ( preg_match( '/"\d+"\s*\(/', $body ) ) {
            return 'it calls a double-quoted name, which some server settings read as a function';
        }
        foreach ( $calls as $name ) {
            if ( in_array( $name, self::FUNCTIONS, true ) ) {
                return 'it calls ' . $name;
            }
        }
        if ( count( $calls ) > self::MAX_CALLS ) {
            return 'it calls more functions than a read is checked for';
        }
        if ( preg_match( '/\b(?:NEXT|PREVIOUS)\s+VALUE\s+FOR\b/i', $body ) ) {
            return 'it reads or moves a sequence (NEXT VALUE FOR, PREVIOUS VALUE FOR)';
        }
        if ( 'WITH' === $keyword && preg_match( '/\b(UPDATE|DELETE)\b|\b(INSERT|REPLACE)\b(?!\s*\()/i', $body, $m ) ) {
            return 'it holds ' . strtoupper( '' !== $m[1] ? $m[1] : $m[2] );
        }
        if ( in_array( $keyword, array( 'EXPLAIN', 'DESCRIBE', 'DESC' ), true ) && preg_match( '/\bANALYZE\b/i', $body ) ) {
            return 'ANALYZE runs the statement it explains';
        }
        return '';
    }

    private static function calls( string $body, array $names ): array {
        preg_match_all( '/(?:[`"](\d+)[`"]|(?<![A-Za-z0-9_$\x80-\xff])([A-Za-z0-9_$\x80-\xff]+))\s*\(/', $body, $found, PREG_SET_ORDER );
        $calls = array();
        foreach ( $found as $call ) {
            $calls[ strtoupper( '' !== $call[1] ? $names[ (int) $call[1] ] : $call[2] ) ] = true;
        }
        return array_map( 'strval', array_keys( $calls ) );
    }

    private static function table( string $keyword, string $body, array $names ): ?array {
        $table = '(' . self::NAME . ')(?:\s*\.\s*(' . self::NAME . '))?';
        switch ( $keyword ) {
            case 'UPDATE':
                $pattern = '/^UPDATE\s+(?:(?:LOW_PRIORITY|IGNORE)\s+)*+' . $table . '(?:\s+(?:AS\s+)?' . self::NAME . ')?\s+SET\b/i';
                break;
            case 'DELETE':
                $pattern = '/^DELETE\s+(?:(?:LOW_PRIORITY|QUICK|IGNORE)\s+)*+FROM\s+' . $table . '\s*(?:$|(?:WHERE|ORDER|LIMIT|RETURNING)\b)/i';
                break;
            default:
                $pattern = '/^(?:INSERT|REPLACE)\s+(?:(?:LOW_PRIORITY|DELAYED|HIGH_PRIORITY|IGNORE)\s+)*+(?:INTO\s+)?+' . $table . '(?=[\s(]|$)/i';
        }
        if ( ! preg_match( $pattern, $body, $m ) ) {
            return null;
        }
        $first  = self::name( $m[1], $names );
        $second = isset( $m[2] ) && '' !== $m[2] ? self::name( $m[2], $names ) : null;
        return array(
            'schema' => null === $second ? '' : $first,
            'name'   => null === $second ? $first : $second,
        );
    }

    private static function name( string $token, array $names ): string {
        return '`' === $token[0] ? $names[ (int) trim( $token, '`' ) ] : $token;
    }
}
