<?php

namespace Mailing\Builder;

use function rewind;
use function stream_get_contents;

final class MailingEmailBuilder
{
    public function renderEmail(): void
    {
        $this->emailCampaign = $this->mailing->getMailing();
        $this->template      = $this->mailing->getTemplate();

        //Add the attachments
        foreach ($this->mailing->getAttachment() as $attachment) {
            $this->addAttachment(
                contentType: $attachment->getContentType(),
                fileName:    $attachment->getFilename(),
                content:     stream_get_contents(stream: $attachment->getAttachment())
            );

            rewind(stream: $attachment->getAttachment());
        }

        $this->setSender(setSender: $this->mailing->getSender());
        $this->renderSubject(mailSubject: $this->mailing->getMailSubject());
        $this->renderBody(bodyText: $this->mailing->getMailHtml());
    }
}
-----
<?php

namespace Mailing\Builder;

use function rewind;
use function stream_get_contents;

final class MailingEmailBuilder
{
    public function renderEmail(): void
    {
        $this->emailCampaign = $this->mailing->getMailing();
        $this->template      = $this->mailing->getTemplate();

        //Add the attachments
        foreach ($this->mailing->getAttachment() as $attachment) {
            $attachmentData = $attachment->getAttachment();
            if (is_resource($attachmentData)) {
                rewind($attachmentData);
                $attachmentContent = stream_get_contents($attachmentData);
                rewind($attachmentData);
            } else {
                $attachmentContent = $attachmentData;
            }
            $this->addAttachment(contentType: $attachment->getContentType(), fileName: $attachment->getFilename(), content: $attachmentContent, inline: $attachment->isInline());
        }

        $this->setSender(setSender: $this->mailing->getSender());
        $this->renderSubject(mailSubject: $this->mailing->getMailSubject());
        $this->renderBody(bodyText: $this->mailing->getMailHtml());
    }
}
