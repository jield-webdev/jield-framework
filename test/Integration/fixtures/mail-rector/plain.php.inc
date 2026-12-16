<?php

namespace Fixture;

use Laminas\Mail\Message as LegacyMessage;

final class Example
{
    public function build(): LegacyMessage
    {
        $email = new LegacyMessage();
        $email->setFrom('from@example.org');
        $email->setTo('to@example.org');
        $email->setSubject('Subject');
        $email->setBody('Plain text');
        return $email;
    }
}
-----
<?php

namespace Fixture;

final class Example
{
    public function build(): \Symfony\Component\Mime\Email
    {
        $email = new \Symfony\Component\Mime\Email();
        $email->from('from@example.org');
        $email->to('to@example.org');
        $email->subject('Subject');
        $email->text('Plain text');
        return $email;
    }
}
