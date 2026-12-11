<?php

declare(strict_types=1);

namespace JieldTest\Integration;

use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

final class SearchRectorTest extends AbstractRectorTestCase
{
    #[DataProvider('fixtures')]
    public function testSearchMigration(string $fixture): void
    {
        $this->doTestFile($fixture);
    }

    /** @return Iterator<string, array{string}> */
    public static function fixtures(): Iterator
    {
        return self::yieldFilesFromDirectory(__DIR__ . '/fixtures/search-rector');
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__ . '/fixtures/search-rector/config.php';
    }
}
