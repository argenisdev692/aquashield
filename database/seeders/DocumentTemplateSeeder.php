<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Concerns\SeedsCatalogRows;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\DocumentTemplates\Actions\SaveTemplateAction;
use Modules\DocumentTemplates\Enums\TemplateField;
use Modules\DocumentTemplates\Enums\TemplateKind;
use Modules\DocumentTemplates\Support\TemplateFileStorage;
use Modules\DocumentTemplates\Support\TemplateValidation;
use Shared\Domain\Enums\Role as RoleName;
use Shared\Domain\Ports\PrivateStoragePort;

/**
 * Records the agreement files and the W-9 form in the object store. CatalogSeeder
 * calls it when the private bucket is configured; it also runs on its own, after
 * the roles, users and alliance companies are seeded:
 *
 *     php artisan db:seed --class=DocumentTemplateSeeder
 *
 * A file already in the store as `{folder of its kind}/{file}` is recorded where
 * it is; otherwise it is uploaded from `seed.document_templates_path`. A template
 * whose name already exists, deleted or not, is left alone, so a re-run uploads
 * nothing twice. An owner that already has a document keeps it.
 */
class DocumentTemplateSeeder extends Seeder
{
    use SeedsCatalogRows;

    /** @var list<array{file: string, kind: TemplateKind, name: string, type: string, company?: string, adjuster?: string}> */
    private const array TEMPLATES = [
        [
            'file' => '15-AQUASHIELD-AGREEMENT-SAMPLE.html',
            'kind' => TemplateKind::General,
            'name' => 'AquaShield Agreement',
            'type' => 'Agreement',
        ],
        [
            'file' => '1- Michael ICC Texas Agreement.html',
            'kind' => TemplateKind::Adjuster,
            'name' => 'Michael ICC Texas Agreement',
            'type' => 'Agreement',
            'adjuster' => 'michael',
        ],
        [
            'file' => '1-2-RAFAEL TEXAS LOR-2.html',
            'kind' => TemplateKind::Adjuster,
            'name' => 'Rafael Texas LOR',
            'type' => 'LOR',
            'adjuster' => 'rafael',
        ],
        [
            'file' => 'CLAIMPAY-AGREEMENT.html',
            'kind' => TemplateKind::Alliance,
            'name' => 'Claim Pay Agreement',
            'type' => 'Agreement',
            'company' => 'Claim Pay',
        ],
    ];

    public function run(SaveTemplateAction $save, TemplateFileStorage $files, PrivateStoragePort $storage): void
    {
        $directory = (string) config('seed.document_templates_path');
        $uploaderId = $this->ownerId();

        foreach (self::TEMPLATES as $template) {
            $kind = $template['kind'];
            $path = $directory.DIRECTORY_SEPARATOR.$template['file'];

            if ($this->exists($kind, $template['name'])) {
                continue;
            }

            $key = $kind->slug().'/'.$template['file'];
            $stored = $storage->exists($key);

            if (! $stored && ! is_file($path)) {
                $this->command?->warn("Skipped {$template['name']}: neither {$key} in the store nor {$path} was found.");

                continue;
            }

            $attributes = [
                TemplateField::Name->value => $template['name'],
                TemplateField::Type->value => $template['type'],
            ];

            if (isset($template['company'])) {
                $uuid = AllianceCompany::query()->where('alliance_company_name', $template['company'])->value('uuid');

                if ($uuid === null) {
                    $this->command?->warn("Skipped {$template['name']}: seed the alliance company {$template['company']} first.");

                    continue;
                }

                $attributes['alliance_company_uuid'] = $uuid;
            }

            if (isset($template['adjuster'])) {
                $uuid = $this->adjusterUuid($template['adjuster']);

                if ($uuid === null) {
                    $this->command?->warn("Skipped {$template['name']}: no public adjuster account for seed.public_adjusters.{$template['adjuster']}.");

                    continue;
                }

                $attributes['public_adjuster_uuid'] = $uuid;
            }

            // A stored object is copied down so it passes the same checks as an upload.
            $copy = null;

            if ($stored) {
                $copy = (string) tempnam(sys_get_temp_dir(), 'seed');
                file_put_contents($copy, $files->contents($key));
            }

            try {
                $file = new UploadedFile($copy ?? $path, $template['file'], test: true);

                // The same contract as an upload through the screen or the API.
                Validator::make(
                    [...$attributes, 'file' => $file],
                    TemplateValidation::rules($kind, creating: true),
                )->validate();

                $stored
                    ? $save->execute($kind, $attributes, null, $uploaderId, existingPath: $key)
                    : $save->execute($kind, $attributes, $file, $uploaderId);
            } catch (ValidationException $exception) {
                $this->command?->warn("Skipped {$template['name']}: {$exception->getMessage()}");

                continue;
            } finally {
                if ($copy !== null) {
                    @unlink($copy);
                }
            }

            $this->command?->info(($stored ? "Recorded {$key}" : "Uploaded {$template['name']}").'.');
        }

        $this->call(W9TemplateSeeder::class);
    }

    private function adjusterUuid(string $adjuster): ?string
    {
        return User::query()
            ->where('email', (string) config("seed.public_adjusters.{$adjuster}"))
            ->whereHas('roles', static fn (Builder $role): Builder => $role->where('name', RoleName::PublicAdjuster->value))
            ->first(['uuid'])
            ?->uuid;
    }

    private function exists(TemplateKind $kind, string $name): bool
    {
        return $kind->query()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where($kind->newModel()::column(TemplateField::Name), $name)
            ->exists();
    }
}
