<?php

declare(strict_types=1);

namespace Shared\Domain\Ports;

/**
 * The object store for documents and anything else that must never be readable
 * by link: a bucket of its own, with public access off. Same contract as
 * `StoragePort`; files leave through a signed URL or through the application.
 */
interface PrivateStoragePort extends StoragePort {}
