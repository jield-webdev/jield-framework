<?php

namespace Mailing\Builder;

use Mailing\ValueObject;

final class EmailBuilder
{
    private array $inlinedAttachments = [];

    public function addAttachment(string $contentType, string $fileName, string $content): void
    {
        $this->attachments[] = new ValueObject\Attachment(
            contentType: $contentType,
            fileName: $fileName,
            content: $content
        );
    }

    public function getInlinedAttachments(): array
    {
        return $this->inlinedAttachments;
    }

    public function getMailjetBody(string $identifier): Body
    {
        $messages = [];

        //Convert the attachments and inlined attachments to the Mailjet format
        $attachments = [];
        foreach ($this->attachments as $attachment) {
            $attachments[] = $attachment->toMailjetAttachment();
        }

        $inlinedAttachments = [];
        foreach ($this->inlinedAttachments as $attachment) {
            $inlinedAttachments[] = $attachment->toMailjetAttachment();
        }

        return new Body([$attachments, $inlinedAttachments]);
    }
}
-----
<?php

namespace Mailing\Builder;

use Mailing\ValueObject;

final class EmailBuilder
{
    private array $inlinedAttachments = [];

    public function addAttachment(string $contentType, string $fileName, string $content, bool $inline = false): void
    {
        $this->attachments[] = new \Mailing\ValueObject\Attachment($contentType, $fileName, $content, inline: $inline);
    }

    public function getInlinedAttachments(): array
    {
        return array_values(array_filter($this->attachments, static fn($attachment) => $attachment->isInline()));
    }

    public function getMailjetBody(string $identifier): Body
    {
        $messages = [];
        $attachments = [];
        $inlinedAttachments = [];
        foreach ($this->attachments as $attachment) {
            if ($attachment->isInline()) {
                $inlinedAttachments[] = $attachment->toMailjetAttachment()->toArray();
            } else {
                $attachments[] = $attachment->toMailjetAttachment()->toArray();
            }
        }

        return new Body([$attachments, $inlinedAttachments]);
    }
}
