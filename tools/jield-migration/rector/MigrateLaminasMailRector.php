<?php

declare(strict_types=1);

namespace Jield\Migration\Rector;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Name\FullyQualified;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use Rector\PhpParser\Node\FileNode;
use Rector\Rector\AbstractRector;
use Rector\RuleDoc\CodeSample\CodeSample;
use Rector\RuleDoc\RuleDefinition;
use Symfony\Component\Mailer\Transport\SendmailTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Part\DataPart;

final class MigrateLaminasMailRector extends AbstractRector
{
    use MailStatementPatterns;

    private const string MESSAGE = 'Laminas\Mail\Message';
    private const string ADDRESS = 'Laminas\Mail\Address';
    private const string LIST = 'Laminas\Mail\AddressList';
    private const string PART = 'Laminas\Mime\Part';
    private const string SENDMAIL = 'Laminas\Mail\Transport\Sendmail';
    private const string SMTP = 'Laminas\Mail\Transport\Smtp';

    public function getRuleDefinition(): RuleDefinition
    {
        return new RuleDefinition('Migrate Laminas mail builders, MIME parts and transports to Symfony', [
            new CodeSample(
                'return new \Laminas\Mail\Address(email: $email, name: $name);',
                'return new \Symfony\Component\Mime\Address(address: $email, name: $name);',
            ),
        ]);
    }

    public function getNodeTypes(): array
    {
        return [FileNode::class];
    }

    /** @param FileNode $node */
    public function refactor(Node $node): ?Node
    {
        if (!str_contains($this->getFile()->getFileContent(), 'Laminas')) {
            return null;
        }
        $finder = new NodeFinder();
        $changed = false;
        foreach ($finder->findInstanceOf($node->stmts, Stmt\Class_::class) as $class) {
            $lists = [];
            $messages = [];
            foreach ($class->getMethods() as $method) {
                $first = $method->stmts[0] ?? null;
                $expr = $first instanceof Return_ || $first instanceof Expression ? $first->expr : null;
                $new = $expr instanceof Assign ? $expr->expr : $expr;
                if (!$new instanceof New_ || !$new->class instanceof Name) {
                    continue;
                }

                $type = $this->getName($new->class);
                if ($type === self::LIST) {
                    $lists[] = $method;
                    continue;
                }
                if ($type === self::MESSAGE) {
                    $messages[] = $method;
                    continue;
                }
                $changed = match ($type) {
                    self::ADDRESS => $this->address($method, $new),
                    self::PART => $this->part($method, $class),
                    self::SENDMAIL => $this->sendmail($method, $new),
                    self::SMTP => $this->smtp($method),
                    default => false,
                } || $changed;
            }

            // List helpers and their consumers must change together.
            $updates = [];
            foreach ($lists as $method) {
                $list = $this->addressList($method);
                if ($list === null) {
                    continue 2;
                }
                $updates[strtolower($method->name->name)] = $list;
            }
            $listMethods = $updates;
            foreach ($messages as $method) {
                $message = $this->message($method, $listMethods);
                if ($message === null) {
                    continue 2;
                }
                $updates[strtolower($method->name->name)] = $message;
            }
            foreach ($updates as $name => $replacement) {
                $method = $class->getMethod($name);
                $method->stmts = $replacement->stmts;
                $method->returnType = $replacement->returnType;
                $changed = true;
            }
        }
        if (!$changed) {
            return null;
        }

        // Keep imports still used by unsupported methods, including namespace aliases.
        $imports = [];
        foreach ($node->getUsesAndGroupUses() as $use) {
            if (!$use instanceof Stmt\Use_ || $use->type !== Stmt\Use_::TYPE_NORMAL) {
                continue;
            }
            foreach ($use->uses as $import) {
                $name = $import->name->toString();
                if (preg_match('~^Laminas\\\\(?:Mail|Mime)(?:\\\\|$)~', $name)) {
                    $imports[$name] = true;
                }
            }
        }
        foreach ($node->getNamespace()->stmts ?? $node->stmts as $stmt) {
            if ($stmt instanceof Stmt\Use_ || $stmt instanceof Stmt\GroupUse) {
                continue;
            }
            foreach ($finder->findInstanceOf($stmt, Name::class) as $name) {
                $used = $this->getName($name);
                foreach ($imports as $import => $_) {
                    if ($used === $import || str_starts_with($used, $import . '\\')) {
                        unset($imports[$import]);
                    }
                }
            }
        }
        $node->removeImports(array_keys($imports));
        return $node;
    }

