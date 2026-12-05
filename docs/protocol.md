# Watchkeeper push protocol, version 1

This document specifies how a Watchkeeper agent sends a signed report to a dashboard, and how the dashboard decides whether to accept it. It is written so that a third party can build a compatible sender or receiver without reading the PHP code. The test vectors in `vectors/` are part of the specification: an implementation is compatible only if it reproduces every vector.

The constants named below are public in this package, so PHP consumers never need to copy a value.

## Request

| Fact | Value | Constant |
|---|---|---|
| Method | `POST` | `envelope\Transport::METHOD` |
| Path appended to the dashboard base path | `/api/v1/reports` | `envelope\Transport::ENDPOINT_PATH` |
| Content type | `application/json` | `envelope\Transport::CONTENT_TYPE` |
| Largest accepted body | 262144 bytes (256 KiB) | `envelope\Transport::MAX_BODY_BYTES` |
| Success status | `202`, empty body | `envelope\Transport::ACCEPTED_STATUS` |

The sender reads the status code only. Any status other than `202` is a failure, and the sender acts on nothing else in the response.

## Keys and key id

Each site has an Ed25519 key pair. The secret key is exchanged as the 64-byte libsodium secret key (seed followed by public key) in base64url.

The key id is the first 16 bytes of `SHA-256(public key)`, encoded as base64url. It is 22 characters long.

### Algorithms and versions

These rules keep a later change of signature algorithm, for example to a post-quantum one, additive rather than a flag day. They change nothing on the wire for version 1.

1. **The algorithm belongs to the key, not the request.** A receiver stores the algorithm with each public key (`ed25519` for every version 1 key, `keys\SignatureAlgorithm`) and verifies with the algorithm stored for the key id. No header names an algorithm, and a receiver must never choose one from anything the sender controls, so a sender cannot downgrade the check.
2. **Envelope version 1 means Ed25519 only.** A new signature algorithm arrives only with a new envelope version, and a receiver accepts a key only under an envelope version that allows that key's algorithm.
3. **A header-carried signature stays at or under 6144 base64url characters** (`keys\SignatureAlgorithm::MAX_SIGNATURE_HEADER_CHARACTERS`), so it fits within the common 8 KiB request header limit of web servers and proxies. A scheme with larger signatures cannot use the `Watchkeeper-Signature` header as specified here.

Base64url everywhere in this protocol is the URL-safe alphabet of RFC 4648 section 5, without padding. A receiver accepts a value only if decoding and re-encoding it gives the same string, so padded, non-canonical or wrong-alphabet values are rejected.

## Headers

| Header | Value |
|---|---|
| `Watchkeeper-Version` | `1` (`ProtocolVersion::ENVELOPE`) |
| `Watchkeeper-Key-Id` | The key id |
| `Watchkeeper-Timestamp` | Unix time in seconds, as a canonical non-negative decimal integer: 1 to 16 digits, no sign, no leading zero (except `0` itself) |
| `Watchkeeper-Request-Id` | 16 random bytes, base64url (22 characters) |
| `Watchkeeper-Signature` | The 64-byte Ed25519 detached signature of the signed string, base64url (86 characters) |

Header names are case-insensitive. The constants are in `envelope\Headers`.

### Header array shape

`Verifier::verify()` takes headers as `array<string, string>`: exactly one string value per name. Frameworks usually hold headers as a bag of lists (for example `['watchkeeper-version' => ['1']]`). Convert the bag like this:

- A protocol header with exactly one value: pass that value as a string.
- A protocol header with more than one value: reject the request with `bad_signature`. Do not take the first or the last value. Passing the list unchanged has the same effect, because the verifier rejects any value that is not a string.
- Headers outside the protocol: leave them out, or pass them as single strings. The verifier ignores their names, but it still rejects any value that is not a string.

The verifier also rejects with `bad_signature` if two names differ only in case.

## Signed string

The signature covers these seven lines, joined by a single line feed (`\n`, byte `0x0A`), with no trailing line feed:

```
watchkeeper-v1-request
<METHOD, uppercase>
<canonical host, lowercase>
<canonical path, without query string>
<timestamp, as sent in Watchkeeper-Timestamp>
<request ID, as sent in Watchkeeper-Request-Id>
<lowercase hex SHA-256 of the raw body bytes>
```

Method, host, path and request ID must not contain a carriage return or line feed. A signer refuses to build such a string; a receiver rejects with `bad_signature`. The body is hashed as raw bytes, so any byte sequence, including non-UTF-8 data, can be signed.

