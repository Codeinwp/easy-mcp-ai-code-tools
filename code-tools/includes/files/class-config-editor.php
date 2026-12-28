<?php
namespace Easy_MCP_AI_Code_Tools\Files;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class Config_Editor {

    const NAMES = array( 'WP_DEBUG', 'WP_DEBUG_LOG', 'WP_DEBUG_DISPLAY' );

    const ANCHOR = "That's all, stop editing!";

    const SETTINGS_FILE = 'wp-settings.php';

    public static function defines( string $source ): array {
        return self::found( self::tokens( $source ), $source );
    }

    public static function one( array $defines, string $name ): ?array {
        $found = $defines[ $name ] ?? array();
        $later = array_slice( $found, 1 );
        if ( array() !== $later && $found[0]['top'] && array() === array_filter( $later, static fn( array $define ): bool => ! $define['guarded'] ) ) {
            $found = array( $found[0] );
        }
        if ( count( $found ) > 1 ) {
            throw new \RuntimeException( sprintf( '%1$s is defined %2$d times in wp-config.php (lines %3$s), and PHP keeps only the first, so this tool does not choose one. Leave one define of it in the file. Nothing was changed.', $name, count( $found ), implode( ', ', array_column( $found, 'line' ) ) ) );
        }
        if ( array() !== $found && ! $found[0]['plain'] ) {
            throw new \RuntimeException( sprintf( 'wp-config.php works out the value of %1$s on line %2$d instead of stating it (%3$s), and this tool does not rewrite that. Change it where that value comes from. Nothing was changed.', $name, $found[0]['line'], $found[0]['statement'] ) );
        }
        return $found[0] ?? null;
    }

    public static function with( string $source, array $values ): array {
        $tokens  = self::tokens( $source );
        $defines = self::found( $tokens, $source );
        $lines   = array();
        $edits   = array();
        $added   = '';
        $eol     = false === strpos( $source, "\r\n" ) ? "\n" : "\r\n";
        foreach ( $values as $name => $value ) {
            $word   = $value ? 'true' : 'false';
            $define = self::one( $defines, $name );
            if ( null === $define ) {
                $statement      = sprintf( "define( '%s', %s );", $name, $word );
                $added         .= $statement . $eol;
                $lines[ $name ] = array(
                    'line'   => null,
                    'before' => null,
                    'after'  => $statement,
                );
                continue;
            }
            $edits[ $define['from'] ] = array( $define['to'], $word );
            $lines[ $name ]           = array(
                'line'   => $define['line'],
                'before' => $define['statement'],
                'after'  => substr( $source, $define['start'], $define['from'] - $define['start'] ) . $word . substr( $source, $define['to'], $define['stop'] - $define['to'] ) . ';',
            );
        }
        if ( '' !== $added ) {
            $place           = self::place( $tokens );
            $edits[ $place ] = array( $place, $added );
        }
        krsort( $edits );
        foreach ( $edits as $from => $edit ) {
            $source = substr( $source, 0, $from ) . $edit[1] . substr( $source, $edit[0] );
        }
        return array(
            'source' => $source,
            'lines'  => $lines,
        );
    }

    private static function tokens( string $source ): array {
        $tokens = array();
        $offset = 0;
        $line   = 1;
        foreach ( token_get_all( $source, TOKEN_PARSE ) as $token ) {
            $text     = is_array( $token ) ? $token[1] : $token;
            $tokens[] = array(
                'id'     => is_array( $token ) ? $token[0] : null,
                'text'   => $text,
                'offset' => $offset,
                'line'   => $line,
            );
            $offset  += strlen( $text );
            $line    += substr_count( $text, "\n" );
        }
        return $tokens;
    }

