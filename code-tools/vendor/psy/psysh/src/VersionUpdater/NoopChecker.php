<?php

/*
 * This file is part of Psy Shell.
 *
 * (c) 2012-2026 Justin Hileman
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Easy_MCP_AI_Code_Tools\Vendor\Psy\VersionUpdater;

use Easy_MCP_AI_Code_Tools\Vendor\Psy\Shell;
/**
 * A version checker stub which always thinks the current version is up to date.
 */
class NoopChecker implements Checker
{
    public function isLatest(): bool
    {
        return \true;
    }
    public function getLatest(): string
    {
        return Shell::VERSION;
    }
}
