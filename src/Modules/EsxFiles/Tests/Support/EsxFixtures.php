<?php

declare(strict_types=1);

namespace Modules\EsxFiles\Tests\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\EsxFiles\Models\EsxFile;
use ZipArchive;

/** Builders shared by the ESX tests: real users with the seeded grants, real zips, real objects. */
final class EsxFixtures
{
    /** A user holding a seeded role, so a test runs with the grants production gives it. */
    public static function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::query()->where('name', $role)->where('guard_name', 'web')->firstOrFail());

        return $user;
    }

    /** A zip with one entry, uploaded as `$name`. */
    public static function upload(string $name = 'Smith claim.esx', string $entry = 'XACTDOC.ZIPXML'): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'esx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString($entry, '<XACTDOC/>');
        $zip->addFromString('1.JPG', 'photo');
        $zip->close();

        return new UploadedFile($path, $name, 'application/octet-stream', null, true);
    }

    /** An uploaded estimate that really sits on the fake private disk. */
    public static function file(User $owner, string $name = 'Estimate'): EsxFile
    {
        $file = EsxFile::factory()->create(['file_name' => $name, 'uploaded_by' => $owner->id]);
        Storage::disk('r2_private')->put($file->file_path, 'zip bytes');

        return $file;
    }

    public static function share(EsxFile $file, User $adjuster, ?User $by = null): void
    {
        $file->assignees()->attach($adjuster->id, ['assigned_by' => $by?->id]);
    }
}
