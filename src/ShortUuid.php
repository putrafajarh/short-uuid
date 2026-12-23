<?php

declare(strict_types=1);

namespace Putrafajarh\ShortUuid;

use Stringable;

/**
 * Static shortcuts for the default translator (Flickr Base58, 22 characters, UUIDv4).
 */
final class ShortUuid
{
    private static ?Translator $translator = null;

    private function __construct() {}

    /** @throws Exception\InvalidUuidException */
    public static function shorten(string|Stringable $uuid): string
    {
        return self::translator()->fromUuid($uuid);
    }

    /** @throws Exception\InvalidShortUuidException */
    public static function restore(string $shortId): string
    {
        return self::translator()->toUuid($shortId);
    }

    public static function generate(): string
    {
        return self::translator()->generate();
    }

    public static function isValid(string $shortId, bool $strict = false): bool
    {
        return self::translator()->validate($shortId, $strict);
    }

    private static function translator(): Translator
    {
        return self::$translator ??= new Translator();
    }
}
