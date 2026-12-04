<?php

declare(strict_types=1);

namespace Modules\InsuranceCompanies\Models;

use App\Models\User;
use Database\Factories\InsuranceCompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Shared\Infrastructure\Persistence\Catalog\CatalogBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * @property string $insurance_company_name
 * @property string|null $address
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $website
 * @property int|null $user_id
 * @property-read User|null $user
 *
 * @mixin \Eloquent
 */
#[Table('insurance_companies')]
#[Fillable(['insurance_company_name', 'address', 'phone', 'email', 'website'])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class InsuranceCompany extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<InsuranceCompany>> */
    use HasBuilder;

    /** @use HasFactory<InsuranceCompanyFactory> */
    use HasFactory;

    public static function nameColumn(): string
    {
        return 'insurance_company_name';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['insurance_company_name', 'address', 'phone', 'email', 'website'];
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
        ];
    }

    protected static function newFactory(): InsuranceCompanyFactory
    {
        return InsuranceCompanyFactory::new();
    }
}
