<?php

declare(strict_types=1);

namespace Putrafajarh\ShortUuid\Tests;

use PHPUnit\Framework\TestCase;
use Putrafajarh\ShortUuid\ShortUuid;

final class ShortUuidTest extends TestCase
{
    public function testShortenAndRestore(): void
    {
        $uuid = '019ad63f-a385-7c74-b6db-3fae12026b48';
        $short = ShortUuid::shorten($uuid);

        self::assertSame(22, strlen($short));
        self::assertSame($uuid, ShortUuid::restore($short));
    }

    public function testGenerate(): void
    {
        $short = ShortUuid::generate();

        self::assertTrue(ShortUuid::isValid($short, strict: true));
        self::assertSame('4', ShortUuid::restore($short)[14]);
    }
}
