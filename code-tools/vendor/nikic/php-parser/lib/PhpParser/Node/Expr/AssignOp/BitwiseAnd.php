<?php

declare (strict_types=1);
namespace Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Expr\AssignOp;

use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Expr\AssignOp;
class BitwiseAnd extends AssignOp
{
    public function getType(): string
    {
        return 'Expr_AssignOp_BitwiseAnd';
    }
}
