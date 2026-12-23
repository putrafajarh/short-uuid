<?php

declare(strict_types=1);

namespace Putrafajarh\ShortUuid\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Putrafajarh\ShortUuid\Alphabet;
use Putrafajarh\ShortUuid\Exception\InvalidShortUuidException;
use Putrafajarh\ShortUuid\Exception\InvalidUuidException;
use Putrafajarh\ShortUuid\Translator;
use Stringable;

final class TranslatorTest extends TestCase
{
    private const V7 = '019ad63f-a385-7c74-b6db-3fae12026b48';

    /** @return iterable<string, array{string, string, string, string}> */
    public static function npmExamples(): iterable
    {
        $json = (string) file_get_contents(__DIR__ . '/fixtures/npm-short-uuid.json');

        /** @var list<array{alphabet: string, uuid: string, padded: string, unpadded: string}> $rows */
        $rows = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        foreach ($rows as $row) {
            yield strlen($row['alphabet']) . ' ' . $row['uuid'] => [$row['alphabet'], $row['uuid'], $row['padded'], $row['unpadded']];
        }
    }

    #[DataProvider('npmExamples')]
    public function testMatchesNpmPackage(string $alphabet, string $uuid, string $padded, string $unpadded): void
    {
        $fixed = new Translator($alphabet);
        $variable = new Translator($alphabet, consistentLength: false);

        self::assertSame($padded, $fixed->fromUuid($uuid));
        self::assertSame($unpadded, $variable->fromUuid($uuid));

        foreach ([$fixed, $variable] as $translator) {
            self::assertSame($uuid, $translator->toUuid($padded));
            self::assertSame($uuid, $translator->toUuid($unpadded));
        }
    }

    /** @return iterable<string, array{string, int}> */
    public static function alphabets(): iterable
    {
        yield 'flickr58' => [Alphabet::FLICKR_BASE58, 22];
        yield 'base58' => [Alphabet::BASE58, 22];
        yield 'base36' => [Alphabet::UUID25_BASE36, 25];
        yield 'base32' => [Alphabet::RFC_BASE32, 26];
        yield 'base90' => [Alphabet::COOKIE_BASE90, 20];
        yield 'hex' => ['0123456789abcdef', 32];
        yield 'binary' => ['01', 128];
    }

    #[DataProvider('alphabets')]
    public function testRoundTrip(string $alphabet, int $length): void
    {
        $translator = new Translator($alphabet);
        self::assertSame($length, $translator->maxLength);

        for ($i = 0; $i < 200; $i++) {
            $uuid = $translator->uuid();
            $short = $translator->fromUuid($uuid);

            self::assertSame($length, strlen($short));
            self::assertSame($uuid, $translator->toUuid($short));
            self::assertTrue($translator->validate($short, strict: true));
        }
    }

    public function testDefaultGeneratorProducesUniqueUuidV4(): void
    {
        $translator = new Translator();
        $uuids = [];

        for ($i = 0; $i < 200; $i++) {
            $uuid = $translator->uuid();
            self::assertMatchesRegularExpression('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $uuid);
            $uuids[$uuid] = true;
        }

        self::assertCount(200, $uuids);
    }

    public function testBase58SortsLikeTheUuids(): void
    {
        $translator = new Translator(Alphabet::BASE58);
        $uuids = [];

        for ($i = 0; $i < 500; $i++) {
            $uuids[] = $translator->uuid();
        }

        $shorts = array_map($translator->fromUuid(...), $uuids);
        sort($uuids, SORT_STRING);
        sort($shorts, SORT_STRING);

        self::assertSame($uuids, array_map($translator->toUuid(...), $shorts));
    }

    public function testCustomGeneratorAndStringable(): void
    {
        $uuid = new class (self::V7) implements Stringable {
            public function __construct(private string $value) {}

            public function __toString(): string
            {
                return $this->value;
            }
        };
        $translator = new Translator(generator: fn(): Stringable => $uuid);

        self::assertSame(self::V7, $translator->toUuid($translator->fromUuid($uuid)));
        self::assertSame(self::V7, $translator->toUuid($translator->generate()));
    }

    public function testUppercaseUuidIsNormalised(): void
    {
        $translator = new Translator();

        self::assertSame(self::V7, $translator->toUuid($translator->fromUuid(strtoupper(self::V7))));
    }

    /** @return iterable<string, array{string}> */
    public static function invalidUuids(): iterable
    {
        yield 'empty' => [''];
        yield 'garbage' => ['not-a-uuid'];
        yield 'too short' => [substr(self::V7, 0, -1)];
        yield 'non-hex' => ['g' . substr(self::V7, 1)];
        yield 'trailing newline' => [self::V7 . "\n"];
        yield 'invalid UTF-8' => ["\xFF"];
    }

    #[DataProvider('invalidUuids')]
    public function testRejectsInvalidUuid(string $uuid): void
    {
        // Exact message: untrusted input must not end up in logs or JSON responses.
        $this->expectException(InvalidUuidException::class);
        $this->expectExceptionMessageMatches('/\AInvalid UUID\.\z/');
        (new Translator())->fromUuid($uuid);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidShortIds(): iterable
    {
        yield 'empty' => [''];
        yield 'character outside alphabet' => ['0' . str_repeat('1', 21)];
        yield 'trailing newline' => [str_repeat('1', 21) . "\n"];
        yield 'too long' => [str_repeat('1', 23)];
        yield 'invalid UTF-8' => ["\xFF"];
        yield 'more than 128 bits' => [str_repeat('Z', 22)];
    }

    #[DataProvider('invalidShortIds')]
    public function testRejectsInvalidShortId(string $shortId): void
    {
        $translator = new Translator();
        self::assertFalse($translator->validate($shortId));

        $this->expectException(InvalidShortUuidException::class);
        $this->expectExceptionMessageMatches('/\AInvalid short UUID\.\z/');
        $translator->toUuid($shortId);
    }

    public function testValidate(): void
    {
        $fixed = new Translator();
        $variable = new Translator(consistentLength: false);

        self::assertFalse($fixed->validate('222'));
        self::assertTrue($variable->validate('222'));
        self::assertFalse($variable->validate('222', strict: true));

        // Nil UUID is a valid RFC UUID; the one after it has no version.
        self::assertTrue($fixed->validate(str_repeat('1', 22), strict: true));
        self::assertTrue($fixed->validate(str_repeat('1', 21) . '2'));
        self::assertFalse($fixed->validate(str_repeat('1', 21) . '2', strict: true));

        self::assertTrue($fixed->validate($fixed->fromUuid('ffffffff-ffff-ffff-ffff-ffffffffffff'), strict: true));
        self::assertFalse($fixed->validate($fixed->fromUuid('019ad63f-a385-9c74-b6db-3fae12026b48'), strict: true)); // version 9
        self::assertFalse($fixed->validate($fixed->fromUuid('019ad63f-a385-7c74-c6db-3fae12026b48'), strict: true)); // variant c
    }

    /** @return iterable<string, array{string}> */
    public static function invalidAlphabets(): iterable
    {
        yield 'empty' => [''];
        yield 'one character' => ['a'];
        yield 'duplicates' => ['abca'];
        yield 'multibyte' => ['abcé'];
    }

    #[DataProvider('invalidAlphabets')]
    public function testRejectsInvalidAlphabet(string $alphabet): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Translator($alphabet);
    }
}