    private function returns(ClassMethod $method, string $type): bool
    {
        return $method->returnType === null
            || ($method->returnType instanceof Name && $this->isName($method->returnType, $type));
    }

    private function address(ClassMethod $method, New_ $new): bool
    {
        if (!$this->returns($method, self::ADDRESS) || count($method->stmts) !== 1
            || !$method->stmts[0] instanceof Return_ || !in_array(count($new->args), [1, 2], true)
        ) {
            return false;
        }
        $args = [];
        foreach ($new->args as $index => $arg) {
            if (!$arg instanceof Arg || $arg->unpack || $arg->byRef) {
                return false;
            }
            $key = $arg->name->name ?? ['email', 'name'][$index];
            if (!in_array($key, ['email', 'name'], true) || isset($args[$key])) {
                return false;
            }
            $args[$key] = $arg;
        }
        if (!isset($args['email'])) {
            return false;
        }
        $name = $args['name']->value ?? null;
        if ($name instanceof Expr\StaticCall && $name->class instanceof Name
            && $this->isName($name->class, 'Laminas\Mail\Header\HeaderValue')
            && $this->isName($name->name, 'filter') && count($name->args) === 1
            && $name->args[0] instanceof Arg && !$name->args[0]->unpack
        ) {
            $args['name']->value = $name->args[0]->value;
        }
        if ($args['email']->name !== null) {
            $args['email']->name = new Identifier('address');
        }
        $new->class = new FullyQualified(Address::class);
        $method->returnType = new FullyQualified(Address::class);
        return true;
    }

    private function part(ClassMethod $method, Stmt\Class_ $class): bool
    {
        if (!$this->returns($method, self::PART) || count($method->stmts) !== 6) {
            return false;
        }
        $bindings = [];
        $stmts = $method->stmts;
        if (!$this->matches('$part = new \Laminas\Mime\Part(content: $_body); return $part;', [$stmts[0], $stmts[5]], $bindings)) {
            return false;
        }
        $values = [];
        foreach (array_slice($stmts, 1, 4) as $stmt) {
            $call = $stmt instanceof Expression ? $stmt->expr : null;
            if (!$call instanceof MethodCall || !$call->name instanceof Identifier
                || !$this->nodeComparator->areNodesEqual($call->var, $bindings['part'])
                || count($call->args) !== 1 || !$call->args[0] instanceof Arg || $call->args[0]->unpack
            ) {
                return false;
            }
            $key = strtolower($call->name->name);
            $value = $call->args[0]->value;
            if (in_array($key, ['setfilename', 'settype'], true)
                && !$value instanceof Node\Scalar\String_ && !$value instanceof Variable
                && !$value instanceof Expr\PropertyFetch && !$value instanceof Expr\ClassConstFetch
            ) {
                return false;
            }
            $values[$key] = $value;
        }
        $disposition = $values['setdisposition'] ?? null;
        if (!isset($values['settype'], $values['setfilename'], $values['setencoding'])
            || !$this->mimeConstant($values['setencoding'], 'ENCODING_BASE64')
        ) {
            return false;
        }
        $part = $bindings['part'];
        $body = $bindings['_body'];
        $extra = [];
        if ($body instanceof Expr\PropertyFetch && $this->isName($body->name, 'rawContent')
            && $body->var instanceof Variable && $body->var->name === 'this'
            && $this->hasProperty($class, 'base64Content') && $this->hasProperty($class, 'contentId')
        ) {
            $body = new Expr\BinaryOp\Coalesce($body, $this->nodeFactory->createFuncCall(
                'base64_decode', [new Expr\PropertyFetch(new Variable('this'), 'base64Content')],
            ));
            $extra = $this->replace(<<<'PHP'
                if ($this->contentId !== null) {
                    if (str_contains($this->contentId, '@')) {
                        $part->setContentId($this->contentId);
                    } else {
                        $part->setName($this->contentId);
                    }
                }
                PHP, $bindings);
        }
        $type = $values['settype'];
        if (!$type instanceof Node\Scalar\String_ || $type->value === '') {
            $type = new Expr\Ternary($type, null, new Node\Scalar\String_('application/octet-stream'));
        }
        $data = new New_(new FullyQualified(DataPart::class), [
            new Arg($body), new Arg($values['setfilename']), new Arg($type),
        ]);
        $result = new MethodCall($part, 'asInline');
        if ($disposition instanceof Expr\Ternary && $this->mimeConstant($disposition->if, 'DISPOSITION_INLINE')
            && $this->mimeConstant($disposition->else, 'DISPOSITION_ATTACHMENT')
        ) {
            $result = new Expr\Ternary($disposition->cond, $result, $part);
        } elseif ($this->mimeConstant($disposition, 'DISPOSITION_ATTACHMENT')) {
            $result = $part;
        } elseif (!$this->mimeConstant($disposition, 'DISPOSITION_INLINE')) {
            return false;
        }
        $method->stmts = [new Expression(new Assign($part, $data)), ...$extra, new Return_($result)];
        $method->returnType = new FullyQualified(DataPart::class);
        return true;
    }

