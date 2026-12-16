<?php

namespace Mailing\ValueObject;

use Laminas\Mime\Mime;
use Laminas\Mime\Part;

final class Attachment
{
    public function __construct(
        private string $contentType,
        private string $fileName,
        private string $content,
    ) {
    }

    public function toMailjetAttachment(): Mailjet\MailjetAttachment
    {
        return new Mailjet\MailjetAttachment(
            contentType:   $this->contentType,
            fileName:      $this->fileName,
            base64Content: base64_encode($this->content),
        );
    }

    public function toMimePart(bool $inline = false): Part
    {
        $mimePart = new Part(content: $this->content);
        $mimePart->setType(type: $this->contentType);
        $mimePart->setFileName(fileName: $this->fileName);
        $mimePart->setDisposition(disposition: $inline ? Mime::DISPOSITION_INLINE : Mime::DISPOSITION_ATTACHMENT);
        $mimePart->setEncoding(encoding: Mime::ENCODING_BASE64);

        return $mimePart;
    }

    public function toMailingAttachment(): \Mailing\Entity\Attachment
    {
        $attachment = new \Mailing\Entity\Attachment();
        $attachment->setContentType(contentType: $this->contentType);
        $attachment->setFileName(filename: $this->fileName);
        $attachment->setAttachment($this->content);
        return $attachment;
    }
}
-----
<?php

namespace Mailing\ValueObject;

final class Attachment
{
    public function __construct(
        private string $contentType,
        private string $fileName,
        private string $content,
        private bool $inline = false,
    ) {
    }

    public function toMailjetAttachment(): Mailjet\MailjetAttachment
    {
        return new \Mailing\ValueObject\Mailjet\MailjetAttachment(contentType: $this->contentType, fileName: $this->fileName, base64Content: base64_encode($this->content), contentId: $this->inline ? $this->fileName : null);
    }

    public function toMimePart(bool $inline = false): \Symfony\Component\Mime\Part\DataPart
    {
        $mimePart = new \Symfony\Component\Mime\Part\DataPart($this->content, $this->fileName, $this->contentType ?: 'application/octet-stream');
        return $inline || $this->inline ? $mimePart->asInline() : $mimePart;
    }

    public function toMailingAttachment(): \Mailing\Entity\Attachment
    {
        $attachment = new \Mailing\Entity\Attachment();
        $attachment->setContentType(contentType: $this->contentType);
        $attachment->setFileName(filename: $this->fileName);
        $attachment->setAttachment($this->content);
        $attachment->setInline($this->inline);
        return $attachment;
    }
    public function isInline(): bool
    {
        return $this->inline;
    }
}
