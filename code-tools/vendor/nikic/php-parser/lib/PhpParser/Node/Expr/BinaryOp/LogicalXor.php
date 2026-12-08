<?php

declare (strict_types=1);
namespace Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Expr\BinaryOp;

use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Expr\BinaryOp;
class LogicalXor extends BinaryOp
{
    public function getOperatorSigil(): string
    {
        return 'xor';
    }
    public function getType(): string
    {
        return 'Expr_BinaryOp_LogicalXor';
    }
}
