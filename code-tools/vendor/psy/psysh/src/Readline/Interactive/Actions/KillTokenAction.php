<?php

/*
 * This file is part of Psy Shell.
 *
 * (c) 2012-2026 Justin Hileman
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Easy_MCP_AI_Code_Tools\Vendor\Psy\Readline\Interactive\Actions;

use Easy_MCP_AI_Code_Tools\Vendor\Psy\Readline\Interactive\Input\Buffer;
use Easy_MCP_AI_Code_Tools\Vendor\Psy\Readline\Interactive\Readline;
use Easy_MCP_AI_Code_Tools\Vendor\Psy\Readline\Interactive\Terminal;
/**
 * Delete backward by PHP token (kill previous token).
 *
 * Provides semantic, token-based deletion that understands PHP syntax.
 * Deletes the previous token (variables, operators, method names, etc.)
 * instead of generic words.
 */
class KillTokenAction implements ActionInterface
{
    /**
     * {@inheritdoc}
     */
    public function execute(Buffer $buffer, Terminal $terminal, Readline $readline): bool
    {
        $buffer->deletePreviousToken();
        return \true;
    }
    /**
     * {@inheritdoc}
     */
    public function getName(): string
    {
        return 'kill-token';
    }
}