    private function hasProperty(Stmt\Class_ $class, string $name): bool
    {
        foreach ($class->getMethod('__construct')->params ?? [] as $param) {
            if ($param->isPromoted() && $param->var instanceof Variable && $param->var->name === $name) {
                return true;
            }
        }
        return $class->getProperty($name) !== null;
    }

    private function mimeConstant(?Expr $expr, string $constant): bool
    {
        return $expr instanceof Expr\ClassConstFetch && $expr->class instanceof Name
            && $this->isName($expr->class, 'Laminas\Mime\Mime') && $this->isName($expr->name, $constant);
    }

    private function addressList(ClassMethod $method): ?ClassMethod
    {
        $bindings = [];
        if (!$this->returns($method, self::LIST) || !$this->matches(<<<'PHP'
            $list = new \Laminas\Mail\AddressList();
            foreach ($_source as $item) {
                $list->add(emailOrAddress: $item->toAddress());
            }
            return $list;
            PHP, $method->stmts, $bindings)
        ) {
            return null;
        }
        $copy = clone $method;
        $copy->returnType = new Identifier('array');
        $copy->stmts = $this->replace(<<<'PHP'
            $list = [];
            foreach ($_source as $item) {
                $list[] = $item->toAddress();
            }
            return $list;
            PHP, $bindings);
        return $copy;
    }

    /** @param array<string, ClassMethod> $lists */
    private function message(ClassMethod $method, array $lists): ?ClassMethod
    {
        $bindings = [];
        $stmts = $method->stmts;
        if (!$this->returns($method, self::MESSAGE) || !$this->matches(
            '$message = new \Laminas\Mail\Message(); return $message;',
            [$stmts[0], end($stmts)],
            $bindings,
        )) {
            return null;
        }
        $copy = clone $method;
        $copy->returnType = new FullyQualified(Email::class);
        $copy->stmts = [new Expression(new Assign($bindings['message'], new New_(new FullyQualified(Email::class))))];
        $body = false;
        $remaining = array_slice($stmts, 1, -1);
        foreach ($remaining as $index => $stmt) {
            $condition = null;
            if ($stmt instanceof Stmt\If_ && !$stmt->else && !$stmt->elseifs && count($stmt->stmts) === 1) {
                $condition = clone $stmt;
                $stmt = $stmt->stmts[0];
            }
            $call = $stmt instanceof Expression ? $stmt->expr : null;
            if ($call instanceof Assign && $condition === null && !$body) {
                $parts = $this->multipart(array_slice($remaining, $index), $bindings);
                if ($parts === null) {
                    return null;
                }
                array_push($copy->stmts, ...$parts);
                $body = true;
                break;
            }
            if (!$call instanceof MethodCall || !$call->name instanceof Identifier
                || !$this->nodeComparator->areNodesEqual($call->var, $bindings['message'])
                || count($call->args) !== 1 || !$call->args[0] instanceof Arg || $call->args[0]->unpack
            ) {
                return null;
            }
            $name = match ($call->name->name) {
                'setFrom' => 'from', 'setTo' => 'to', 'setCc' => 'cc', 'setBcc' => 'bcc',
                'setReplyTo' => 'replyTo', 'setSubject' => 'subject', 'setBody' => 'text',
                default => null,
            };
            $expected = match ($name) {
                'subject' => 'subject',
                'text' => 'body',
                default => 'emailOrAddressList',
            };
            if ($name === null || ($call->args[0]->name !== null && $call->args[0]->name->name !== $expected)) {
                return null;
            }
            $value = $call->args[0]->value;
            $spread = false;
            if ($name === 'text') {
                if (!$value instanceof Node\Scalar\String_) {
                    return null;
                }
                $body = true;
            } elseif ($name !== 'subject' && !$value instanceof Node\Scalar\String_) {
                if (!$value instanceof MethodCall || !$value->name instanceof Identifier || $value->args !== []) {
                    return null;
                }
                $spread = $value->var instanceof Variable && $value->var->name === 'this'
                    && isset($lists[strtolower($value->name->name)]);
                if (!$spread && !$this->isName($value->name, 'toAddress')) {
                    return null;
                }
            }
            $updated = new Expression(new MethodCall($call->var, $name, [new Arg($value, unpack: $spread)]));
            if ($spread && in_array($name, ['cc', 'bcc'], true)) {
                // Calling cc() or bcc() with no arguments creates an empty header.
                $list = $lists[strtolower($value->name->name)];
                $loop = $list->stmts[1];
                if (!$loop instanceof Stmt\Foreach_) {
                    return null;
                }
                $source = $loop->expr;
                if (!$source instanceof Expr\PropertyFetch || !$source->var instanceof Variable || $source->var->name !== 'this') {
                    return null;
                }
                $updated = new Stmt\If_(new Expr\BinaryOp\NotIdentical($source, new Expr\Array_()), ['stmts' => [$updated]]);
            }
            $this->mirrorComments($updated, $stmt);
            if ($condition !== null) {
                $condition->stmts = [$updated];
            }
            $copy->stmts[] = $condition ?? $updated;
        }
        $copy->stmts[] = end($stmts);
        return $body ? $copy : null;
    }

