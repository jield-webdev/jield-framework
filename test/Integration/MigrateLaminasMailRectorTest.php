<?php

declare(strict_types=1);

namespace JieldTest\Integration;

use Iterator;
use PHPUnit\Framework\Attributes\DataProvider;
use Rector\Testing\PHPUnit\AbstractRectorTestCase;

final class MigrateLaminasMailRectorTest extends AbstractRectorTestCase
{
    #[DataProvider('fixtures')]
    public function testMailMigration(string $fixture): void
    {
        $this->doTestFile($fixture);
    }

    /** @return Iterator<string, array{string}> */
    public static function fixtures(): Iterator
    {
        return self::yieldFilesFromDirectory(__DIR__ . '/fixtures/mail-rector');
    }

    public function provideConfigFilePath(): string
    {
        return dirname(__DIR__, 2) . '/tools/jield-migration/mail-with-queue-rector.php';
    }
}
