<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use PhpParser\Modifiers;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;

/**
 * Opt-in companion for applications sharing the Mailing module's attachment schema.
 * Apply across the whole module so producers and consumers change together.
 */
final class MigrateQueuedAttachmentsRector extends AbstractRector
{
    use MailStatementPatterns;

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Carry the Mailing module inline flag through queued mail and provider payloads', [
            new CodeSample(
                '$attachment->setAttachment($this->content);',
                '$attachment->setAttachment($this->content); $attachment->setInline($this->inline);',
            ),
        ]);
    }

    public function getNodeTypes(): array
    {
        return [Class_::class];
    }

    /** @param Class_ $node */
    public function refactor(Node $node): ?Node
    {
        $changed = match ($this->getName($node)) {
            'Mailing\ValueObject\Attachment' => $this->attachment($node),
            'Mailing\Builder\EmailBuilder' => $this->builder($node),
            'Mailing\Builder\MailingEmailBuilder' => $this->queue($node->getMethod('renderEmail')),
            'Mailing\Service\GraphMailService' => $this->graph($node->getMethod('createEmail')),
            'Mailing\Service\EmailService' => $this->sendGrid($node->getMethod('sendEmailViaSendGrid')),
            default => false,
        };

        return $changed ? $node : null;
    }

    private function attachment(Class_ $class): bool
    {
        $constructor = $class->getMethod('__construct');
        $entity = $class->getMethod('toMailingAttachment');
        $mailjet = $class->getMethod('toMailjetAttachment');
        $bindings = [];
        if (!$constructor || !$entity || !$mailjet || $class->getMethod('isInline') || $class->getProperty('inline')
            || count($constructor->params) !== 3 || $this->usesVariables($constructor, ['inline'])
            || !$this->matches(<<<'PHP'
                $attachment->setAttachment($this->content);
                return $attachment;
                PHP, array_slice($entity->stmts ?? [], -2), $bindings)
            || !$this->matches(<<<'PHP'
                return new \Mailing\ValueObject\Mailjet\MailjetAttachment(contentType: $this->contentType, fileName: $this->fileName, base64Content: base64_encode($this->content));
                PHP, $mailjet->stmts ?? [], $bindings)
        ) {
            return false;
        }
        $part = $class->getMethod('toMimePart');
        $last = $part->stmts[1] ?? null;
        if (!$last instanceof Stmt\Return_ || !$last->expr instanceof Expr\Ternary
            || !$last->expr->cond instanceof Variable || $last->expr->cond->name !== 'inline'
        ) {
            return false;
        }
        $last->expr->cond = new Expr\BinaryOp\BooleanOr($last->expr->cond, new Expr\PropertyFetch(new Variable('this'), 'inline'));
        $constructor->params[] = $this->inlineParameter(Modifiers::PRIVATE);
        $class->stmts[] = new ClassMethod('isInline', [
            'flags' => Modifiers::PUBLIC,
            'returnType' => new Identifier('bool'),
            'stmts' => $this->replace('return $this->inline;', []),
        ]);
        array_splice($entity->stmts, -1, 0, $this->replace('$attachment->setInline($this->inline);', $bindings));
        $mailjet->stmts = $this->replace(<<<'PHP'
            return new \Mailing\ValueObject\Mailjet\MailjetAttachment(
                contentType: $this->contentType,
                fileName: $this->fileName,
                base64Content: base64_encode($this->content),
                contentId: $this->inline ? $this->fileName : null
            );
            PHP, []);
        return true;
    }

    private function inlineParameter(int $flags = 0): Param
    {
        return new Param(new Variable('inline'), new Expr\ConstFetch(new Name('false')), new Identifier('bool'), flags: $flags);
    }

    private function builder(Class_ $class): bool
    {
        $add = $class->getMethod('addAttachment');
        $inline = $class->getMethod('getInlinedAttachments');
        $mailjet = $class->getMethod('getMailjetBody');
        $bindings = [];
        if (!$add || !$inline || !$mailjet || !$class->getProperty('inlinedAttachments')
            || count($add->params) !== 3 || $this->usesVariables($add, ['inline'])
            || !$this->matches(<<<'PHP'
                $this->attachments[] = new \Mailing\ValueObject\Attachment(contentType: $type, fileName: $file, content: $content);
                PHP, $add->stmts ?? [], $bindings)
            || !$this->matches('return $this->inlinedAttachments;', $inline->stmts ?? [], $bindings)
            || !$this->matches(<<<'PHP'
                $regular = [];
                foreach ($this->attachments as $item) {
                    $regular[] = $item->toMailjetAttachment();
                }
                $inlined = [];
                foreach ($this->inlinedAttachments as $item) {
                    $inlined[] = $item->toMailjetAttachment();
                }
                PHP, array_slice($mailjet->stmts ?? [], 1, 4), $bindings)
        ) {
            return false;
        }
        $add->params[] = $this->inlineParameter();
        $add->stmts = $this->replace(<<<'PHP'
            $this->attachments[] = new \Mailing\ValueObject\Attachment($type, $file, $content, inline: $inline);
            PHP, $bindings);
        $inline->stmts = $this->replace(<<<'PHP'
            return array_values(array_filter($this->attachments, static fn($item) => $item->isInline()));
            PHP, $bindings);
        array_splice($mailjet->stmts, 1, 4, $this->replace(<<<'PHP'
            $regular = [];
            $inlined = [];
            foreach ($this->attachments as $item) {
                if ($item->isInline()) {
                    $inlined[] = $item->toMailjetAttachment()->toArray();
                } else {
                    $regular[] = $item->toMailjetAttachment()->toArray();
                }
            }
            PHP, $bindings));
        return true;
    }

    private function queue(?ClassMethod $method): bool
    {
        if (!$method || $this->usesVariables($method, ['attachmentData', 'attachmentContent'])) {
            return false;
        }
        foreach ($method->stmts ?? [] as $loop) {
            $bindings = [];
            if (!$loop instanceof Stmt\Foreach_ || !$this->matches(<<<'PHP'
                foreach ($this->mailing->getAttachment() as $file) {
                    $this->addAttachment(contentType: $file->getContentType(), fileName: $file->getFilename(), content: stream_get_contents(stream: $file->getAttachment()));
                    rewind(stream: $file->getAttachment());
                }
                PHP, [$loop], $bindings)
            ) {
                continue;
            }
            $loop->stmts = $this->replace(<<<'PHP'
                $attachmentData = $file->getAttachment();
                if (is_resource($attachmentData)) {
                    rewind($attachmentData);
                    $attachmentContent = stream_get_contents($attachmentData);
                    rewind($attachmentData);
                } else {
                    $attachmentContent = $attachmentData;
                }
                $this->addAttachment(contentType: $file->getContentType(), fileName: $file->getFilename(), content: $attachmentContent, inline: $file->isInline());
                PHP, $bindings);
            return true;
        }
        return false;
    }

    private function graph(?ClassMethod $method): bool
    {
        foreach ($method->stmts ?? [] as $loop) {
            $bindings = [];
            if (!$loop instanceof Stmt\Foreach_ || !$this->matches(
                'foreach ($builder->getAttachments() as $file) {}',
                [new Stmt\Foreach_($loop->expr, $loop->valueVar)], $bindings,
            ) || $loop->keyVar || $loop->byRef || !$this->matches(<<<'PHP'
                $part = new \Microsoft\Graph\Beta\Generated\Models\FileAttachment();
                $part->setName(value: $file->getFileName());
                $part->setODataType(value: '#microsoft.graph.fileAttachment');
                $part->setContentType(value: $file->getContentType());
                PHP, array_slice($loop->stmts, 0, 4), $bindings)
            ) {
                continue;
            }
            if ((new \PhpParser\NodeFinder())->findFirst($loop->stmts, fn(Node $n): bool =>
                $n instanceof Expr\MethodCall && $this->isName($n->name, 'setIsInline')) !== null
            ) {
                return false;
            }
            array_splice($loop->stmts, 4, 0, $this->replace(<<<'PHP'
                if ($file->isInline()) {
                    $part->setIsInline(true);
                    $part->setContentId($file->getFileName());
                }
                PHP, $bindings));
            return true;
        }
        return false;
    }

    private function sendGrid(?ClassMethod $method): bool
    {
        foreach ($method->stmts ?? [] as $index => $loop) {
            $bindings = [];
            if ($loop instanceof Stmt\Foreach_ && $this->matches(<<<'PHP'
                foreach ($builder->getAttachments() as $file) {
                    $email->addAttachment(attachment: $file->getBase64Content(), type: $file->getContentType(), filename: $file->getFileName(), disposition: 'attachment');
                }
                foreach ($builder->getInlinedAttachments() as $file) {
                    $email->addAttachment(attachment: $file->getBase64Content(), type: $file->getContentType(), filename: $file->getFileName(), disposition: 'inline');
                }
                PHP, array_slice($method->stmts, $index, 2), $bindings)
            ) {
                $loop->stmts = $this->replace(<<<'PHP'
                    $email->addAttachment(
                        attachment: $file->getBase64Content(),
                        type: $file->getContentType(),
                        filename: $file->getFileName(),
                        disposition: $file->isInline() ? 'inline' : 'attachment',
                        content_id: $file->isInline() ? $file->getFileName() : null
                    );
                    PHP, $bindings);
                array_splice($method->stmts, $index + 1, 1);
                return true;
            }
        }
        return false;
    }
}