## Canonical endpoint

The host and path in the signed string are derived from the dashboard base URL by the rules below. The sender applies them to its configured dashboard URL; the receiver applies them to its own configured base URL (never to a request header such as `Host`). `envelope\Endpoint::fromBaseUrl()` implements them and throws `envelope\InvalidEndpoint` for any URL it refuses.

1. The URL must consist of printable ASCII only (no spaces or control characters). Convert an internationalised host to punycode first. A backslash anywhere is refused, because some parsers read it as `/`.
2. The scheme must be `https` (any letter case).
3. Userinfo is refused: any `@` in the authority (between `//` and the first `/`, `?` or `#`) makes the URL invalid, so `https://good.example:443@evil.example` cannot be read as two different hosts. The query string and fragment are dropped.
4. The host is lowercased. It must be dot-separated labels of letters, digits and hyphens, each 1 to 63 characters that neither start nor end with a hyphen, at most 253 characters in total. A trailing dot, an empty label, an underscore and IPv6 literals are refused.
5. If the last label is numeric (decimal digits, or `0x` followed by hex digits), the host must be a dotted-quad IPv4 address: four decimal numbers from 0 to 255 without leading zeros. Shorthand forms such as `127.1`, `0x7f.0.0.1` and `4294967295` are refused, because URL parsers read them as addresses that differ from their text.
6. Port 443 is dropped. Any other port from 1 to 65535 is kept as `host:port`. Port 0, an empty port, a port above 65535 and a port with a leading zero are refused.
7. The base path may contain only unreserved characters (`A-Z a-z 0-9 - . _ ~`), `/` and `%XX` escapes. Escapes of `/` (`%2F`), `\` (`%5C`), NUL (`%00`) and of any unreserved character (for example `%41` or `%7E`) are refused in either letter case, as is a `.` or `..` segment. The hex digits of the remaining escapes are uppercased (`%c3%a9` becomes `%C3%A9`).
8. Repeated slashes in the base path collapse to one, trailing slashes are removed, then `/api/v1/reports` is appended.

The request is sent to `https://<canonical host><canonical path>` (`Endpoint::url()`), so the bytes signed are the bytes requested.

## Timestamp window

The receiver accepts a timestamp within 300 seconds of its own clock, inclusive (`envelope\Timing::SKEW_SECONDS`). A difference of exactly 300 seconds is accepted; 301 seconds is rejected with `timestamp_skew`.

## Request IDs

A sender uses a fresh random request ID for every attempt, including retries.

After the signature has verified, the receiver records the request ID per key id through one atomic operation, `RequestIdStore::remember(keyId, requestId, ttlSeconds)`, which returns false if the pair is already recorded. The verifier passes a time-to-live of 900 seconds (`envelope\Timing::REQUEST_ID_TTL_SECONDS`). An entry must count as present until strictly after its time-to-live has passed. Because 900 seconds is more than twice the skew window, a request ID cannot expire while a request carrying it would still pass the timestamp check. The store must not be an evicting cache.

## Verification order

A receiver checks in this order and stops at the first failure. The order fixes which reason is logged when a request has several faults, and the vectors pin it.

1. Body size: more than 262144 bytes, including streamed bodies, gives `body_too_large`. The receiver does this before reading the body into memory, and `envelope\Verifier::verify()` checks it again first.
2. Header shape: a non-string value or two names differing only in case gives `bad_signature`.
3. `Watchkeeper-Version` is exactly `1`, else `unsupported_version`.
4. `Watchkeeper-Key-Id` decodes to 16 bytes, else `unknown_key`.
5. The key id is known, else `unknown_key`; the key is not revoked, else `key_revoked`.
6. `Watchkeeper-Timestamp` is canonical (at most 16 digits, so the difference from the receiver clock cannot overflow a 64-bit integer), else `bad_signature`; it is within the window, else `timestamp_skew`.
7. `Watchkeeper-Request-Id` decodes to 16 bytes and `Watchkeeper-Signature` decodes to 64 bytes, else `bad_signature`.
8. Method, host, path and request ID contain no line breaks, else `bad_signature`.
9. The signature verifies, else `bad_signature`.
10. The request ID store accepts the request ID, else `replayed_request`. Only signed requests reach the store.
11. The body is decoded and validated against the report schema, else `malformed_report`, or `unsupported_version` for a `reportVersion` other than 1.

