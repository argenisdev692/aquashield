<?php

declare(strict_types=1);

namespace Modules\Claims\Providers;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\Claims\Models\Claim;
use Modules\Claims\Models\ClaimAlliance;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\Property;
use Modules\InsuranceCompanies\Models\InsuranceCompany;
use Modules\MortgageCompanies\Models\MortgageCompany;
use Modules\PublicCompanies\Models\PublicCompany;
use Modules\TypeDamages\Models\TypeDamage;

final class ClaimsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');

        Route::middleware('api')
            ->prefix('api')
            ->group(__DIR__.'/../Routes/api.php');

        $this->registerInverseRelations();
        $this->keepClaimedRecords();
    }

    /** The other side of the claim's foreign keys, without the owners importing this module. */
    private function registerInverseRelations(): void
    {
        foreach ([
            [Property::class, 'claims', 'property_id'],
            [Customer::class, 'claims', 'customer_id'],
            [TypeDamage::class, 'claims', 'type_damage_id'],
            [ClaimStatus::class, 'claims', 'claim_status_id'],
            [InsuranceCompany::class, 'claims', 'insurance_company_id'],
            [PublicCompany::class, 'claims', 'public_company_id'],
            [MortgageCompany::class, 'claims', 'mortgage_company_id'],
            [User::class, 'referredClaims', 'user_id_ref_by'],
        ] as [$model, $relation, $foreignKey]) {
            $model::resolveRelationUsing($relation, static fn (Model $parent) => $parent->hasMany(Claim::class, $foreignKey));
        }

        AllianceCompany::resolveRelationUsing(
            'claimAssignments',
            static fn (AllianceCompany $company) => $company->hasMany(ClaimAlliance::class),
        );
    }

    /**
     * A property or a claimant with claims is not deleted. Customers and
     * properties delete row by row inside a transaction, so this refuses the
     * whole request.
     */
    private function keepClaimedRecords(): void
    {
        Property::deleting(static function (Property $property): void {
            if (Claim::query()->where('property_id', $property->id)->exists()) {
                throw ValidationException::withMessages([
                    'uuids' => 'A property with claims cannot be deleted. Delete its claims first.',
                ]);
            }
        });

        Customer::deleting(static function (Customer $customer): void {
            if (Claim::query()->where('customer_id', $customer->id)->exists()) {
                throw ValidationException::withMessages([
                    'uuids' => 'A customer with claims cannot be deleted. Delete their claims first.',
                ]);
            }
        });
    }
}
