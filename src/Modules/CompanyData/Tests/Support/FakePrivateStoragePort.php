<?php

declare(strict_types=1);

namespace Modules\CompanyData\Tests\Support;

use Shared\Domain\Ports\PrivateStoragePort;

/** The private bucket, kept apart so a test can tell where an object landed. */
final class FakePrivateStoragePort extends FakeStoragePort implements PrivateStoragePort {}
