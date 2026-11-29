<?php

declare(strict_types=1);

namespace JieldTest\Doctrine\TestAsset;

use Doctrine\ORM\Mapping as ORM;
use Jield\Search\Entity\HasSearchInterface;

#[ORM\Entity]
class SearchableEntity implements HasSearchInterface
{
    public function __construct(#[ORM\Id, ORM\Column] private int $id = 0)
    {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getResourceId(): string
    {
        return (string) $this->id;
    }

    public function getSearchDocumentClass(): string
    {
        return self::class;
    }
}
