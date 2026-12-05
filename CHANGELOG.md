# Changelog

## 1.0.0

The first release. It fixes protocol version 1: the signed push envelope (`Watchkeeper-Version: 1`) and report version 1. Both are specified in `docs/protocol.md` and pinned by the vectors in `vectors/`.

- Envelope: Ed25519 signatures over a canonical signed string, a key id from the public key, a 300 second timestamp window, request IDs kept 900 seconds against replay, one bodyless `401` for every rejection, and a fixed verification order.
- Algorithms: the signature algorithm is stored with each site key (`keys\SignatureAlgorithm`, Ed25519 only in version 1) and never taken from the request.
- Report: a strict schema with every key required, unknown keys dropped and counted, unknown enum values refused, and fixed patterns and limits.
- Building reports: `schema\ReportBuilder`, `schema\PluginBuilder` and `schema\UpdatePackageBuilder`. The schema value objects are for reading; their constructors are internal.
- Clock: a PSR-20 `Psr\Clock\ClockInterface`.
- Requires PHP 8.2 or later, `ext-json`, `ext-sodium` and `psr/clock`.
