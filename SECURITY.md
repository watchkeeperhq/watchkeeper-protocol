# Security policy

This policy covers the Watchkeeper protocol package (`watchkeeperhq/watchkeeper-protocol`).

## Supported versions

| Version | Supported |
| --- | --- |
| 1.x | Yes |

Fixes are released as patch versions of the latest 1.x release.

## Reporting a vulnerability

Please report vulnerabilities privately, never in a public issue, pull request or discussion.

Use GitHub's private reporting: on this repository's **Security** tab, choose **Report a vulnerability**. Include what you found, the version, the steps to reproduce it and what an attacker could do with it.

We will acknowledge your report, keep you informed while we work on a fix, and credit you in the release notes unless you would rather not be named. Please give us a reasonable time to release a fix before you publish anything.

## What is in scope

- signature verification accepting something it should refuse: a forged, altered, replayed or misdirected request
- canonicalisation or endpoint rules that let two different requests share one signature
- report validation accepting input that breaks the schema or its limits

Problems in Craft CMS itself, in other plugins or in your server's configuration are out of scope here; report those to their maintainers.
