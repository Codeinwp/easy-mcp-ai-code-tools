<?php

/*
 * This file is part of Psy Shell.
 *
 * (c) 2012-2026 Justin Hileman
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Easy_MCP_AI_Code_Tools\Vendor\Psy\CodeCleaner;

use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Arg;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Expr\Exit_;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Expr\StaticCall;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Name\FullyQualified as FullyQualifiedName;
use Easy_MCP_AI_Code_Tools\Vendor\Psy\Exception\BreakException;
class ExitPass extends CodeCleanerPass
{
    /**
     * Converts exit calls to BreakExceptions.
     *
     * @param \PhpParser\Node $node
     *
     * @return int|Node|Node[]|null Replacement node (or special return value)
     */
    public function leaveNode(Node $node)
    {
        if ($node instanceof Exit_) {
            $args = $node->expr ? [new Arg($node->expr)] : [];
            return new StaticCall(new FullyQualifiedName(BreakException::class), 'exitShell', $args);
        }
        return null;
    }
}
