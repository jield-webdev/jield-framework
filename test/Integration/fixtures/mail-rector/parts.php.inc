<?php

namespace Fixture;

use Laminas\Mime\Mime;
use Laminas\Mime\Part;

final class Example
{
    public function toMimePart(bool $inline = false): Part
    {
        $mimePart = new Part(content: $this->content);
        $mimePart->setType(type: $this->contentType);
        $mimePart->setFileName(fileName: $this->fileName);
        $mimePart->setDisposition(disposition: $inline ? Mime::DISPOSITION_INLINE : Mime::DISPOSITION_ATTACHMENT);
        $mimePart->setEncoding(encoding: Mime::ENCODING_BASE64);

        return $mimePart;
    }

    public function calendar(): Part
    {
        $part = new Part(content: $this->getCalendar());
        $part->setType(type: 'text/calendar');
        $part->setDisposition(disposition: Mime::DISPOSITION_ATTACHMENT);
        $part->setEncoding(encoding: Mime::ENCODING_BASE64);
        $part->setFileName(fileName: 'meeting.ics');

        return $part;
    }
}
-----
<?php

namespace Fixture;

final class Example
{
    public function toMimePart(bool $inline = false): \Symfony\Component\Mime\Part\DataPart
    {
        $mimePart = new \Symfony\Component\Mime\Part\DataPart($this->content, $this->fileName, $this->contentType ?: 'application/octet-stream');
        return $inline ? $mimePart->asInline() : $mimePart;
    }

    public function calendar(): \Symfony\Component\Mime\Part\DataPart
    {
        $part = new \Symfony\Component\Mime\Part\DataPart($this->getCalendar(), 'meeting.ics', 'text/calendar');
        return $part;
    }
}