Steps 1 to 10 are `envelope\Verifier::verify()`. It checks the method, host and path it is given only for line breaks; the receiver's routing decides that the request is a `POST` to the endpoint. Step 11 is `schema\ReportValidator::validate()`, called with the verified timestamp. The `checkOrder` list in `vectors/signing.json` covers steps 2 to 10 only, because the vectors test the verifier; steps 1 and 11 are the receiver's own checks around it.

## Reason codes and the 401 contract

| Code | Meaning |
|---|---|
| `body_too_large` | Body over 262144 bytes |
| `unknown_key` | Key id missing, malformed or not known |
| `key_revoked` | Key id belongs to a revoked key |
| `timestamp_skew` | Timestamp more than 300 seconds from the receiver clock |
| `replayed_request` | Request ID already recorded for this key id |
| `bad_signature` | Malformed header shape, timestamp, request ID or signature, or a signature that does not verify |
| `malformed_report` | Body is not a valid report |
| `unsupported_version` | Unknown envelope version or report version |

Every failure gets the same response: status `401` with an empty body. The reason code is logged on the receiver only and is never sent back, so a sender cannot probe which check failed.

## Report

The body is a JSON object, the report. Its version is `reportVersion` 1 (`ProtocolVersion::REPORT`). `schema\ReportValidator::validate($body, $signedTimestamp)` checks it, and `vectors/report.json` holds valid and invalid reports with the result each must give. Senders build reports with `schema\ReportBuilder`, `schema\PluginBuilder` and `schema\UpdatePackageBuilder`.

### Rules for every report

1. **JSON.** The body is UTF-8 JSON that parses to an object, nested at most 8 levels deep (`schema\Limits::MAX_DEPTH`, the root object counting as one). Anything else is `malformed_report`.
2. **Version first.** `reportVersion` is read before any other field. It must be a JSON integer: anything else, including the string `"1"`, is `malformed_report`. An integer other than 1 is `unsupported_version`.
3. **Every key is required.** Each object must contain every key listed for it below, even when the value may be `null`. A missing key is `malformed_report`. `null` is allowed only where the table says so, and means the agent could not read the value.
4. **Unknown keys are dropped.** A key not listed below is ignored and counted (`ValidationResult::$droppedKeys`), so a later minor version can add fields that older receivers skip.
5. **Unknown enum values are refused.** An enum field takes exactly one of its listed lowercase strings. Any other value is `malformed_report`; it is not dropped.
6. **Integers** are JSON integers: `1.0` and `1e3` are refused. Unless the table says otherwise, an integer is 0 to 2147483647 (`Limits::MAX_COUNT`).
7. **Strings** are at most 255 bytes (`Limits::MAX_STRING_LENGTH`) and match the field's pattern in `schema\Patterns`, listed below.
8. **Lists** hold at most 500 items (`Limits::MAX_LIST_COUNT`). `plugins` may not repeat a `handle`, and `updates.packages` may not repeat a `type` and `handle` pair.
9. **Empty containers.** An empty object `{}` and an empty list `[]` are not told apart: either is accepted where an object or a list is expected (an object must still contain its required keys, so an empty one is refused for missing keys).
10. **Duplicate keys.** A sender must not repeat a key in an object. A receiver built on this package keeps the last value, as PHP's JSON parser does; other parsers may differ, so a report with repeated keys is not portable.

### Fields

`report` (the root object):

| Key | Type | Null allowed | Rule |
|---|---|---|---|
| `reportVersion` | integer | no | `1` |
| `generatedAt` | string | no | `TIMESTAMP`, a real date and time, within 300 seconds of the signed timestamp |
| `agentVersion` | string | no | `VERSION` |
| `pushInterval` | integer | no | 900 to 86400 seconds |
| `craft` | object | no | below |
| `php` | object | no | below |
| `config` | object | no | below |
| `updates` | object | no | below |
| `plugins` | list of objects | no | below |
| `health` | object | no | below |

`craft`: `version` (string, `VERSION`), `edition` (enum: `solo`, `team`, `pro`, `enterprise`), `environment` (enum: `production`, `staging`, `dev`, `other`), `maintenanceMode` (boolean). All may be null.

`php`: `version` (string, `VERSION`), `opcacheEnabled` (boolean), `memoryLimit` (string, `MEMORY_LIMIT`), `maxExecutionTime` (integer). All may be null.

`config`: `devMode`, `allowAdminChanges`, `allowUpdates`, `securityKeySet`, `sendPoweredByHeader`, each a boolean or null.

