<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use Jield\Form\Form;
use Jield\Mvc\View\Model\JsonModel;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Type\ObjectType;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

final class ReadJsonFormMessagesRector extends AbstractRector
{
    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Use form validation messages in Jield JSON responses', [
            new CodeSample(
                'new \Jield\Mvc\View\Model\JsonModel([\'formErrors\' => $form->getInputFilter()->getMessages()]);',
                'new \Jield\Mvc\View\Model\JsonModel([\'formErrors\' => $form->getMessages()]);',
            ),
        ]);
    }

    /** @return array<class-string<Node>> */
    public function getNodeTypes(): array
    {
        return [New_::class];
    }

    /** @param New_ $node */
    public function refactor(Node $node): ?New_
    {
        if (!$node->class instanceof Name || !$this->isName($node->class, JsonModel::class)) {
            return null;
        }

        foreach ($node->args as $position => $argument) {
            if (
                $argument instanceof Arg
                && !$argument->unpack
                && ($argument->name === null ? $position === 0 : $argument->name->toString() === 'variables')
                && $argument->value instanceof Array_
            ) {
                return $this->replaceMessages($argument->value) ? $node : null;
            }
        }

        return null;
    }

    private function replaceMessages(Array_ $variables): bool
    {
        $changed = false;
        foreach ($variables->items as $item) {
            if ($item === null || $item->unpack || $item->byRef) {
                continue;
            }

            $call = $item->value;
            if (
                !$call instanceof MethodCall
                || !$call->name instanceof Identifier
                || !$this->isName($call->name, 'getMessages')
                || $call->args !== []
                || !$call->var instanceof MethodCall
                || !$call->var->name instanceof Identifier
                || !$this->isName($call->var->name, 'getInputFilter')
                || $call->var->args !== []
                || !$this->isObjectType($call->var->var, new ObjectType(Form::class))
            ) {
                continue;
            }

            $call->var = $call->var->var;
            $changed = true;
        }

        return $changed;
    }
}
