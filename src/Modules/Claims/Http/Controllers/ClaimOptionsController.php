<?php

declare(strict_types=1);

namespace Modules\Claims\Http\Controllers;

use App\Models\User;
use Dedoc\Scramble\Attributes\Parameter;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\CauseOfLosses\Models\CauseOfLoss;
use Modules\Claims\Queries\AssignablePeopleQuery;
use Modules\Claims\Queries\CatalogOptionsQuery;
use Modules\Claims\Support\ClaimAccess;
use Modules\Claims\Support\ClaimCompanies;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Modules\TypeDamages\Models\TypeDamage;
use Shared\Application\DTOs\SelectOptionData;
use Shared\Domain\Enums\Permission;
use Shared\Domain\Ports\CustomerDirectory;
use Shared\Domain\Ports\PropertyDirectory;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * Every picker of the claim form, web and API. One endpoint under the claim
 * permissions, so whoever files claims needs no access to the other modules'
 * screens. It returns a value and a label, nothing else.
 */
final readonly class ClaimOptionsController
{
    private const int SEARCH_LIMIT = 20;

    /** @var array<string, class-string<CatalogModel>> */
    private const array CATALOGS = [
        'type-damages' => TypeDamage::class,
        'claim-statuses' => ClaimStatus::class,
        'causes-of-loss' => CauseOfLoss::class,
        'alliance-companies' => AllianceCompany::class,
    ];

    public const array TYPES = [
        'customers', 'properties', 'property-roles', 'insurance-companies', 'public-companies',
        'mortgage-companies', 'assignees', 'public-adjusters', 'type-damages', 'claim-statuses', 'causes-of-loss', 'alliance-companies',
    ];

    public function __construct(
        private CustomerDirectory $customers,
        private PropertyDirectory $properties,
        private ClaimCompanies $companies,
        private AssignablePeopleQuery $people,
        private CatalogOptionsQuery $catalogs,
    ) {}

    /**
     * @response list<SelectOptionData>
     */
    #[PathParameter('type', description: 'Which picker.', type: 'string', example: 'insurance-companies')]
    #[Parameter('query', 'search', type: 'string')]
    #[OpenApiResponse(403, 'Missing the permission, or a people picker asked by a non-manager', type: 'array{message: string}')]
    public function __invoke(Request $request, string $type): JsonResponse
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $term = $request->query('search');
        $search = is_string($term) ? mb_substr($term, 0, 150) : null;
        $companies = $this->companies->all();

        $options = match ($type) {
            'customers' => $this->customers->options(
                $search,
                // Contact data keeps its own right: without it, names only.
                $actor->can(Permission::ViewAnyCustomer->value),
                self::SEARCH_LIMIT,
            ),
            'properties' => $this->properties->options($search, self::SEARCH_LIMIT),
            'property-roles' => $this->properties->joinableRoles(),
            'insurance-companies' => $companies['insurance_company']->options($search, self::SEARCH_LIMIT),
            'public-companies' => $companies['public_company']->options($search, self::SEARCH_LIMIT),
            'mortgage-companies' => $companies['mortgage_company']->options($search, self::SEARCH_LIMIT),
            'assignees' => $this->people($actor, $search),
            'public-adjusters' => $this->people($actor, $search, publicAdjusters: true),
            default => $this->catalogs->options(self::CATALOGS[$type] ?? abort(404), $search),
        };

        return response()->json(SelectOptionData::listOf($options));
    }

    /** @return array<string, string> active staff, or public adjusters, a manager can put on a claim */
    private function people(User $actor, ?string $search, bool $publicAdjusters = false): array
    {
        abort_unless(ClaimAccess::managesAll($actor), 403);

        return $this->people->options($search, $publicAdjusters, self::SEARCH_LIMIT);
    }
}