`updates`: `checkSucceeded` (boolean), `total` (integer), `criticalAvailable` (boolean), `migrationsPending` (boolean), each of these may be null; `packages` (list of package objects, never null, may be empty).

A package object, in `updates.packages`:

| Key | Type | Null allowed | Rule |
|---|---|---|---|
| `type` | enum | no | `cms`, `plugin` |
| `handle` | string | no | `HANDLE` |
| `packageName` | string | yes | `PACKAGE_NAME` |
| `currentVersion` | string | yes | `VERSION` |
| `latestVersion` | string | yes | `VERSION` |
| `releasesBehind` | integer | yes | 0 to 2147483647 |
| `critical` | boolean | yes | |
| `breaking` | boolean | yes | |
| `abandoned` | boolean | yes | |
| `replacement` | string | yes | `REPLACEMENT` |
| `status` | enum | yes | `eligible`, `breakpoint`, `expired` |

A plugin object, in `plugins`: `handle` (string, `HANDLE`, never null), `packageName` (string, `PACKAGE_NAME`), `version` (string, `VERSION`), `enabled` (boolean), `licenceStatus` (enum: `valid`, `trial`, `invalid`, `mismatched`, `astray`, `unknown`). All but `handle` may be null.

`health`: `queueTotalJobs`, `queueFailedJobs`, `deprecationWarnings` (integers) and `pendingProjectConfigChanges` (boolean). All may be null.

### Patterns

Each pattern applies to the whole string, after the 255-byte length check.

| Name | Regular expression |
|---|---|
| `TIMESTAMP` | `^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,9})?(Z\|[+-](?:[01]\d\|2[0-3]):[0-5]\d)$` |
| `VERSION` | `^[0-9A-Za-z][0-9A-Za-z.+~_-]{0,63}$` |
| `HANDLE` | `^[A-Za-z][A-Za-z0-9_-]{0,63}$` |
| `PACKAGE_NAME` | `^[a-z0-9][a-z0-9._-]*/[a-z0-9][a-z0-9._-]*$` |
| `REPLACEMENT` | `^[A-Za-z0-9][A-Za-z0-9._/-]*$` |
| `MEMORY_LIMIT` | `^(-1\|[0-9]{1,18}[KkMmGg]?)$` |

`generatedAt` must also be a real moment: a value that matches `TIMESTAMP` but names an impossible date or time (for example `2026-02-30`, hour `24` or second `60`) is `malformed_report`. The offset is `Z` or `-23:59` to `+23:59`, as in RFC 3339; senders should send `Z`.

### Reading stored reports

`ReportValidator::rehydrate($stored)` rebuilds a stored report (array or JSON) for reading back snapshots. Use it only for reports the receiver stored after verifying them, never for unverified input. It re-validates against the current rules, with every field check but without the signed-timestamp window. A snapshot stored before a rule tightened (for example a raised minimum `pushInterval`) can therefore be refused with `malformed_report`; keep the raw stored data if old snapshots must stay readable.

## Using the vectors

All vectors use a fixed test key derived from SHA-256 of the seed phrase in the file. Never use it outside tests.

`vectors/signing.json`:

- `valid`: each case gives `now` (the receiver clock), `method`, `host`, `path`, the body (`body` as text, or `bodyBase64Url` for bytes that are not UTF-8), the expected `signedString` and the `headers`. A signer given the same inputs, timestamp and request ID must produce the same headers, ignoring header-name case. A receiver must accept every case.
- `invalid`: each case must be rejected with its `reason`. `keyRevoked: true` means the receiver knows the key as revoked. A header value may be a number or a list, to test the header-shape check. The line-break cases carry a `signedString`: the raw seven lines joined with the line break left in, which the signature does verify against. Only the line-break check rejects them.
- `checkOrder`: the verification order above, as published with the vectors.
- `sequences`: steps sent in order to one receiver with one request ID store. Each step has `expect`, which is `accepted` or a reason code. The `replayed request` sequence sends the same signed request twice.

`vectors/report.json`:

- `signedTimestamp`: the verified timestamp every case is checked against.
- `valid`: each `body` must be accepted, discarding `droppedKeys` unknown keys.
- `invalid`: each `body` must be refused with its `reason`.

The bodies are raw JSON text, so they can also test what a parsed object cannot hold, such as `3600.0`, `1e3` and a repeated key.

`vectors/endpoint.json`:

- `valid`: each `baseUrl` must give the canonical `host` and `path` to sign and the `url` to send to.
- `invalid`: each `baseUrl` must be refused.
