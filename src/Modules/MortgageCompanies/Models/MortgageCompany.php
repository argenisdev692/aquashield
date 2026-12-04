<?php

declare(strict_types=1);

namespace Modules\MortgageCompanies\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\MortgageCompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Shared\Infrastructure\Persistence\Catalog\CatalogBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * @property string $mortgage_company_name
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $website
 * @property string|null $source_url
 * @property CarbonImmutable|null $verified_at
 * @property int|null $user_id
 * @property-read User|null $user
 *
 * @mixin \Eloquent
 */
#[Table('mortgage_companies')]
#[Fillable(['mortgage_company_name', 'address', 'phone', 'email', 'website', 'source_url', 'verified_at'])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class MortgageCompany extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<MortgageCompany>> */
    use HasBuilder;

    /** @use HasFactory<MortgageCompanyFactory> */
    use HasFactory;

    public static function nameColumn(): string
    {
        return 'mortgage_company_name';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['mortgage_company_name', 'address', 'phone', 'email', 'website'];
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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'user_id' => 'integer',
            'verified_at' => 'immutable_date',
        ];
    }

    protected static function newFactory(): MortgageCompanyFactory
    {
        return MortgageCompanyFactory::new();
    }
}
