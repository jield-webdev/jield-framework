<?php

namespace Mailing\Service;

use GuzzleHttp\Psr7\Stream;
use Microsoft\Graph\Beta\Generated\Models\FileAttachment;

final class GraphMailService
{
    public function createEmail($emailBuilder): array
    {
        $attachments = [];
        foreach ($emailBuilder->getAttachments() as $attachment) {
            $fileAttachment = new FileAttachment();
            $fileAttachment->setName(value: $attachment->getFileName());
            $fileAttachment->setODataType(value: "#microsoft.graph.fileAttachment");
            $fileAttachment->setContentType(value: $attachment->getContentType());

            //We have to create a stream of the file content
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, (string)$attachment->getBase64Content());
            rewind($stream);

            //Wrap the PHP stream into a PSR compatible stream
            $fileAttachment->setContentBytes(value: new Stream($stream));

            $attachments[] = $fileAttachment;
        }
        return $attachments;
    }
}
-----
<?php

namespace Mailing\Service;

use GuzzleHttp\Psr7\Stream;
use Microsoft\Graph\Beta\Generated\Models\FileAttachment;

final class GraphMailService
{
    public function createEmail($emailBuilder): array
    {
        $attachments = [];
        foreach ($emailBuilder->getAttachments() as $attachment) {
            $fileAttachment = new FileAttachment();
            $fileAttachment->setName(value: $attachment->getFileName());
            $fileAttachment->setODataType(value: "#microsoft.graph.fileAttachment");
            $fileAttachment->setContentType(value: $attachment->getContentType());
            if ($attachment->isInline()) {
                $fileAttachment->setIsInline(true);
                $fileAttachment->setContentId($attachment->getFileName());
            }

            //We have to create a stream of the file content
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, (string)$attachment->getBase64Content());
            rewind($stream);

            //Wrap the PHP stream into a PSR compatible stream
            $fileAttachment->setContentBytes(value: new Stream($stream));

            $attachments[] = $fileAttachment;
        }
        return $attachments;
    }
}
