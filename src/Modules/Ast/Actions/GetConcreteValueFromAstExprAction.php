<?php

declare(strict_types=1);

namespace Sunchayn\Nimbus\Modules\Ast\Actions;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use ReflectionException;
use ReflectionMethod;
use Sunchayn\Nimbus\Modules\Ast\Contracts\AstContextValueContract;
use Sunchayn\Nimbus\Modules\Ast\Queries\ClassQuery;
use Sunchayn\Nimbus\Modules\Ast\Queries\MethodQuery;
use Sunchayn\Nimbus\Modules\Ast\ValueObjects\ArrayAstContextValue;
use Sunchayn\Nimbus\Modules\Ast\ValueObjects\ObjectAstContextValue;
use Sunchayn\Nimbus\Modules\Ast\ValueObjects\ScalarAstContextValue;
use Sunchayn\Nimbus\Modules\Ast\ValueObjects\VariablesContext;

/**
 * Evaluates an AST expression into an @see AstContextValueContract object.
 *
 * @todo [ENHANCEMENT] fix the variableName mess, perhaps using a pendingObject pattern to set the variable name once at the end.
 *
 * @final
 */
class GetConcreteValueFromAstExprAction
{
    private VariablesContext $variablesContext;

    private ?string $variableName;

    private ?ClassQuery $classQuery;

    public function execute(
        Node $node,
        ?VariablesContext $context = null,
        ?string $variableName = null,
        ?ClassQuery $classQuery = null,
    ): AstContextValueContract {
        $this->variablesContext = $context ?? VariablesContext::empty();

        $this->variableName = $variableName;

        $this->classQuery = $classQuery;

        return $this->process($node);
    }

    private function process(Node $node): AstContextValueContract
    {
        return match (true) {
            $node instanceof Node\Scalar\String_ => new ScalarAstContextValue(value: $node->value, variableName: $this->variableName),
            $node instanceof Node\Scalar\Int_ => new ScalarAstContextValue(value: $node->value, variableName: $this->variableName),
            $node instanceof Node\Scalar\Float_ => new ScalarAstContextValue(value: $node->value, variableName: $this->variableName),
            $node instanceof Expr\Array_ => $this->wrapArrayOrUnresolved($this->resolveArray($node)),
            $node instanceof Expr\BinaryOp\Plus => $this->wrapArrayOrUnresolved($this->resolveArrayUnion($node)),
            $node instanceof Expr\FuncCall => $this->resolveFunctionCall($node),
            $node instanceof Expr\Variable => $this->resolveVariable($node),
            $node instanceof Expr\MethodCall => $this->resolveMethodCall($node),
            $node instanceof Expr\StaticCall => $this->resolveStaticCall($node),
            $node instanceof Expr\New_ => $this->resolveNewInstance($node),
            $node instanceof Expr\ConstFetch => new ScalarAstContextValue(value: $this->resolveConstant($node), variableName: $this->variableName),
            $node instanceof Expr\BinaryOp\Concat => new ScalarAstContextValue(value: $this->resolveConcatenation($node), variableName: $this->variableName),
            $node instanceof Node\Scalar\InterpolatedString => new ScalarAstContextValue(value: $this->resolveInterpolatedString($node), variableName: $this->variableName),
            $node instanceof Node\InterpolatedStringPart => new ScalarAstContextValue(value: $node->value, variableName: $this->variableName),
            $node instanceof Expr\ClassConstFetch => $this->resolveClassConstant($node),
            default => new ScalarAstContextValue(value: null, variableName: $this->variableName),
        };
    }

