<?php

declare(strict_types=1);

namespace Shared\Domain\Enums;

/**
 * Where in the browser an error surfaced. `Query` is a read that stayed failed;
 * `Network` is a page visit or write that never reached the server.
 */
enum ClientErrorKind: string
{
    case Render = 'render';
    case Vue = 'vue';
    case Script = 'script';
    case Promise = 'promise';
    case Chunk = 'chunk';
    case Query = 'query';
    case Network = 'network';
}
