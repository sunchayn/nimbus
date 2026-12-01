<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Ast\Queries;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use Sunchayn\Nimbus\Modules\Ast\Actions\GetConcreteValueFromAstExprAction;
use Sunchayn\Nimbus\Modules\Ast\ValueObjects\ArrayAstContextValue;
use Sunchayn\Nimbus\Modules\Ast\ValueObjects\ScalarAstContextValue;
use Sunchayn\Nimbus\Modules\Ast\ValueObjects\VariablesContext;

/**
 * Provides high-level AST queries over a single ClassMethod node.
 */
class MethodQuery
{
    public function __construct(
        public readonly ClassMethod $methodNode,
    ) {}

    public function getName(): string
    {
        return $this->methodNode->name->toString();
    }

    /**
     * Returns the first return statement's expression node if one exists.
     *
     * @todo [ENHANCEMENT] Consider a bulletproof approach for situations where there are many return statements.
     */
    public function getReturnExpression(): ?Expr
    {
        $returnNode = (new NodeFinder)->findFirstInstanceOf($this->methodNode->stmts ?? [], Return_::class);

        return $returnNode?->expr;
    }

    /**
     * Resolves the method's return value to a concrete @see AstContextValueContract value.
     *
     * @param  VariablesContext|null  $context  Pass a custom VariablesContext to override the auto-detected assignments.
     */
    public function getConcreteReturnValue(?VariablesContext $context = null): mixed
    {
        $expr = $this->getReturnExpression();

        if (! $expr instanceof Expr) {
            return null;
        }

        return resolve(GetConcreteValueFromAstExprAction::class)
            ->execute(node: $expr, context: $context ?? $this->getLocalContext())
            ->getValue();
    }

    /**
     * Finds method calls performed on a type-hinted parameter.
     *
     * @param  class-string  $targetType
     * @param  string[]  $methodNames
     * @return MethodCall[]
     */
    public function findMethodCallsOnParameterOfType(string $targetType, array $methodNames): array
    {
        $parameterName = $this->findMethodParameterMatchingType($targetType);

        if ($parameterName === null) {
            return [];
        }

        $allCalls = (new NodeFinder)->findInstanceOf($this->methodNode->stmts ?? [], MethodCall::class);

        return array_values(
            array_filter(
                $allCalls,
                function (MethodCall $methodCall) use ($parameterName, $methodNames): bool {
                    $isMatchingName = $methodCall->name instanceof Node\Identifier
                        && in_array($methodCall->name->toString(), $methodNames);

                    if (! $isMatchingName) {
                        return false;
                    }

                    return $methodCall->var instanceof Variable && $methodCall->var->name === $parameterName;
                }
            ),
        );
    }

    /**
     * Finds static method calls matching specific target class names and method names.
     *
     * @param  string[]  $targetClasses
     * @param  string[]  $methodNames
     * @return Expr\StaticCall[]
     */
    public function findStaticCalls(array $targetClasses, array $methodNames): array
    {
        $allCalls = (new NodeFinder)->findInstanceOf($this->methodNode->stmts ?? [], Expr\StaticCall::class);

        return array_values(
            array_filter(
                $allCalls,
                function (Expr\StaticCall $staticCall) use ($targetClasses, $methodNames): bool {
                    if (! $staticCall->name instanceof Node\Identifier || ! $staticCall->class instanceof Node\Name) {
                        return false;
                    }

                    if (! in_array($staticCall->name->toString(), $methodNames, true)) {
                        return false;
                    }

                    $className = ltrim($staticCall->class->toString(), '\\');

                    return in_array($className, $targetClasses, true)
                        || in_array(class_basename($className), $targetClasses, true);
                }
            )
        );
    }

    /**
     * Finds global function calls matching specific function names.
     *
     * @param  string[]  $functionNames
     * @return Expr\FuncCall[]
     */
    public function findFunctionCalls(array $functionNames): array
    {
        $allCalls = (new NodeFinder)->findInstanceOf($this->methodNode->stmts ?? [], Expr\FuncCall::class);

        return array_values(
            array_filter(
                $allCalls,
                function (Expr\FuncCall $funcCall) use ($functionNames): bool {
                    if (! $funcCall->name instanceof Node\Name) {
                        return false;
                    }

                    $name = ltrim($funcCall->name->toString(), '\\');

                    return in_array($name, $functionNames, true);
                }
            )
        );
    }

