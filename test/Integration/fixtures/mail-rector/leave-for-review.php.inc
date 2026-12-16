<?php

namespace Fixture;

use Laminas\Mail\Message;
use Laminas\Mail\Transport\Smtp;
use Vendor\Mail\Address;

final class Example
{
    public function custom(): Message
    {
        $mail = new Message();
        $mail->setSubject('Custom');
        $mail->getHeaders()->addHeaderLine('X-App', 'test');
        $mail->setBody('Body');
        return $mail;
    }

    public function deliver($options, $message): void
    {
        $smtp = new Smtp();
        $smtp->setOptions($options);
        $smtp->send($message);
    }

    public function address(): Address
    {
        return new Address(email: $this->email, name: $this->name);
    }
}
