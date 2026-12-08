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
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Expr\Closure;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Expr\ConstFetch;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Identifier;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\IntersectionType;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Name;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\NullableType;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Stmt\Function_;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\Stmt\Return_;
use Easy_MCP_AI_Code_Tools\Vendor\PhpParser\Node\UnionType;
use Easy_MCP_AI_Code_Tools\Vendor\Psy\Exception\FatalErrorException;
/**
 * Add runtime validation for return types.
 */
class ReturnTypePass extends CodeCleanerPass
{
    const MESSAGE = 'A function with return type must return a value';
    const NULLABLE_MESSAGE = 'A function with return type must return a value (did you mean "return null;" instead of "return;"?)';
    const VOID_MESSAGE = 'A void function must not return a value';
    const VOID_NULL_MESSAGE = 'A void function must not return a value (did you mean "return;" instead of "return null;"?)';
    const NULLABLE_VOID_MESSAGE = 'Void type cannot be nullable';
    private array $returnTypeStack = [];
    /**
     * {@inheritdoc}
     *
     * @return int|Node|null Replacement node (or special return value)
     */
    public function enterNode(Node $node)
    {
        if ($this->isFunctionNode($node)) {
            $this->returnTypeStack[] = \property_exists($node, 'returnType') ? $node->returnType : null;
            return null;
        }
        if (!empty($this->returnTypeStack) && $node instanceof Return_) {
            $expectedType = \end($this->returnTypeStack);
            if ($expectedType === null) {
                return null;
            }
            $msg = null;
            if ($this->typeName($expectedType) === 'void') {
                // Void functions
                if ($expectedType instanceof NullableType) {
                    $msg = self::NULLABLE_VOID_MESSAGE;
                } elseif ($node->expr instanceof ConstFetch && \strtolower($node->expr->name) === 'null') {
                    $msg = self::VOID_NULL_MESSAGE;
                } elseif ($node->expr !== null) {
                    $msg = self::VOID_MESSAGE;
                }
            } else if ($node->expr === null) {
                $msg = $expectedType instanceof NullableType ? self::NULLABLE_MESSAGE : self::MESSAGE;
            }
            if ($msg !== null) {
                throw new FatalErrorException($msg, 0, \E_ERROR, null, $node->getStartLine());
            }
        }
        return null;
    }
    /**
     * {@inheritdoc}
     *
     * @return int|Node|Node[]|null Replacement node (or special return value)
     */
    public function leaveNode(Node $node)
    {
        if (!empty($this->returnTypeStack) && $this->isFunctionNode($node)) {
            \array_pop($this->returnTypeStack);
        }
        return null;
    }
    private function isFunctionNode(Node $node): bool
    {
        return $node instanceof Function_ || $node instanceof Closure;
    }
    private function typeName(Node $node): string
    {
        if ($node instanceof UnionType) {
            return \implode('|', \array_map([$this, 'typeName'], $node->types));
        }
        if ($node instanceof IntersectionType) {
            return \implode('&', \array_map([$this, 'typeName'], $node->types));
        }
        if ($node instanceof NullableType) {
            return $this->typeName($node->type);
        }
        if ($node instanceof Identifier || $node instanceof Name) {
            return $node->toLowerString();
        }
        throw new \InvalidArgumentException('Unable to find type name');
    }
}
