<?php

declare (strict_types=1);
namespace Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Lexer\TokenEmulator;

use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\PhpVersion;
final class MatchTokenEmulator extends KeywordEmulator
{
    public function getPhpVersion(): PhpVersion
    {
        return PhpVersion::fromComponents(8, 0);
    }
    public function getKeywordString(): string
    {
        return 'match';
    }
    public function getKeywordToken(): int
    {
        return \T_MATCH;
    }
}
