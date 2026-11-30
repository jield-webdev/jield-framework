<?php

declare(strict_types=1);

namespace JieldTest\Migration;

use Rector\Testing\PHPUnit\AbstractRectorTestCase;

final class RectorMigrationTest extends AbstractRectorTestCase
{
    public function provideConfigFilePath(): string
    {
        return __DIR__ . '/config.php';
    }

    public function testMigratesKnownCallsAndProjectMappings(): void
    {
        $this->doTestFile(__DIR__ . '/Fixture/legacy-calls.php.inc');
    }
}
