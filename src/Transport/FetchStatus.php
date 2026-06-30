<?php

declare(strict_types=1);

namespace Astrel\Sdk\Transport;

enum FetchStatus
{
    /** A new payload was returned (HTTP 2xx with a body). */
    case Updated;

    /** The server confirmed nothing changed (HTTP 304). */
    case NotModified;
}
