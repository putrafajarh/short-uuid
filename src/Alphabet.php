<?php

declare(strict_types=1);

namespace Putrafajarh\ShortUuid;

/**
 * Ready-made alphabets. All but BASE58 match the constants of the short-uuid npm package.
 */
final class Alphabet
{
    /** Default. URL-safe, no look-alike characters (0/O, I/l). 22 characters per UUID. */
    public const FLICKR_BASE58 = '123456789abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';

    /** Same characters in ASCII order (Bitcoin), so short IDs sort bytewise like their UUIDs. 22 characters. */
    public const BASE58 = '123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';

    /** Case-insensitive friendly and in ASCII order, compatible with uuid25. 25 characters. */
    public const UUID25_BASE36 = '0123456789abcdefghijklmnopqrstuvwxyz';

    /** RFC 4648 base32 characters. 26 characters. */
    public const RFC_BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Shortest, but not URL-safe. 20 characters. */
    public const COOKIE_BASE90 = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ!#$%&\'()*+-./:<=>?@[]^_`{|}~';

    private function __construct() {}
}
