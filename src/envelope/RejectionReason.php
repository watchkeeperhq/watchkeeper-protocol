<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\envelope;

enum RejectionReason: string
{
    case BodyTooLarge = 'body_too_large';
    case UnknownKey = 'unknown_key';
    case KeyRevoked = 'key_revoked';
    case TimestampSkew = 'timestamp_skew';
    case ReplayedRequest = 'replayed_request';
    case BadSignature = 'bad_signature';
    case MalformedReport = 'malformed_report';
    case UnsupportedVersion = 'unsupported_version';
}