    private static function found( array $tokens, string $source ): array {
        $defines = array_fill_keys( self::NAMES, array() );
        $depth   = 0;
        foreach ( $tokens as $at => $token ) {
            $top    = 0 === $depth;
            $depth += self::opens( $token ) - self::closes( $token );
            if ( ! self::is_define( $tokens, $at ) ) {
                continue;
            }
            $open = self::next( $tokens, $at );
            $name = null === $open ? null : self::next( $tokens, $open );
            $sep  = null === $name ? null : self::next( $tokens, $name );
            if ( null === $sep || '(' !== $tokens[ $open ]['text'] || T_CONSTANT_ENCAPSED_STRING !== $tokens[ $name ]['id'] || ',' !== $tokens[ $sep ]['text'] ) {
                continue;
            }
            if ( ')' === $tokens[ (int) self::next( $tokens, $sep ) ]['text'] ) {
                continue;
            }
            $constant = substr( $tokens[ $name ]['text'], 1, -1 );
            if ( ! in_array( $constant, self::NAMES, true ) ) {
                continue;
            }
            $defines[ $constant ][] = self::define_at( $tokens, $source, $at, $sep ) + array(
                'top'     => $top && self::starts_statement( $tokens, self::name_start( $tokens, $at ) ),
                'guarded' => self::is_guarded( $tokens, $at, $constant ),
            );
        }
        return $defines;
    }

    private static function is_guarded( array $tokens, int $at, string $name ): bool {
        $i = self::previous( $tokens, self::name_start( $tokens, $at ) );
        if ( null !== $i && null === $tokens[ $i ]['id'] && '{' === $tokens[ $i ]['text'] ) {
            $i = self::previous( $tokens, $i );
        }
        foreach ( array( ')', ')', "'" . $name, '(', 'defined', '!', '(', 'if' ) as $want ) {
            if ( null === $i || self::word( $tokens[ $i ] ) !== $want ) {
                return false;
            }
            $i = self::previous( $tokens, self::name_start( $tokens, $i ) );
        }
        return true;
    }

    private static function name_start( array $tokens, int $at ): int {
        $before = self::previous( $tokens, $at );
        return null !== $before && T_NS_SEPARATOR === $tokens[ $before ]['id'] ? $before : $at;
    }

    private static function word( array $token ): string {
        if ( T_CONSTANT_ENCAPSED_STRING === $token['id'] ) {
            return "'" . substr( $token['text'], 1, -1 );
        }
        return null === $token['id'] ? $token['text'] : strtolower( ltrim( $token['text'], '\\' ) );
    }

