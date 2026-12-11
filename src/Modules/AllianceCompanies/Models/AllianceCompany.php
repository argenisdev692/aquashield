<?php

declare(strict_types=1);

namespace Modules\AllianceCompanies\Models;

use App\Models\User;
use Database\Factories\AllianceCompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\DocumentTemplates\Models\DocumentTemplateAlliance;
use Shared\Infrastructure\Persistence\Catalog\CatalogBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * @property string $alliance_company_name
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $website
 * @property int|null $user_id
 * @property-read User|null $user
 *
 * @mixin \Eloquent
 */
#[Table('alliance_companies')]
#[Fillable(['alliance_company_name', 'address', 'phone', 'email', 'website'])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class AllianceCompany extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<AllianceCompany>> */
    use HasBuilder;

    /** @use HasFactory<AllianceCompanyFactory> */
    use HasFactory;

    public static function nameColumn(): string
    {
        return 'alliance_company_name';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['alliance_company_name', 'address', 'phone', 'email', 'website'];
    }

    /** @return list<string> */
    public static function listRelations(): array
    {
        return ['user:id,uuid,first_name,last_name'];
    }

    /**
     * Who added the record. Audit metadata, not row ownership.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<DocumentTemplateAlliance, $this> */
    public function documentTemplates(): HasMany
    {
        return $this->hasMany(DocumentTemplateAlliance::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'user_id' => 'integer',
        ];
    }

    protected static function newFactory(): AllianceCompanyFactory
    {
        return AllianceCompanyFactory::new();
    }
}
