<?php

namespace Fixture;

use Laminas\Mail\AddressList;
use Laminas\Mail\Header\ContentType;
use Laminas\Mail\Message;
use Laminas\Mime;
use Laminas\Mime\Part;
use Vendor\Mailjet\Email;

final class Example
{
    public function getMessage(): Message
    {
        $message = new Message();
        $message->setFrom(emailOrAddressList: $this->from->toAddress());
        $message->setTo(emailOrAddressList: $this->getToAsAddressList());
        $message->setCc(emailOrAddressList: $this->getCCAsAddressList());
        $message->setBcc(emailOrAddressList: $this->getBccAsAddressList());

        if ($this->replyTo instanceof Recipient) {
            $message->setReplyTo(emailOrAddressList: $this->replyTo->toAddress());
        }

        $message->setSubject(subject: $this->subject);

        $html = new Part(content: $this->htmlPart);
        $html->setType(type: Mime\Mime::TYPE_HTML);
        $html->setCharset(charset: 'utf-8');
        $html->setEncoding(encoding: Mime\Mime::ENCODING_QUOTEDPRINTABLE);

        $plain = new Part(content: 'TEXT' . $this->textPart);
        $plain->setCharset(charset: 'utf-8');
        $plain->setType(type: Mime\Mime::TYPE_TEXT);
        $plain->setEncoding(encoding: Mime\Mime::ENCODING_QUOTEDPRINTABLE);

        $content = new Mime\Message();
        $content->setParts(
            parts: [
                $plain,
                $html,
            ]
        );

        if (!$this->hasMultiParts()) {
            $message->setBody(body: $content);
            /** @var ContentType $contentTypeHeader */
            $contentTypeHeader = $message->getHeaders()->get(name: 'Content-Type');
            $contentTypeHeader->setType(type: Mime\Mime::MULTIPART_ALTERNATIVE);

            return $message;
        }

        $multiParts  = [];
        $contentPart = new Part(content: $content->generateMessage());
        $contentPart->setType(type: Mime\Mime::MULTIPART_ALTERNATIVE);
        if ($content->getMime() instanceof Mime\Mime) {
            $contentPart->setBoundary(boundary: $content->getMime()->boundary());
        }

        $multiParts[] = $contentPart;
        foreach ($this->attachments as $attachment) {
            $multiParts[] = $attachment->toMimePart();
        }

        foreach ($this->inlinedAttachments as $attachment) {
            $multiParts[] = $attachment->toMimePart(inline: true);
        }

        foreach ($this->invitations as $invitation) {
            $multiParts[] = $invitation->toMimePart();
        }

        $body = new Mime\Message();
        $body->setParts(parts: $multiParts);

        $message->setBody(body: $body);

        /** @var ContentType $contentTypeHeader */
        $contentTypeHeader = $message->getHeaders()->get(name: 'Content-Type');
        $contentTypeHeader->setType(type: Mime\Mime::MULTIPART_RELATED);

        return $message;
    }

    public function getToAsAddressList(): AddressList
    {
        $to = new AddressList();
        foreach ($this->to as $singleTo) {
            $to->add(emailOrAddress: $singleTo->toAddress());
        }

        return $to;
    }

    public function getCCAsAddressList(): AddressList
    {
        $cc = new AddressList();
        foreach ($this->cc as $singleCC) {
            $cc->add(emailOrAddress: $singleCC->toAddress());
        }

        return $cc;
    }

    public function getBCCAsAddressList(): AddressList
    {
        $bcc = new AddressList();
        foreach ($this->bcc as $singleBCC) {
            $bcc->add(emailOrAddress: $singleBCC->toAddress());
        }

        return $bcc;
    }
}
-----
<?php

namespace Fixture;

use Vendor\Mailjet\Email;

final class Example
{
    public function getMessage(): \Symfony\Component\Mime\Email
    {
        $message = new \Symfony\Component\Mime\Email();
        $message->from($this->from->toAddress());
        $message->to(...$this->getToAsAddressList());
        if ($this->cc !== []) {
            $message->cc(...$this->getCCAsAddressList());
        }
        if ($this->bcc !== []) {
            $message->bcc(...$this->getBccAsAddressList());
        }

        if ($this->replyTo instanceof Recipient) {
            $message->replyTo($this->replyTo->toAddress());
        }
        $message->subject($this->subject);
        $message->html($this->htmlPart);
        $message->text($this->textPart);
        foreach ($this->attachments as $attachment) {
            $message->addPart($attachment->toMimePart());
        }
        foreach ($this->inlinedAttachments as $attachment) {
            $message->addPart($attachment->toMimePart(inline: true));
        }
        foreach ($this->invitations as $invitation) {
            $message->addPart($invitation->toMimePart());
        }

        return $message;
    }

    public function getToAsAddressList(): array
    {
        $to = [];
        foreach ($this->to as $singleTo) {
            $to[] = $singleTo->toAddress();
        }

        return $to;
    }

    public function getCCAsAddressList(): array
    {
        $cc = [];
        foreach ($this->cc as $singleCC) {
            $cc[] = $singleCC->toAddress();
        }

        return $cc;
    }

    public function getBCCAsAddressList(): array
    {
        $bcc = [];
        foreach ($this->bcc as $singleBCC) {
            $bcc[] = $singleBCC->toAddress();
        }

        return $bcc;
    }
}