    /**
     * @param Stmt[] $stmts
     * @param array<string, Expr> $bindings
     * @return Stmt[]|null
     */
    private function multipart(array $stmts, array $bindings): ?array
    {
        // Only discard the hand-built boundaries when the entire MIME structure is known.
        $start = <<<'PHP'
            $html = new \Laminas\Mime\Part(content: $_htmlBody);
            $html->setType(type: \Laminas\Mime\Mime::TYPE_HTML);
            $html->setCharset(charset: 'utf-8');
            $html->setEncoding(encoding: \Laminas\Mime\Mime::ENCODING_QUOTEDPRINTABLE);
            $plain = new \Laminas\Mime\Part(content: $_textBody);
            $plain->setCharset(charset: 'utf-8');
            $plain->setType(type: \Laminas\Mime\Mime::TYPE_TEXT);
            $plain->setEncoding(encoding: \Laminas\Mime\Mime::ENCODING_QUOTEDPRINTABLE);
            $content = new \Laminas\Mime\Message();
            $content->setParts(parts: [$plain, $html]);
            if (!$this->hasMultiParts()) {
                $message->setBody(body: $content);
                $header = $message->getHeaders()->get(name: 'Content-Type');
                $header->setType(type: \Laminas\Mime\Mime::MULTIPART_ALTERNATIVE);
                return $message;
            }
            $parts = [];
            $alternative = new \Laminas\Mime\Part(content: $content->generateMessage());
            $alternative->setType(type: \Laminas\Mime\Mime::MULTIPART_ALTERNATIVE);
            if ($content->getMime() instanceof \Laminas\Mime\Mime) {
                $alternative->setBoundary(boundary: $content->getMime()->boundary());
            }
            $parts[] = $alternative;
            PHP;
        $end = <<<'PHP'
            $body = new \Laminas\Mime\Message();
            $body->setParts(parts: $parts);
            $message->setBody(body: $body);
            $header = $message->getHeaders()->get(name: 'Content-Type');
            $header->setType(type: \Laminas\Mime\Mime::MULTIPART_RELATED);
            PHP;
        if (!$this->consume($start, $stmts, $bindings)
            || !$this->consume($end, $stmts, $bindings, fromEnd: true)
        ) {
            return null;
        }
        $text = $bindings['_textBody'];
        if ($text instanceof Expr\BinaryOp\Concat && $text->left instanceof Node\Scalar\String_
            && $text->left->value === 'TEXT' && $text->right instanceof Expr\PropertyFetch
            && $this->isName($text->right->name, 'textPart')
        ) {
            $bindings['_textBody'] = $text->right;
        }
        $result = $this->replace('$message->html($_htmlBody); $message->text($_textBody);', $bindings);
        foreach ($stmts as $loop) {
            $capture = $bindings;
            if (!$this->matches('foreach ($_items as $item) { $parts[] = $_part; }', [$loop], $capture)) {
                return null;
            }
            $part = $capture['_part'];
            if (!$part instanceof MethodCall || !$this->isName($part->name, 'toMimePart')
                || !$this->nodeComparator->areNodesEqual($part->var, $capture['item'])
            ) {
                return null;
            }
            $result[] = $this->replace('foreach ($_items as $item) { $message->addPart($_part); }', $capture)[0];
        }
        return $result;
    }

