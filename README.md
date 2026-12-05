# watchkeeper-protocol

Signed-message protocol and report schema shared by the Watchkeeper agent and dashboard.

Part of [Watchkeeper](https://watchkeeperhq.com), which tells agencies which of their Craft CMS client sites need attention.

The protocol is specified in [docs/protocol.md](docs/protocol.md), with test vectors in `vectors/`. Read it before building a compatible sender or receiver.

## Install

```sh
composer require watchkeeperhq/watchkeeper-protocol
```

Requires PHP 8.2 or later with `ext-json` and `ext-sodium`. There is no framework dependency and no configuration.

Until the package is listed on Packagist, add the GitHub repository first, with a GitHub token that can read it:

```sh
composer config repositories.watchkeeper-protocol vcs https://github.com/watchkeeperhq/watchkeeper-protocol.git
composer require "watchkeeperhq/watchkeeper-protocol:^1.0"
```

The package follows semantic versioning; consumers require `^1`. The `main` branch is aliased as `1.x-dev`.

## Sending a report

```php
$report = (new ReportBuilder($generatedAt, $agentVersion, $pushInterval))
    ->craftVersion('5.12.4')
    ->plugins([PluginBuilder::for('seomatic')->version('5.1.25')->build()])
    // one setter per report field; anything not set is null
    ->build();
$body = json_encode($report->toArray(), JSON_THROW_ON_ERROR);
(new ReportValidator())->validate($body, $clock->now()->getTimestamp());  // check before sending

$endpoint = Endpoint::fromBaseUrl($dashboardUrl);  // throws InvalidEndpoint
$keyPair = KeyPair::fromSecretKey($secretKeyBase64Url);
$headers = (new Signer($keyPair, $clock, new RandomRequestIdGenerator()))
    ->sign(Transport::METHOD, $endpoint->host, $endpoint->path, $body);

// POST $body to $endpoint->url() with $headers and Content-Type: Transport::CONTENT_TYPE.
// Success is Transport::ACCEPTED_STATUS (202); read nothing else from the response.
```

Build reports only with `schema\ReportBuilder`, `schema\PluginBuilder` and `schema\UpdatePackageBuilder`. Their method names are the public API: a new report field arrives as a new setter, so existing calls keep working. The value objects a report is made of (`ValidatedReport`, `CraftInfo`, `PluginInfo` and the rest) are for reading through their properties; their constructors are internal and may change in any release.

`KeyPair::generate()` creates a new key pair. A `KeyPair` never reveals its secret key through debug output, `var_export`, array casts or JSON, and refuses to be serialised or cloned.

## Receiving a report

```php
$endpoint = Endpoint::fromBaseUrl($ownBaseUrl);
$verified = (new Verifier($siteKeyLookup, $requestIdStore, $clock))
    ->verify($method, $endpoint->host, $endpoint->path, $flattenedHeaders, $rawBody);
$result = (new ReportValidator())->validate($rawBody, $verified->timestamp);

$result->report;       // ValidatedReport
$result->droppedKeys;  // number of unknown keys discarded (an integer; names are not kept)
```

Reject bodies over `Transport::MAX_BODY_BYTES` before verifying. Both calls throw `RejectedRequest`, whose `reason` is a `RejectionReason`; answer every rejection with the same bodyless `401` and log the reason. `$flattenedHeaders` is `array<string, string>`, one value per name; a protocol header with more than one value must be rejected, never reduced to its first value (see [docs/protocol.md](docs/protocol.md#header-array-shape)).

`ReportValidator::rehydrate($stored)` rebuilds a `ValidatedReport` from a stored array or JSON (such as `$report->toArray()`). Use it only for reports you stored after verifying them, never for unverified input. It re-validates against the current rules without the signed-timestamp window, so a snapshot stored before a rule tightened can be refused.

## Contracts

The consumer supplies a PSR-20 clock (`Psr\Clock\ClockInterface`) and implements two interfaces in `contracts`:

- `SiteKeyLookup::find(KeyId): ?SiteKey` returns the site's public key, whether it is revoked and its `keys\SignatureAlgorithm`, or null if the key id is unknown. Store the algorithm with each key and return it from storage; never take it from the request.
- `RequestIdStore::remember(KeyId, string $requestId, int $ttlSeconds): bool` atomically records the request ID for the key id and returns false if it is already recorded. An entry must count as present until strictly after its time-to-live; use storage with a unique constraint, never an evicting cache.

`RequestIdGenerator` is also an interface; `envelope\RandomRequestIdGenerator` is the production implementation.

## Protocol facts

`envelope\Transport`, `envelope\Timing`, `envelope\Headers`, `schema\Patterns`, `schema\Limits` and `ProtocolVersion` hold every protocol value as a public constant. `Patterns::matches($value, $pattern)` applies a pattern together with the string length limit. Shared Craft 5 reports for tests live in `fixtures/craft5/`. Classes marked `@internal` are not part of the public API.

## Development

```sh
composer install
composer check
```

`composer check` runs the linter, static analysis, the tests with a 100% coverage threshold, and `composer audit`. `composer mutate` runs mutation testing, which CI runs as its own job: every mutant must be caught (a score of 100), and the few that cannot change behaviour are marked `@pest-mutate-ignore` with the reason beside them. Coverage and mutation testing need PCOV or Xdebug. Run `composer lint`, `composer analyse` or `composer test` on their own while working.

## Licence

MIT, copyright Mike Stephens. See [LICENSE](LICENSE).

The licence covers the code. It gives no right to use the Watchkeeper name or logo, which identify the project and its maintainers.
