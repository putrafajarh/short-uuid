<?php

declare(strict_types=1);

namespace Putrafajarh\ShortUuid;

use Closure;
use InvalidArgumentException;
use Putrafajarh\ShortUuid\Exception\InvalidShortUuidException;
use Putrafajarh\ShortUuid\Exception\InvalidUuidException;
use Stringable;

/**
 * Translates UUIDs to and from a shorter notation.
 *
 * A UUID is a 128-bit number; this only rewrites it in the base given by the alphabet,
 * so nothing is lost and no lookup storage is needed.
 */
final readonly class Translator
{
    private const UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i';

    /** RFC 9562 version (1-8) and variant, plus the nil and max UUIDs. */
    private const RFC_PATTERN = '/\A(?:[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}|0{8}-0{4}-0{4}-0{4}-0{12}|f{8}-f{4}-f{4}-f{4}-f{12})\z/';

    /** Length of a padded short ID, and the maximum length of an unpadded one. */
    public int $maxLength;

    private int $base;

    /** @var array<array-key, int> character => digit value */
    private array $digits;

    /** @var Closure(): (string|Stringable) */
    private Closure $generator;

    /**
     * @param string $alphabet unique, printable, non-space ASCII characters
     * @param bool $consistentLength left-pad short IDs to $maxLength
     * @param (callable(): (string|Stringable))|null $generator UUID source for generate(); random UUIDv4 by default
     */
    public function __construct(
        public string $alphabet = Alphabet::FLICKR_BASE58,
        public bool $consistentLength = true,
        ?callable $generator = null,
    ) {
        if (preg_match('/\A[\x21-\x7e]{2,}\z/', $alphabet) !== 1) {
            throw new InvalidArgumentException('Alphabet must have at least 2 characters, all printable non-space ASCII.');
        }

        $characters = str_split($alphabet);

        if (count(array_unique($characters)) !== count($characters)) {
            throw new InvalidArgumentException('Alphabet contains duplicate characters.');
        }

        $this->base = count($characters);
        $this->digits = array_flip($characters);
        $this->generator = $generator === null ? self::uuidV4(...) : $generator(...);
        $this->maxLength = strlen($this->encode(str_repeat('f', 32)));
    }

    /**
     * UUID -> short ID. Accepts any UUID version, in either case.
     *
     * @throws InvalidUuidException
     */
    public function fromUuid(string|Stringable $uuid): string
    {
        $uuid = (string) $uuid;

        if (preg_match(self::UUID_PATTERN, $uuid) !== 1) {
            throw new InvalidUuidException('Invalid UUID.');
        }

        $short = $this->encode(str_replace('-', '', $uuid));

        return $this->consistentLength
            ? str_pad($short, $this->maxLength, $this->alphabet[0], STR_PAD_LEFT)
            : $short;
    }

    /**
     * Short ID -> lowercase, hyphenated UUID. Accepts both padded and unpadded short IDs.
     *
     * @throws InvalidShortUuidException
     */
    public function toUuid(string $shortId): string
    {
        $hex = $this->decode($shortId);

        if ($hex === null) {
            throw new InvalidShortUuidException('Invalid short UUID.');
        }

        return self::format($hex);
    }

    /** Create a new UUID and return it as a short ID. */
    public function generate(): string
    {
        return $this->fromUuid($this->uuid());
    }

    /** Create a new full-length UUID with this translator's generator. */
    public function uuid(): string
    {
        return (string) ($this->generator)();
    }

    /**
     * Whether the short ID has the right length and characters and fits in 128 bits.
     *
     * @param bool $strict also require the result to be an RFC 9562 UUID (version and variant)
     */
    public function validate(string $shortId, bool $strict = false): bool
    {
        if ($this->consistentLength && strlen($shortId) !== $this->maxLength) {
            return false;
        }

        $hex = $this->decode($shortId);

        return $hex !== null
            && (! $strict || preg_match(self::RFC_PATTERN, self::format($hex)) === 1);
    }

    /**
     * Repeated division of the 128-bit number, held as four 32-bit limbs so that every
     * intermediate value fits in a 64-bit integer.
     */
    private function encode(string $hex): string
    {
        $limbs = array_map(intval(...), array_map(hexdec(...), str_split($hex, 8)));
        $short = '';

        do {
            $remainder = 0;

            foreach ($limbs as $i => $limb) {
                $value = ($remainder << 32) | $limb;
                $limbs[$i] = intdiv($value, $this->base);
                $remainder = $value % $this->base;
            }

            $short = $this->alphabet[$remainder] . $short;
        } while ($limbs !== [0, 0, 0, 0]);

        return $short;
    }

    /** @return string|null 32 hex digits, or null when the input is not a short ID of this alphabet */
    private function decode(string $shortId): ?string
    {
        $length = strlen($shortId);

        if ($length === 0 || $length > $this->maxLength) {
            return null;
        }

        $limbs = [0, 0, 0, 0];

        for ($n = 0; $n < $length; $n++) {
            $carry = $this->digits[$shortId[$n]] ?? null;

            if ($carry === null) {
                return null;
            }

            for ($i = 3; $i >= 0; $i--) {
                $value = $limbs[$i] * $this->base + $carry;
                $limbs[$i] = $value & 0xFFFFFFFF;
                $carry = $value >> 32;
            }

            if ($carry !== 0) {
                return null; // more than 128 bits
            }
        }

        return sprintf('%08x%08x%08x%08x', ...$limbs);
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr(ord($bytes[6]) & 0x0F | 0x40); // version 4
        $bytes[8] = chr(ord($bytes[8]) & 0x3F | 0x80); // RFC variant

        return self::format(bin2hex($bytes));
    }

    private static function format(string $hex): string
    {
        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20),
        );
    }
}