    /**
     * Returns null when an item cannot be evaluated, so a wrong array is never produced.
     *
     * @return array<array-key, mixed>|null
     */
    private function resolveArray(Expr\Array_ $array): ?array
    {
        $result = [];

        foreach ($array->items as $item) {
            if ($item->unpack) {
                $spread = $this->process($item->value)->getValue();

                if (! is_array($spread)) {
                    return null;
                }

                foreach ($spread as $spreadKey => $spreadValue) {
                    if (is_int($spreadKey)) {
                        $result[] = $spreadValue;

                        continue;
                    }

                    $result[$spreadKey] = $spreadValue;
                }

                continue;
            }

            $value = $this->process($item->value)->getValue();

            if ($item->key === null) {
                $result[] = $value;

                continue;
            }

            $key = $this->process($item->key)->getValue();

            if (is_string($key) || is_int($key)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * @param  array<array-key, mixed>|null  $value
     */
    private function wrapArrayOrUnresolved(?array $value): AstContextValueContract
    {
        if ($value === null) {
            return new ScalarAstContextValue(value: null, variableName: $this->variableName);
        }

        return new ArrayAstContextValue(value: $value, variableName: $this->variableName);
    }

    /**
     * The array union operator, which keeps the keys of the left side.
     *
     * @return array<array-key, mixed>|null
     */
    private function resolveArrayUnion(Expr\BinaryOp\Plus $plus): ?array
    {
        $left = $this->process($plus->left)->getValue();

        $right = $this->process($plus->right)->getValue();

        if (! is_array($left) || ! is_array($right)) {
            return null;
        }

        return $left + $right;
    }

    private function resolveFunctionCall(Expr\FuncCall $call): AstContextValueContract
    {
        $unresolved = new ScalarAstContextValue(value: null, variableName: $this->variableName);

        if (! $call->name instanceof Name) {
            return $unresolved;
        }

        $arguments = [];

        foreach ($call->args as $argument) {
            if (! $argument instanceof Arg || $argument->unpack || $argument->name instanceof Identifier) {
                return $unresolved;
            }

            $arguments[] = $this->process($argument->value)->getValue();
        }

        return match ($call->name->toLowerString()) {
            'array_merge' => $this->wrapArrayOrUnresolved($this->mergeArrays($arguments)),
            'implode' => new ScalarAstContextValue(value: $this->implodeValues($arguments), variableName: $this->variableName),
            default => $unresolved,
        };
    }

    /**
     * @param  array<int, mixed>  $arrays
     * @return array<array-key, mixed>|null
     */
    private function mergeArrays(array $arrays): ?array
    {
        if ($arrays === []) {
            return null;
        }

        foreach ($arrays as $array) {
            if (! is_array($array)) {
                return null;
            }
        }

        /** @var array<int, array<array-key, mixed>> $arrays */
        return array_merge(...$arrays);
    }

    /**
     * @param  array<int, mixed>  $arguments
     */
    private function implodeValues(array $arguments): ?string
    {
        if (count($arguments) !== 2 || ! is_string($arguments[0]) || ! is_array($arguments[1])) {
            return null;
        }

        foreach ($arguments[1] as $piece) {
            if (! is_scalar($piece)) {
                return null;
            }
        }

        return implode($arguments[0], $arguments[1]);
    }

    private function resolveClassConstant(Expr\ClassConstFetch $fetch): AstContextValueContract
    {
        $unresolved = new ScalarAstContextValue(value: null, variableName: $this->variableName);

        if (! $fetch->class instanceof Name || ! $fetch->name instanceof Identifier) {
            return $unresolved;
        }

        $className = $this->resolveCurrentClassName($fetch->class);

        $constantName = $fetch->name->toString();

        if ($constantName === 'class') {
            return new ScalarAstContextValue(value: $className ?? $fetch->class->name, variableName: $this->variableName);
        }

        if ($className === null || ! defined($className.'::'.$constantName)) {
            return $unresolved;
        }

        $value = constant($className.'::'.$constantName);

        return match (true) {
            is_array($value) => new ArrayAstContextValue(value: $value, variableName: $this->variableName),
            is_scalar($value) => new ScalarAstContextValue(value: $value, variableName: $this->variableName),
            default => $unresolved,
        };
    }

    /**
     * Only the class under analysis is trusted, so constants of other classes stay unresolved.
     */
    private function resolveCurrentClassName(Name $name): ?string
    {
        if (! $this->classQuery instanceof ClassQuery) {
            return null;
        }

        $isCurrentClass = in_array(
            needle: ltrim($name->toString(), '\\'),
            haystack: ['self', 'static', $this->classQuery->className(), $this->classQuery->classShortName()],
            strict: true,
        );

        return $isCurrentClass ? $this->classQuery->className() : null;
    }

    private function resolveVariable(Expr\Variable $variable): AstContextValueContract
    {
        $varName = $variable->name;

        if ($varName instanceof Expr\Variable && is_string($varName->name)) {
            $varName = $this->variablesContext->get($varName->name)?->getValue();
        }

        if (! is_string($varName)) {
            return new ScalarAstContextValue(value: null, variableName: $this->variableName);
        }

        return $this->variablesContext->get($varName) ?? new ScalarAstContextValue(value: null, variableName: $this->variableName);
    }

    private function resolveStaticCall(Expr\StaticCall $staticCall): AstContextValueContract
    {
        $arguments = array_filter(
            array_map(
                function (Node $argNode): mixed {
                    if (! $argNode instanceof Arg) {
                        return null;
                    }

                    return $this->process($argNode->value)->getValue();
                },
                $staticCall->args,
            ),
            fn ($arg): bool => $arg !== null
        );

        if (count($arguments) !== count($staticCall->args)) {
            return new ScalarAstContextValue(value: null, variableName: $this->variableName);
        }

        if (! ($staticCall->name instanceof Identifier) || ! ($staticCall->class instanceof Name)) {
            return new ScalarAstContextValue(value: null, variableName: $this->variableName);
        }

        $val = $staticCall->class->name::{$staticCall->name->name}(...$arguments);

        if (is_scalar($val) || $val === null) {
            return new ScalarAstContextValue(value: $val, variableName: $this->variableName);
        }

        if (is_array($val)) {
            return new ArrayAstContextValue(value: $val, variableName: $this->variableName);
        }

        if (is_object($val)) {
            return new ObjectAstContextValue(className: get_class($val), variableName: $this->variableName);
        }

        return new ScalarAstContextValue(value: null, variableName: $this->variableName);
    }

    private function resolveNewInstance(Expr\New_ $new): AstContextValueContract
    {
        if (! ($new->class instanceof Name)) {
            return new ScalarAstContextValue(value: null, variableName: $this->variableName);
        }

        return new ObjectAstContextValue(className: $new->class->toString(), variableName: $this->variableName);
    }

    private function resolveConstant(Expr\ConstFetch $constFetch): mixed
    {
        return constant($constFetch->name->toString());
    }

    private function resolveConcatenation(Expr\BinaryOp\Concat $concat): ?string
    {
        $left = $this->process($concat->left)->getValue();

        $right = $this->process($concat->right)->getValue();

        if (! is_scalar($left) || ! is_scalar($right)) {
            return null;
        }

        return $left.$right;
    }

    private function resolveInterpolatedString(Node\Scalar\InterpolatedString $interpolatedString): ?string
    {
        $result = '';

        foreach ($interpolatedString->parts as $part) {
            $value = $this->process($part)->getValue();

            if (! is_scalar($value)) {
                return null;
            }

            $result .= $value;
        }

        return $result;
    }

    private function resolveMethodCall(Expr\MethodCall $methodCall): AstContextValueContract
    {
        if (! $this->classQuery instanceof ClassQuery) {
            return new ScalarAstContextValue(value: null, variableName: $this->variableName);
        }

        $isThis = $methodCall->var instanceof Expr\Variable && $methodCall->var->name === 'this';

        if (! $isThis || ! ($methodCall->name instanceof Identifier)) {
            return new ScalarAstContextValue(value: null, variableName: $this->variableName);
        }

        $methodName = $methodCall->name->toString();

        $targetClassQuery = $this->resolveDeclaringClassQuery($this->classQuery, $methodName);

        $methodQuery = $targetClassQuery->method($methodName);

        if (! $methodQuery instanceof MethodQuery) {
            return new ScalarAstContextValue(value: null, variableName: $this->variableName);
        }

        $val = $methodQuery->getConcreteReturnValue($this->variablesContext);

        return match (true) {
            is_array($val) => new ArrayAstContextValue(value: $val, variableName: $this->variableName),
            is_scalar($val) || $val === null => new ScalarAstContextValue(value: $val, variableName: $this->variableName),
            default => new ScalarAstContextValue(value: null, variableName: $this->variableName),
        };
    }

    /**
     * Resolves the ClassQuery of the class or trait where a method is declared.
     */
    private function resolveDeclaringClassQuery(ClassQuery $classQuery, string $methodName): ClassQuery
    {
        $className = $classQuery->className();

        if (! class_exists($className) && ! trait_exists($className)) {
            return $classQuery;
        }

        try {
            $reflectionClass = new \ReflectionClass($className);

            foreach ($reflectionClass->getTraits() as $trait) {
                if ($trait->hasMethod($methodName)) {
                    return ClassQuery::from($trait->getName());
                }
            }

            $declaringClass = (new ReflectionMethod($className, $methodName))->getDeclaringClass()->getName();

            if ($declaringClass !== $className) {
                return ClassQuery::from($declaringClass);
            }

            return $classQuery;
        } catch (ReflectionException) {
            return $classQuery;
        }
    }
}