    private static function is_define( array $tokens, int $at ): bool {
        $token = $tokens[ $at ];
        $qualified = defined( 'T_NAME_FULLY_QUALIFIED' ) && constant( 'T_NAME_FULLY_QUALIFIED' ) === $token['id'];
        if ( ( T_STRING !== $token['id'] && ! $qualified ) || 'define' !== strtolower( ltrim( $token['text'], '\\' ) ) ) {
            return false;
        }
        $start = self::name_start( $tokens, $at );
        $before = (int) self::previous( $tokens, $start );
        if ( $start !== $at && in_array( $tokens[ $before ]['id'], array( T_STRING, T_NAMESPACE ), true ) ) {
            return false;
        }
        $not_a_call = array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_NEW );
        if ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) ) {
            $not_a_call[] = constant( 'T_NULLSAFE_OBJECT_OPERATOR' );
        }
        return ! in_array( $tokens[ $before ]['id'], $not_a_call, true );
    }

    private static function define_at( array $tokens, string $source, int $at, int $sep ): array {
        $depth = 0;
        $value = array();
        $end   = $sep;
        for ( $i = $sep + 1, $count = count( $tokens ); $i < $count; $i++ ) {
            $text = $tokens[ $i ]['text'];
            if ( 0 === $depth && ( ',' === $text || ')' === $text ) && null === $tokens[ $i ]['id'] ) {
                break;
            }
            $depth += self::opens( $tokens[ $i ] ) - self::closes( $tokens[ $i ] );
            if ( ! self::is_blank( $tokens[ $i ] ) ) {
                $value[] = $i;
            }
            $end = $i;
        }
        $close = $end + 1;
        for ( $depth = 0, $count = count( $tokens ); $close < $count; $close++ ) {
            if ( 0 === $depth && ')' === $tokens[ $close ]['text'] && null === $tokens[ $close ]['id'] ) {
                break;
            }
            $depth += self::opens( $tokens[ $close ] ) - self::closes( $tokens[ $close ] );
        }
        $last  = $tokens[ end( $value ) ];
        $from  = $tokens[ $value[0] ]['offset'];
        $to    = $last['offset'] + strlen( $last['text'] );
        $plain = 1 === count( $value ) ? self::plain_value( $tokens[ $value[0] ] ) : null;
        $start = $tokens[ $at ]['offset'];
        $stop  = isset( $tokens[ $close ] ) ? $tokens[ $close ]['offset'] + 1 : strlen( $source );
        return array(
            'line'      => $tokens[ $at ]['line'],
            'plain'     => null !== $plain,
            'value'     => null === $plain ? null : $plain[0],
            'start'     => $start,
            'from'      => $from,
            'to'        => $to,
            'stop'      => $stop,
            'statement' => substr( $source, $start, $stop - $start ) . ';',
        );
    }

    private static function plain_value( array $token ): ?array {
        $text = $token['text'];
        if ( T_STRING === $token['id'] && in_array( strtolower( $text ), array( 'true', 'false', 'null' ), true ) ) {
            return array( 'null' === strtolower( $text ) ? null : 'true' === strtolower( $text ) );
        }
        if ( T_LNUMBER === $token['id'] && 1 === preg_match( '/\A(?:0|[1-9]\d*)\z/', $text ) ) {
            return array( (int) $text );
        }
        if ( T_CONSTANT_ENCAPSED_STRING === $token['id'] ) {
            $inner = substr( $text, 1, -1 );
            return array( "'" === $text[0] ? str_replace( array( '\\\\', "\\'" ), array( '\\', "'" ), $inner ) : stripcslashes( $inner ) );
        }
        return null;
    }

    private static function place( array $tokens ): int {
        $loader = null;
        $depth  = 0;
        foreach ( $tokens as $at => $token ) {
            $starts = 0 === $depth && self::starts_statement( $tokens, $at );
            if ( $starts && T_COMMENT === $token['id'] && false !== strpos( $token['text'], self::ANCHOR ) ) {
                return $loader ?? $token['offset'];
            }
            if ( $starts && null === $loader && in_array( $token['id'], array( T_REQUIRE_ONCE, T_REQUIRE, T_INCLUDE_ONCE, T_INCLUDE ), true ) && self::loads_settings( $tokens, $at ) ) {
                $loader = $token['offset'];
            }
            $depth += self::opens( $token ) - self::closes( $token );
        }
        if ( null === $loader ) {
            throw new \RuntimeException( sprintf( 'wp-config.php has no place this tool adds a constant at: neither the comment "/* %1$s */" nor a statement of its own that loads %2$s. Add the define to the file by hand, above the line that loads %2$s. Nothing was changed.', self::ANCHOR, self::SETTINGS_FILE ) );
        }
        return $loader;
    }

    private static function starts_statement( array $tokens, int $at ): bool {
        $before = self::previous( $tokens, $at );
        return null !== $before && ( T_OPEN_TAG === $tokens[ $before ]['id'] || ( null === $tokens[ $before ]['id'] && in_array( $tokens[ $before ]['text'], array( ';', '}' ), true ) ) );
    }

    private static function loads_settings( array $tokens, int $at ): bool {
        for ( $i = $at + 1, $count = count( $tokens ); $i < $count && ';' !== $tokens[ $i ]['text']; $i++ ) {
            if ( T_CONSTANT_ENCAPSED_STRING === $tokens[ $i ]['id'] && 1 === preg_match( '#(?:\A|/)' . preg_quote( self::SETTINGS_FILE, '#' ) . '\z#', substr( $tokens[ $i ]['text'], 1, -1 ) ) ) {
                return true;
            }
        }
        return false;
    }

    private static function next( array $tokens, int $at ): ?int {
        for ( $i = $at + 1, $count = count( $tokens ); $i < $count; $i++ ) {
            if ( ! self::is_blank( $tokens[ $i ] ) ) {
                return $i;
            }
        }
        return null;
    }

    private static function previous( array $tokens, int $at ): ?int {
        for ( $i = $at - 1; $i >= 0; $i-- ) {
            if ( ! self::is_blank( $tokens[ $i ] ) ) {
                return $i;
            }
        }
        return null;
    }

    private static function is_blank( array $token ): bool {
        return in_array( $token['id'], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true );
    }

    private static function opens( array $token ): int {
        $openers = array( T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES );
        if ( defined( 'T_ATTRIBUTE' ) ) {
            $openers[] = constant( 'T_ATTRIBUTE' );
        }
        return ( null === $token['id'] && in_array( $token['text'], array( '(', '[', '{' ), true ) ) || in_array( $token['id'], $openers, true ) ? 1 : 0;
    }

    private static function closes( array $token ): int {
        return null === $token['id'] && in_array( $token['text'], array( ')', ']', '}' ), true ) ? 1 : 0;
    }
}
