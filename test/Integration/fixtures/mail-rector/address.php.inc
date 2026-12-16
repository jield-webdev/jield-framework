<?php

namespace Fixture;

use Laminas\Mail\Address as LegacyAddress;
use Laminas\Mail\Header\HeaderValue;

final class Example
{
    public function toAddress(): LegacyAddress
    {
        return new LegacyAddress(email: $this->email, name: HeaderValue::filter($this->name));
    }

    public function custom(LegacyAddress $other): void
    {
        $this->process($other);
    }
}
-----
<?php

namespace Fixture;

use Laminas\Mail\Address as LegacyAddress;

final class Example
{
    public function toAddress(): \Symfony\Component\Mime\Address
    {
        return new \Symfony\Component\Mime\Address(address: $this->email, name: $this->name);
    }

    public function custom(LegacyAddress $other): void
    {
        $this->process($other);
    }
}
