<?php

namespace Fixture;

use Laminas\Mail\Transport\Sendmail;
use Laminas\Mail\Transport\Smtp;
use Laminas\Mail\Transport\SmtpOptions;

final class Example
{
    private function sendEmailViaSmtp(
        EmailBuilder      $emailBuilder,
        EmailMessageEvent $emailMessageEvent
    ): void
    {
        $transport       = new Smtp();
        $transportConfig = [];

        $transportConfig['host'] = $this->mailer->getHostname();
        $transportConfig['port'] = $this->mailer->getPort();

        if (null !== $this->mailer->getSsl()) {
            $transportConfig['connection_config']['ssl'] = $this->mailer->getSsl();
        }

        if (null !== $this->mailer->getUsername()) {
            $transportConfig['connection_class']              = 'login';
            $transportConfig['connection_config']['username'] = $this->mailer->getUsername();
        }

        if (null !== $this->mailer->getPassword()) {
            $transportConfig['connection_class']              = 'login';
            $transportConfig['connection_config']['password'] = $this->mailer->getPassword();
        }

        $smtpOptions = new SmtpOptions(options: $transportConfig);
        $transport->setOptions(options: $smtpOptions);
        $transport->send(message: $emailBuilder->getMessage());

        //Update the email message
        $emailMessageEvent->setEvent(event: 'sent');
        $emailMessageEvent->setSmtpReply(smtpReply: $transport->getConnection()?->getResponse()[0] ?? null);
        $emailMessageEvent->setTime(time: new DateTime());
        $emailMessageEvent->setMessageId(messageId: 0);

        $this->saveEmailMessageEvent(emailMessageEvent: $emailMessageEvent);
    }

    private function sendEmailViaSendmail(
        EmailBuilder      $emailBuilder,
        EmailMessageEvent $emailMessageEvent
    ): void
    {
        $transport = new Sendmail();

        $transport->send(message: $emailBuilder->getMessage());

        //Update the email message
        $emailMessageEvent->setEvent(event: 'sent');
        $emailMessageEvent->setTime(time: new DateTime());
        $emailMessageEvent->setMessageId(messageId: 0);

        $this->saveEmailMessageEvent(emailMessageEvent: $emailMessageEvent);
    }
}
-----
<?php

namespace Fixture;

final class Example
{
    private function sendEmailViaSmtp(
        EmailBuilder      $emailBuilder,
        EmailMessageEvent $emailMessageEvent
    ): void
    {
        $encryption = strtolower(trim($this->mailer->getSsl() ?? ''));
        $transport = new \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport(host: $this->mailer->getHostname() ?? 'localhost', port: $this->mailer->getPort() ?? 0, tls: match ($encryption) {
            'ssl', 'smtps' => true,
            'tls', 'starttls' => false,
            '' => $this->mailer->getPort() === 465,
            default => throw new \InvalidArgumentException('Unknown SMTP encryption setting.'),
        });
        $transport->setRequireTls($encryption !== '');
        $transport->setUsername($this->mailer->getUsername() ?? '');
        $transport->setPassword($this->mailer->getPassword() ?? '');
        $sentMessage = $transport->send($emailBuilder->getMessage());
        //Update the email message
        $emailMessageEvent->setEvent(event: 'sent');
        if (preg_match('/< (250 [^\r\n]*)\r?\n?\z/', $sentMessage?->getDebug() ?? '', $smtpReply)) {
            $emailMessageEvent->setSmtpReply($smtpReply[1]);
        }
        $emailMessageEvent->setTime(time: new DateTime());
        $emailMessageEvent->setMessageId(messageId: 0);

        $this->saveEmailMessageEvent(emailMessageEvent: $emailMessageEvent);
    }

    private function sendEmailViaSendmail(
        EmailBuilder      $emailBuilder,
        EmailMessageEvent $emailMessageEvent
    ): void
    {
        $transport = new \Symfony\Component\Mailer\Transport\SendmailTransport();

        $transport->send(message: $emailBuilder->getMessage());

        //Update the email message
        $emailMessageEvent->setEvent(event: 'sent');
        $emailMessageEvent->setTime(time: new DateTime());
        $emailMessageEvent->setMessageId(messageId: 0);

        $this->saveEmailMessageEvent(emailMessageEvent: $emailMessageEvent);
    }
}
