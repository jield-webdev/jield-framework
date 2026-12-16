<?php

namespace Fixture;

use Laminas\Mime\Mime;
use Laminas\Mime\Part;

final class Example
{
    public function __construct(
        private readonly string  $contentType,
        private readonly string  $fileName,
        private readonly string  $base64Content,
        private                  $rawContent = null,
        private readonly ?string $contentId = null
    )
    {
    }

    public function toMimePart(bool $inline = false): Part
    {
        $mimePart = new Part(content: $this->rawContent);
        $mimePart->setType(type: $this->contentType);
        $mimePart->setFileName(fileName: $this->fileName);
        $mimePart->setDisposition(disposition: $inline ? Mime::DISPOSITION_INLINE : Mime::DISPOSITION_ATTACHMENT);
        $mimePart->setEncoding(encoding: Mime::ENCODING_BASE64);

        return $mimePart;
    }
}
-----
<?php

namespace Fixture;

final class Example
{
    public function __construct(
        private readonly string  $contentType,
        private readonly string  $fileName,
        private readonly string  $base64Content,
        private                  $rawContent = null,
        private readonly ?string $contentId = null
    )
    {
    }

    public function toMimePart(bool $inline = false): \Symfony\Component\Mime\Part\DataPart
    {
        $mimePart = new \Symfony\Component\Mime\Part\DataPart($this->rawContent ?? base64_decode($this->base64Content), $this->fileName, $this->contentType ?: 'application/octet-stream');
        if ($this->contentId !== null) {
            if (str_contains($this->contentId, '@')) {
                $mimePart->setContentId($this->contentId);
            } else {
                $mimePart->setName($this->contentId);
            }
        }
        return $inline ? $mimePart->asInline() : $mimePart;
    }
}
