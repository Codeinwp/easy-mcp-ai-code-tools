<?php

declare (strict_types=1);
namespace Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Expr\BinaryOp;

use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Expr\BinaryOp;
class GreaterOrEqual extends BinaryOp
{
    public function getOperatorSigil(): string
    {
        return '>=';
    }
    public function getType(): string
    {
        return 'Expr_BinaryOp_GreaterOrEqual';
    }
}
