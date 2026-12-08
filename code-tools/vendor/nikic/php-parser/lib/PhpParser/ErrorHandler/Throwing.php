<?php

declare (strict_types=1);
namespace Easy_MCP_AI_Code_Tools\Vendor\PhpParser\ErrorHandler;

use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Error;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\ErrorHandler;
/**
 * Error handler that handles all errors by throwing them.
 *
 * This is the default strategy used by all components.
 */
class Throwing implements ErrorHandler
{
    public function handleError(Error $error): void
    {
        throw $error;
    }
}
