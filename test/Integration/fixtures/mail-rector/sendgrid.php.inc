<?php

namespace Mailing\Service;

use SendGrid\Mail\Mail;

final class EmailService
{
    public function sendEmailViaSendGrid($emailBuilder, Mail $email): void
    {
        foreach ($emailBuilder->getAttachments() as $attachment) {
            $email->addAttachment(
                attachment: $attachment->getBase64Content(),
                type: $attachment->getContentType(),
                filename: $attachment->getFileName(),
                disposition: 'attachment'
            );
        }

        foreach ($emailBuilder->getInlinedAttachments() as $attachment) {
            $email->addAttachment(
                attachment: $attachment->getBase64Content(),
                type: $attachment->getContentType(),
                filename: $attachment->getFileName(),
                disposition: 'inline'
            );
        }
    }
}
-----
<?php

namespace Mailing\Service;

use SendGrid\Mail\Mail;

final class EmailService
{
    public function sendEmailViaSendGrid($emailBuilder, Mail $email): void
    {
        foreach ($emailBuilder->getAttachments() as $attachment) {
            $email->addAttachment(attachment: $attachment->getBase64Content(), type: $attachment->getContentType(), filename: $attachment->getFileName(), disposition: $attachment->isInline() ? 'inline' : 'attachment', content_id: $attachment->isInline() ? $attachment->getFileName() : null);
        }
    }
}
