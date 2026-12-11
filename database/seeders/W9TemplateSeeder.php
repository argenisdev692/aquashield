<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\TaxDocuments\Support\W9Template;
use Shared\Domain\Ports\PrivateStoragePort;

/**
 * Puts the blank Form W-9 where the app reads it from:
 *
 *     php artisan db:seed --class=W9TemplateSeeder
 *
 * The approved form already there is left alone. A missing or different one is
 * replaced with the form in the repository. It holds no tax data.
 */
class W9TemplateSeeder extends Seeder
{
    public function run(W9Template $template, PrivateStoragePort $storage): void
    {
        if ($template->holdsApprovedForm()) {
            $this->command?->info('Kept '.W9Template::STORAGE_KEY.'.');

            return;
        }

        $storage->put(W9Template::STORAGE_KEY, $template->bundled(), 'private');

        $this->command?->info('Uploaded '.W9Template::STORAGE_KEY.'.');
    }
}