    /**
     * Gathers all local variable assignments defined in the method body into a VariablesContext.
     */
    public function getLocalContext(?ClassQuery $classQuery = null): VariablesContext
    {
        $assignments = (new NodeFinder)->find(
            $this->methodNode->stmts ?? [],
            fn (Node $node): bool => $node instanceof Assign || $node instanceof AssignOp\Plus,
        );

        $context = VariablesContext::empty();

        foreach ($assignments as $assignment) {
            /** @var Assign|AssignOp\Plus $assignment */
            if ($assignment->var instanceof Expr\ArrayDimFetch) {
                $context = $this->applyDimensionAssignment($assignment, $context, $classQuery);

                continue;
            }

            if (! ($assignment->var instanceof Variable) || ! is_string($assignment->var->name)) {
                continue;
            }

            $expr = $assignment instanceof AssignOp\Plus
                ? new Expr\BinaryOp\Plus($assignment->var, $assignment->expr)
                : $assignment->expr;

            // Skip method calls, static calls, and new instance assignments to avoid side effects or unresolvable AST expressions.
            if ($this->hasSideEffects($expr)) {
                continue;
            }

            $variable = resolve(GetConcreteValueFromAstExprAction::class)
                ->execute(node: $expr, context: $context, variableName: $assignment->var->name, classQuery: $classQuery);

            $context = $context->add($variable);
        }

        return $context;
    }

    private function hasSideEffects(Expr $expr): bool
    {
        return $expr instanceof MethodCall
            || $expr instanceof Expr\StaticCall
            || $expr instanceof Expr\New_;
    }

    /**
     * Applies an assignment such as $rules['name'] = 'string' to a variable that holds an array.
     * When the target or the key cannot be resolved, the variable becomes unresolved.
     */
    private function applyDimensionAssignment(
        Assign|AssignOp\Plus $assignment,
        VariablesContext $context,
        ?ClassQuery $classQuery,
    ): VariablesContext {
        $dimensions = [];

        $target = $assignment->var;

        while ($target instanceof Expr\ArrayDimFetch) {
            array_unshift($dimensions, $target->dim);

            $target = $target->var;
        }

        if (! $target instanceof Variable || ! is_string($target->name)) {
            return $context;
        }

        $name = $target->name;

        $action = resolve(GetConcreteValueFromAstExprAction::class);

        $current = $context->get($name);

        $keys = [];

        foreach ($dimensions as $dimension) {
            if (! $dimension instanceof Expr) {
                $keys[] = null;

                continue;
            }

            $key = $action->execute(node: $dimension, context: $context, classQuery: $classQuery)->getValue();

            if (! is_string($key) && ! is_int($key)) {
                return $context->add(new ScalarAstContextValue(value: null, variableName: $name));
            }

            $keys[] = $key;
        }

        $value = $assignment instanceof Assign && ! $this->hasSideEffects($assignment->expr)
            ? $action->execute(node: $assignment->expr, context: $context, classQuery: $classQuery)->getValue()
            : null;

        $updated = $current instanceof ArrayAstContextValue
            ? $this->setValueAtPath($current->getValue(), $keys, $value)
            : null;

        return $context->add(
            $updated === null
                ? new ScalarAstContextValue(value: null, variableName: $name)
                : new ArrayAstContextValue(value: $updated, variableName: $name),
        );
    }

    /**
     * @param  array<array-key, mixed>  $array
     * @param  array<int, string|int|null>  $keys  A null key appends to the array.
     * @return array<array-key, mixed>|null
     */
    private function setValueAtPath(array $array, array $keys, mixed $value): ?array
    {
        $key = array_shift($keys);

        if ($keys === []) {
            if ($key === null) {
                $array[] = $value;
            } else {
                $array[$key] = $value;
            }

            return $array;
        }

        $child = $key === null ? [] : ($array[$key] ?? []);

        if (! is_array($child)) {
            return null;
        }

        $updatedChild = $this->setValueAtPath($child, $keys, $value);

        if ($updatedChild === null) {
            return null;
        }

        if ($key === null) {
            $array[] = $updatedChild;
        } else {
            $array[$key] = $updatedChild;
        }

        return $array;
    }

    /**
     * Finds the name of the first parameter that matches or extends $targetType.
     *
     * @param  class-string  $targetType
     */
    public function findMethodParameterMatchingType(string $targetType): ?string
    {
        foreach ($this->methodNode->params as $param) {
            if (! $param->type instanceof Node\Name) {
                continue;
            }

            // The AST has classes with FQN strings with a leading backslash (e.g. \Illuminate\Http\Request).
            // We strip it so class_exists() and is_subclass_of() comparisons work correctly.
            $type = ltrim($param->type->toString(), '\\');

            if ($type !== $targetType && ! is_subclass_of($type, $targetType)) {
                continue;
            }

            if ($param->var instanceof Variable && is_string($param->var->name)) {
                return $param->var->name;
            }
        }

        return null;
    }

    /**
     * Resolves the method's declared object return typehint from the AST if one exists.
     *
     * Returns null for union types, intersection types, or unannotated methods.
     *
     * @return class-string|null
     */
    public function getObjectTypeHintReturnType(): ?string
    {
        $type = $this->methodNode->returnType;

        if ($type instanceof Node\Name) {
            // The AST has classes with FQN strings with a leading backslash (e.g., \Illuminate\Http\Request).
            // We strip it so class_exists() and is_subclass_of() comparisons work correctly.
            // @phpstan-ignore-next-line it is a class-string
            return ltrim($type->toString(), '\\');
        }

        return null;
    }
}