    private function sendmail(ClassMethod $method, New_ $new): bool
    {
        $bindings = [];
        if (!$this->matches(<<<'PHP'
            $transport = new \Laminas\Mail\Transport\Sendmail();
            $transport->send(message: $_email);
            PHP, array_slice($method->stmts, 0, 2), $bindings)
            || $this->usesVariables(array_slice($method->stmts, 2), [$bindings['transport']->name])
        ) {
            return false;
        }
        $new->class = new FullyQualified(SendmailTransport::class);
        return true;
    }

    private function smtp(ClassMethod $method): bool
    {
        $bindings = [];
        $pattern = <<<'PHP'
            $transport = new \Laminas\Mail\Transport\Smtp();
            $config = [];
            $config['host'] = $_mailer->getHostname();
            $config['port'] = $_mailer->getPort();
            if (null !== $_mailer->getSsl()) {
                $config['connection_config']['ssl'] = $_mailer->getSsl();
            }
            if (null !== $_mailer->getUsername()) {
                $config['connection_class'] = 'login';
                $config['connection_config']['username'] = $_mailer->getUsername();
            }
            if (null !== $_mailer->getPassword()) {
                $config['connection_class'] = 'login';
                $config['connection_config']['password'] = $_mailer->getPassword();
            }
            $options = new \Laminas\Mail\Transport\SmtpOptions(options: $config);
            $transport->setOptions(options: $options);
            $transport->send(message: $_email);
            PHP;
        $tail = $method->stmts;
        if (!$this->consume($pattern, $tail, $bindings)
            || (!$bindings['_mailer'] instanceof Variable && !$bindings['_mailer'] instanceof Expr\PropertyFetch)
            || $this->usesVariables($method, ['encryption', 'sentMessage', 'smtpReply'])
        ) {
            return false;
        }
        $reply = '$_event->setSmtpReply(smtpReply: $transport->getConnection()?->getResponse()[0] ?? null);';
        foreach ($tail as $index => $stmt) {
            if ($this->matches($reply, [$stmt], $bindings)) {
                $tail[$index] = $this->replace(<<<'PHP'
                    if (preg_match('/< (250 [^\r\n]*)\r?\n?\z/', $sentMessage?->getDebug() ?? '', $smtpReply)) {
                        $_event->setSmtpReply($smtpReply[1]);
                    }
                    PHP, $bindings)[0];
                break;
            }
        }
        if ($this->usesVariables($tail, [$bindings['transport']->name, $bindings['config']->name, $bindings['options']->name])) {
            return false;
        }
        $method->stmts = [...$this->replace(<<<'PHP'
            $encryption = strtolower(trim($_mailer->getSsl() ?? ''));
            $transport = new \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport(
                host: $_mailer->getHostname() ?? 'localhost',
                port: $_mailer->getPort() ?? 0,
                tls: match ($encryption) {
                    'ssl', 'smtps' => true,
                    'tls', 'starttls' => false,
                    '' => $_mailer->getPort() === 465,
                    default => throw new \InvalidArgumentException('Unknown SMTP encryption setting.'),
                },
            );
            $transport->setRequireTls($encryption !== '');
            $transport->setUsername($_mailer->getUsername() ?? '');
            $transport->setPassword($_mailer->getPassword() ?? '');
            $sentMessage = $transport->send($_email);
            PHP, $bindings), ...$tail];
        return true;
    }
}
