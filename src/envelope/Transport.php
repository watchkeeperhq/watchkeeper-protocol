<?php

declare(strict_types=1);

namespace watchkeeperhq\protocol\envelope;

class Transport
{
    public const METHOD = 'POST';

    public const ENDPOINT_PATH = '/api/v1/reports';

    public const MAX_BODY_BYTES = 262144;

    public const ACCEPTED_STATUS = 202;

    public const CONTENT_TYPE = 'application/json';
}
