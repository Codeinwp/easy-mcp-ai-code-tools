<?php

/*
 * This file is part of Psy Shell.
 *
 * (c) 2012-2026 Justin Hileman
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace Easy_MCP_AI_Code_Tools\Vendor\Psy\Completion\Source;

use Easy_MCP_AI_Code_Tools\Vendor\Psy\Completion\AnalysisResult;
use Easy_MCP_AI_Code_Tools\Vendor\Psy\Completion\CompletionKind;
use Easy_MCP_AI_Code_Tools\Vendor\Psy\Completion\SymbolCatalog;
/**
 * Namespace completion source.
 *
 * Provides completions for namespaces extracted from declared classes.
 */
class NamespaceSource implements SourceInterface
{
    private SymbolCatalog $catalog;
    public function __construct(?SymbolCatalog $catalog = null)
    {
        $this->catalog = $catalog ?? new SymbolCatalog();
    }
    /**
     * {@inheritdoc}
     */
    public function appliesToKind(int $kinds): bool
    {
        return ($kinds & CompletionKind::NAMESPACE) !== 0;
    }
    /**
     * {@inheritdoc}
     */
    public function getCompletions(AnalysisResult $analysis): array
    {
        $prefix = $analysis->prefix;
        $namespaces = $this->catalog->getNamespaces();
        // Filter by prefix (case-insensitive)
        $matches = [];
        $lowerPrefix = \strtolower($prefix);
        foreach ($namespaces as $namespace) {
            if ($lowerPrefix === '' || \strpos(\strtolower($namespace), $lowerPrefix) === 0) {
                $matches[] = $namespace;
            }
        }
        \sort($matches);
        return $matches;
    }
}
