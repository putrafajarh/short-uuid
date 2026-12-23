# short-uuid for PHP

Shorten standard UUIDs (v7, v4, or any other version) into compact strings, and restore them losslessly.

```
019ad63f-a385-7c74-b6db-3fae12026b48  <->  1cuDCuWGSZmXEMkEsgLYWu
```

A PHP counterpart of the [short-uuid](https://github.com/oculus42/short-uuid) npm package: the same UUID gives the same short ID in both, so a PHP backend and a JavaScript frontend can exchange them.

- No storage or lookup table: the short ID *is* the UUID, written in a different base
- No dependencies, no GMP or BCMath needed
- PHP 8.2+, 64-bit

## Install

```sh
composer require putrafajarh/short-uuid
```

## Usage

```php
use Putrafajarh\ShortUuid\ShortUuid;

$short = ShortUuid::shorten('019ad63f-a385-7c74-b6db-3fae12026b48'); // 1cuDCuWGSZmXEMkEsgLYWu
$uuid = ShortUuid::restore($short); // 019ad63f-a385-7c74-b6db-3fae12026b48

ShortUuid::generate();       // new UUIDv4, already shortened
ShortUuid::isValid($short);  // true
```

`shorten()` also accepts `Stringable` objects, such as those from `ramsey/uuid` and `symfony/uid`.

### Laravel

Keep the UUID in the database and use the short ID only in URLs. Nothing to register or publish.

```php
use App\Models\Order;
use Illuminate\Support\Facades\Route;
use Putrafajarh\ShortUuid\ShortUuid;

Route::get('/orders/{short}', function (string $short) {
    abort_unless(ShortUuid::isValid($short), 404);

    return Order::findOrFail(ShortUuid::restore($short));
})->name('orders.show');

// Link to it
route('orders.show', ShortUuid::shorten($order->id));
```

### Custom translators

```php
use Putrafajarh\ShortUuid\Alphabet;
use Putrafajarh\ShortUuid\Translator;

$translator = new Translator(
    alphabet: Alphabet::BASE58,                     // default: Alphabet::FLICKR_BASE58
    consistentLength: true,                         // default: pad to a fixed length
    generator: \Ramsey\Uuid\Uuid::uuid7(...),      // default: built-in UUIDv4; in Laravel: Str::uuid7(...)
);

$short = $translator->fromUuid($uuid);
$uuid = $translator->toUuid($short);
$translator->generate();
$translator->uuid();                          // new full-length UUID
$translator->validate($short);                // length, characters and 128-bit range
$translator->validate($short, strict: true);  // also a proper RFC 9562 version and variant
$translator->maxLength;                       // 22
```

### Alphabets

| Constant | Length | Notes |
| --- | --- | --- |
| `FLICKR_BASE58` (default) | 22 | URL-safe, no look-alike characters. Same default as the npm package |
| `BASE58` | 22 | Same characters in ASCII order, so **short IDs sort like their UUIDs** |
| `UUID25_BASE36` | 25 | Lowercase only; sorts like the UUIDs |
| `RFC_BASE32` | 26 | RFC 4648 characters |
| `COOKIE_BASE90` | 20 | Shortest, not URL-safe |

You can also pass any string of unique, printable ASCII characters.

**Pick one alphabet and keep it.** A short ID does not record which alphabet made it; restoring with another one fails or gives a different UUID.

### Sorting UUIDv7

UUIDv7 values sort by creation time. `generate()` creates UUIDv4, which is random, so pass a UUIDv7 `generator` if you need ordered IDs.

The default alphabet puts lowercase before uppercase, which is not ASCII order, so its short IDs do not keep that order. If you sort by the short ID, use `Alphabet::BASE58` with `consistentLength` on, and a binary/case-sensitive collation in the database.

Base58 and Base90 IDs are case-sensitive. Under a case-insensitive collation (the MySQL default) two different IDs can compare as equal. Storing the original UUID and shortening only at the edges, such as in URLs, avoids both problems.

### Short IDs as keys

`restore()` / `toUuid()` also accept a short ID without its leading padding, like the npm package, so `1cuDCuWGSZmXEMkEsgLYWu` and `cuDCuWGSZmXEMkEsgLYWu` give the same UUID. For cache keys, blocklists or rate limits, use the restored UUID, not the short ID text. To accept only the padded form, check `isValid()` / `validate()` first.

### Errors

- `Exception\InvalidUuidException`: `shorten()` / `fromUuid()` got something that is not a UUID
- `Exception\InvalidShortUuidException`: `restore()` / `toUuid()` got an ID with a wrong character, too many characters, or a value over 128 bits

Both extend `InvalidArgumentException`.

## Differences from the npm package

- Malformed UUIDs and overlong or empty short IDs throw
- `validate()` returns `false` for IDs over 128 bits even when not strict

## Development

```sh
composer install
composer test
composer analyse
```

## License

MIT. Based on the design of [short-uuid](https://github.com/oculus42/short-uuid) by Samuel Rouse.
