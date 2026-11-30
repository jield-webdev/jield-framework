<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Jield\Form\Form;
use Jield\Form\FormInterface;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\BooleanAnd;
use PhpParser\Node\Expr\BinaryOp\LogicalAnd;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class ReadValidatedFormValueRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Read filtered values from the validated Jield form', [
            new CodeSample(
                <<<'PHP'
if ($form->isValid()) {
    $email = $form->getInputFilter()->getValue(name: 'email');
}
PHP,
                <<<'PHP'
if ($form->isValid()) {
    $email = $form->getData(\Jield\Form\FormInterface::VALUES_AS_ARRAY)['email'];
}
PHP,
            ),
        ]);
    }

    /** @return array<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [If_::class];
    }

    /** @param If_ $node */
    public function refactor(Node $node): ?If_
    {
        $condition = $node->cond;
        while ($condition instanceof BooleanAnd || $condition instanceof LogicalAnd) {
            $condition = $condition->right;
        }

        if (
            !$condition instanceof MethodCall
            || !$condition->name instanceof Identifier
            || !$this->isName($condition->name, 'isValid')
            || $condition->args !== []
            || !$condition->var instanceof Variable
            || !is_string($condition->var->name)
            || !$this->isObjectType($condition->var, new ObjectType(Form::class))
        ) {
            return null;
        }

        $form    = $condition->var;
        $changed = false;
        // Other statements may reset the form or replace the local variable.
        foreach ($node->stmts as $statement) {
            if ($statement instanceof Return_ && $statement->expr !== null) {
                $value = $this->replaceLookup($statement->expr, $form);
                if ($value !== null) {
                    $statement->expr = $value;
                    $changed         = true;
                }
                break;
            }

            if (!$statement instanceof Expression) {
                break;
            }

            $expression = $statement->expr;
            if (
                $expression instanceof Assign
                && $expression->var instanceof Variable
                && is_string($expression->var->name)
                && $expression->var->name !== $form->name
            ) {
                $value = $this->replaceLookup($expression->expr, $form);
                if ($value === null) {
                    break;
                }
                $expression->expr = $value;
                $changed          = true;
                continue;
            }

            if (
                $expression instanceof MethodCall
                && $expression->var instanceof Variable
                && is_string($expression->var->name)
                && $expression->name instanceof Identifier
                && count($expression->args) === 1
                && $expression->args[0] instanceof Arg
                && !$expression->args[0]->unpack
                && !$expression->args[0]->byRef
            ) {
                $argument = $expression->args[0];
                $value    = $this->replaceLookup($argument->value, $form);
                if ($value !== null) {
                    $argument->value = $value;
                    $changed         = true;
                }
            }

            break;
        }

        return $changed ? $node : null;
    }

    private function replaceLookup(Expr $expression, Variable $form): ?ArrayDimFetch
    {
        if (
            !$expression instanceof MethodCall
            || !$expression->name instanceof Identifier
            || !$this->isName($expression->name, 'getValue')
            || count($expression->args) !== 1
            || !$expression->args[0] instanceof Arg
        ) {
            return null;
        }

        $inputFilter = $expression->var;
        $name        = $expression->args[0];
        if (
            !$inputFilter instanceof MethodCall
            || !$inputFilter->name instanceof Identifier
            || !$this->isName($inputFilter->name, 'getInputFilter')
            || $inputFilter->args !== []
            || !$this->nodeComparator->areNodesEqual($inputFilter->var, $form)
            || $name->unpack
            || $name->byRef
            || ($name->name !== null && $name->name->toString() !== 'name')
            || (!$name->value instanceof String_ && !$name->value instanceof Int_)
        ) {
            return null;
        }

        $formData = new MethodCall($inputFilter->var, 'getData', [
            new Arg(new ClassConstFetch(new FullyQualified(FormInterface::class), 'VALUES_AS_ARRAY')),
        ]);

        return new ArrayDimFetch($formData, $name->value);
    }
}
