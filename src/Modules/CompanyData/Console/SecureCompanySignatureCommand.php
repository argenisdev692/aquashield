<?php

declare(strict_types=1);

namespace Modules\CompanyData\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Modules\CompanyData\Models\CompanyData;
use Shared\Domain\Ports\PrivateStoragePort;
use Shared\Domain\Ports\StoragePort;

/**
 * Moves signature images that were written to the public bucket into the private
 * one, under the same key, so nothing that names them changes. Safe to run again.
 */
final class SecureCompanySignatureCommand extends Command
{
    protected $signature = 'company-data:secure-signature
        {--dry-run : List what would move and change nothing}';

    protected $description = 'Move company signature images out of the public bucket into the private one.';

    public function handle(StoragePort $public, PrivateStoragePort $private): int
    {
        $moved = 0;
        $failed = 0;

        foreach (CompanyData::query()->get(['id', 'uuid', 'signature_path']) as $company) {
            $current = (string) $company->signature_path;

            foreach ($this->publicSignatures($public, (string) $company->uuid, $current) as $key) {
                if ($this->option('dry-run')) {
                    $this->line("Would move {$key}");
                } elseif ($this->move($public, $private, $key)) {
                    $moved++;
                    $this->line("Moved {$key}");
                } else {
                    $failed++;
                    $this->error("Could not move {$key}; it is still public.");
                }
            }

            if ($current !== '' && ! $public->exists($current) && ! $private->exists($current)) {
                $this->warn("The current signature is in neither bucket: {$current}");
            }
        }

        $this->info($this->option('dry-run') ? 'Nothing was changed.' : "Signatures moved: {$moved}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The current signature and any replaced one whose cleanup failed.
     *
     * @return list<string>
     */
    private function publicSignatures(StoragePort $public, string $companyUuid, string $current): array
    {
        $keys = array_values(array_filter(
            Storage::disk((string) config('filesystems.cloud', 'r2'))->files('company/'.$companyUuid),
            static fn (string $key): bool => str_starts_with(basename($key), 'signature-'),
        ));

        if ($current !== '' && ! in_array($current, $keys, true) && $public->exists($current)) {
            $keys[] = $current;
        }

        return $keys;
    }

    /** The public object goes only once the private copy is whole. */
    private function move(StoragePort $public, PrivateStoragePort $private, string $key): bool
    {
        $copy = (string) tempnam(sys_get_temp_dir(), 'sig');

        try {
            if (! $private->exists($key)) {
                $public->copyToLocal($key, $copy);
                $private->putFromPath($key, $copy);
            }

            return $private->size($key) === $public->size($key) && $public->delete($key);
        } finally {
            @unlink($copy);
        }
    }
}
