<?php

declare(strict_types=1);

namespace Modules\Claims\Actions;

use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\CauseOfLosses\Models\CauseOfLoss;
use Modules\Claims\Jobs\GenerateClaimAgreementJob;
use Modules\Claims\Models\Claim;
use Modules\Claims\Models\ClaimAlliance;
use Modules\Claims\Support\ClaimAccess;
use Modules\Claims\Support\ClaimCompanies;
use Modules\Claims\Support\ClaimValidation;
use Modules\ClaimStatuses\Models\ClaimStatus;
use Modules\CompanyData\Models\CompanyData;
use Modules\TypeDamages\Models\TypeDamage;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\CustomerDirectory;
use Shared\Domain\Ports\PropertyDirectory;
use Shared\Domain\ValueObjects\ContactCard;
use Shared\Support\StaleEditRule;
use Throwable;

/**
 * The only create and update path of a claim, web and API. Everything it
 * registers on the way (claimant, property, companies) commits with the claim or
 * not at all.
 *
 * Invariants held here:
 * - a claimant set on a claim has a first name, last name, e-mail and cell phone;
 * - a claimant set on a claim is on the claim's property;
 * - only someone who manages properties puts an existing customer on a property;
 * - a new person joins a property already on file only through someone who
 *   manages properties or who registered that one;
 * - only a claim manager gives a claim to someone else;
 * - every claim is numbered here, never by the caller;
 * - a new claim is dated today, in the business time zone;
 * - an identical filing is refused for a while.
 *
 * @phpstan-import-type ClaimInput from ClaimValidation
 */
final readonly class SaveClaimAction
{
    /** How long an identical filing is refused, in seconds. */
    private const int RESUBMIT_SECONDS = 60;

    public function __construct(
        private CustomerDirectory $customers,
        private PropertyDirectory $properties,
        private ClaimCompanies $companies,
        private AuditPort $audit,
    ) {}

    /**
     * @param ClaimInput $input validated with `ClaimValidation`
     * @param string|null $uuid the claim to update, null to create one
     * @param string|null $seenUpdatedAt the `updated_at` the editor read, see `StaleEditRule`
     *
     * @throws ValidationException|AuthorizationException
     */
    public function execute(array $input, User $actor, ?string $uuid = null, ?string $seenUpdatedAt = null): Claim
    {
        $creating = $uuid === null;

        // A new claim has no unique value of its own, so a double post or a
        // retried request is recognised by who sent it and what it says.
        $filing = $creating
            ? 'claims:filing:'.$actor->id.':'.hash('xxh128', json_encode($input, JSON_THROW_ON_ERROR))
            : null;

        if ($filing !== null && ! Cache::add($filing, true, self::RESUBMIT_SECONDS)) {
            throw ValidationException::withMessages([
                'claim_internal_id' => 'This claim was just filed. Check the claim list before filing it again.',
            ]);
        }

        try {
            // Two claims filed at once can draw the same number; the loser draws again.
            $claim = retry(
                $creating ? 5 : 1,
                fn (): Claim => DB::transaction(fn (): Claim => $this->save($input, $actor, $uuid, $seenUpdatedAt), attempts: 3),
                when: static fn (Throwable $exception): bool => $exception instanceof UniqueConstraintViolationException
                    && in_array('claim_internal_id', $exception->columns, true),
            );
        } catch (UniqueConstraintViolationException $exception) {
            if ($filing !== null) {
                Cache::forget($filing);
            }

            if (! in_array('claim_internal_id', $exception->columns, true)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['claim_internal_id' => 'The claim could not be numbered. Submit it again.']);
        } catch (Throwable $exception) {
            // Nothing was saved, so the same request may be sent again.
            if ($filing !== null) {
                Cache::forget($filing);
            }

            throw $exception;
        }

        if ($uuid === null) {
            GenerateClaimAgreementJob::dispatch($claim->uuid, $actor->id)->afterCommit();
        }

        return $claim;
    }

    /** @param ClaimInput $input */
    private function save(array $input, User $actor, ?string $uuid, ?string $seenUpdatedAt): Claim
    {
        if ($uuid === null) {
            $claim = new Claim;
        } else {
            $claim = Claim::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();
            ClaimAccess::assertReaches($actor, $claim);
            StaleEditRule::assertUnchanged($claim->updated_at, $seenUpdatedAt);
        }

        $claim->fill(Arr::only($input, $claim->getFillable()));

        if (! $claim->exists) {
            $claim->claim_internal_id = $this->nextInternalId();
            $claim->claim_date = CarbonImmutable::today((string) config('claims.timezone'));
        }

        $this->assignReferrer($claim, $input, $actor);
        $this->assignCatalogs($claim, $input);
        $this->assignParties($claim, $input, $actor);
        $this->assignCompanies($claim, $input, $actor);

        if (! $claim->exists) {
            $company = CompanyData::query()->first(['id', 'signature_path']);
            $claim->company_data_id = $company?->id;
            $claim->signature_path = $company?->signature_path;
        }

        $claim->save();

        $causesChanged = $this->syncCauses($claim, $input, $actor);
        $alliancesChanged = $this->syncAlliances($claim, $input);

        // A change to a relation alone still has to move the version an editor compares.
        if (($causesChanged || $alliancesChanged) && ! $claim->wasRecentlyCreated && ! $claim->wasChanged()) {
            $claim->touch();
        }

        return $claim;
    }

    /**
     * `AQ-000123`: one past the last claim registered, skipping any number
     * already held. Deleted claims keep theirs.
     */
    private function nextInternalId(): string
    {
        $claims = Claim::query()->withoutGlobalScope(SoftDeletingScope::class);

        // Older claims may carry a number typed by hand; only an `AQ-` one continues the sequence.
        $last = (clone $claims)
            ->where('claim_internal_id', 'like', 'AQ-%')
            ->select(['id', 'claim_internal_id'])
            ->lazyByIdDesc(100)
            ->first(static fn (Claim $claim): bool => preg_match('/^AQ-\d+$/D', $claim->claim_internal_id) === 1);

        $number = $last === null ? 0 : (int) substr($last->claim_internal_id, 3);

        do {
            $candidate = sprintf('AQ-%06d', ++$number);
        } while ((clone $claims)->where('claim_internal_id', $candidate)->exists());

        return $candidate;
    }

    /** @param ClaimInput $input */
    private function assignReferrer(Claim $claim, array $input, User $actor): void
    {
        $uuid = $input['user_ref_by_uuid'] ?? null;

        if ($uuid === null) {
            if (! $claim->exists) {
                $claim->user_id_ref_by = $actor->id;
            }

            return;
        }

        if ($claim->exists && $claim->referrer()->value('uuid') === $uuid) {
            return;
        }

        // Permission before existence, so this cannot be used to probe accounts.
        if ($uuid !== $actor->uuid && ! ClaimAccess::managesAll($actor)) {
            throw new AuthorizationException('Only a claim manager can give a claim to someone else.');
        }

        $referrer = User::query()->where('uuid', $uuid)->first();

        if ($referrer === null || ! $referrer->isActive()) {
            throw ValidationException::withMessages(['user_ref_by_uuid' => 'This person is not available.']);
        }

        $claim->user_id_ref_by = $referrer->id;
    }

    /** @param ClaimInput $input */
    private function assignCatalogs(Claim $claim, array $input): void
    {
        if (isset($input['type_damage_uuid'])) {
            $claim->type_damage_id = $this->catalogId(
                TypeDamage::class,
                'type_damage_uuid',
                $input['type_damage_uuid'],
                $claim->exists ? $claim->type_damage_id : null,
            );
        }

        if (isset($input['claim_status_uuid'])) {
            $claim->claim_status_id = $this->catalogId(
                ClaimStatus::class,
                'claim_status_uuid',
                $input['claim_status_uuid'],
                $claim->exists ? $claim->claim_status_id : null,
            );
        }
    }

    /**
     * The claimant and the property. Both are checked only when they change, so
     * an old claim stays editable after ownership moves on.
     *
     * @param ClaimInput $input
     */
    private function assignParties(Claim $claim, array $input, User $actor): void
    {
        $contact = $this->claimant($input, $actor);
        $currentClaimant = $claim->exists ? $claim->customer_id : null;
        $claimantChanged = $contact !== null && $contact->id !== $currentClaimant;

        if ($claimantChanged) {
            $this->assertReachable($contact, isset($input['customer']) ? 'customer' : 'customer_uuid');
            $claim->customer_id = $contact->id;
        }

        $signers = $this->signers($input, $actor);
        // A person registered by this request may always join; an existing one may not.
        $managesProperties = ClaimAccess::managesProperties($actor);
        $mayAddClaimant = isset($input['customer']) || $managesProperties;

        if (isset($input['property']) && $contact !== null) {
            // Nobody is on a property that is only now being registered.
            if (! $mayAddClaimant) {
                $this->refuseNewLink('customer_uuid');
            }

            foreach ($signers as $index => $signer) {
                if (! $signer['registered'] && ! $managesProperties) {
                    $this->refuseNewLink('signers.'.$index.'.customer_uuid');
                }
            }

            $claim->property_id = $this->under(
                'property',
                fn (): int => $this->properties->createOwnedBy(
                    $input['property'],
                    $contact->uuid,
                    $actor->id,
                    array_map(static fn (array $signer): array => Arr::only($signer, ['customer_uuid', 'role']), $signers),
                ),
            );

            return;
        }

        $currentProperty = $claim->exists ? $claim->property()->value('uuid') : null;
        $property = $input['property_uuid'] ?? $currentProperty;

        if ($property === null || ($property === $currentProperty && ! $claimantChanged)) {
            return;
        }

        // Filing a claim on someone's property is no right to put people on it.
        $mayAddRegistered = $managesProperties || $this->properties->wasRegisteredBy($property, $actor->id);

        $claim->property_id = $this->attach(
            $property,
            $contact->uuid ?? ($currentClaimant === null ? null : $claim->customer()->value('uuid')),
            $input['customer_role'] ?? null,
            roleField: 'customer_role',
            customerField: isset($input['customer']) ? 'customer' : 'customer_uuid',
            mayAdd: isset($input['customer']) ? $mayAddRegistered : $managesProperties,
        );

        foreach ($signers as $index => $signer) {
            $this->attach(
                $property,
                $signer['customer_uuid'],
                $signer['role'],
                roleField: 'signers.'.$index.'.role',
                customerField: 'signers.'.$index.($signer['registered'] ? '.customer' : '.customer_uuid'),
                mayAdd: $signer['registered'] ? $mayAddRegistered : $managesProperties,
            );
        }
    }

    private function refuseNewLink(string $field): never
    {
        throw ValidationException::withMessages([
            $field => 'This customer is not on the property. Only someone who manages properties can add them.',
        ]);
    }

    /**
     * The other signers as existing customers, registering the new ones.
     *
     * @param ClaimInput $input
     * @return list<array{customer_uuid: string, role: string, registered: bool}>
     */
    private function signers(array $input, User $actor): array
    {
        $signers = [];

        foreach ($input['signers'] ?? [] as $index => $entry) {
            $field = 'signers.'.$index.(isset($entry['customer']) ? '.customer' : '.customer_uuid');

            $contact = isset($entry['customer'])
                ? $this->under($field, fn (): ContactCard => $this->customers->create($entry['customer'], $actor->id))
                : $this->customers->find($entry['customer_uuid'])
                    ?? throw ValidationException::withMessages([$field => 'This customer is not available.']);

            $this->assertReachable($contact, $field);
            $signers[] = [
                'customer_uuid' => $contact->uuid,
                'role' => $entry['role'],
                'registered' => isset($entry['customer']),
            ];
        }

        return $signers;
    }

    /** `PropertyDirectory::attach`, with its errors reported under the request fields. */
    private function attach(
        string $property,
        ?string $customer,
        ?string $role,
        string $roleField,
        string $customerField,
        bool $mayAdd,
    ): int {
        try {
            return $this->properties->attach($property, $customer, $role, $mayAdd);
        } catch (ValidationException $exception) {
            $errors = [];

            foreach ($exception->errors() as $key => $messages) {
                $errors[match ($key) {
                    'role' => $roleField,
                    'customer' => $customerField,
                    default => $key,
                }] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }

    /** @param ClaimInput $input */
    private function claimant(array $input, User $actor): ?ContactCard
    {
        if (isset($input['customer'])) {
            return $this->under('customer', fn (): ContactCard => $this->customers->create($input['customer'], $actor->id));
        }

        if (! isset($input['customer_uuid'])) {
            return null;
        }

        return $this->customers->find($input['customer_uuid'])
            ?? throw ValidationException::withMessages(['customer_uuid' => 'This customer is not available.']);
    }

    private function assertReachable(ContactCard $contact, string $field): void
    {
        $missing = array_keys(array_filter([
            'first name' => trim($contact->firstName) === '',
            'last name' => trim($contact->lastName ?? '') === '',
            'e-mail' => trim($contact->email) === '',
            'cell phone' => trim($contact->cellPhone ?? '') === '',
        ]));

        if ($missing !== []) {
            throw ValidationException::withMessages([
                $field => 'Complete the customer before filing the claim: '.implode(', ', $missing).'.',
            ]);
        }
    }

    /** @param ClaimInput $input */
    private function assignCompanies(Claim $claim, array $input, User $actor): void
    {
        foreach ($this->companies->all() as $key => $directory) {
            $column = $key.'_id';

            if (isset($input[$key])) {
                $claim->setAttribute($column, $this->under($key, fn (): int => $directory->findOrCreate($input[$key], $actor->id)));

                continue;
            }

            if (! array_key_exists($key.'_uuid', $input)) {
                continue;
            }

            $uuid = $input[$key.'_uuid'];

            if ($uuid === null) {
                $claim->setAttribute($column, null);

                continue;
            }

            // The company already on the claim may have been deleted since.
            if ($claim->exists && $uuid === $claim->{Str::camel($key)}()->value('uuid')) {
                continue;
            }

            $claim->setAttribute($column, $directory->idFor($uuid)
                ?? throw ValidationException::withMessages([$key.'_uuid' => 'This company is not available.']));
        }
    }

    /** @param ClaimInput $input */
    private function syncCauses(Claim $claim, array $input, User $actor): bool
    {
        if (! isset($input['cause_of_loss_uuids'])) {
            return false;
        }

        $attached = $claim->causesOfLoss()->pluck('cause_of_losses.id', 'cause_of_losses.uuid');
        $ids = [];

        foreach (array_values($input['cause_of_loss_uuids']) as $index => $uuid) {
            $ids[] = $attached->get($uuid)
                ?? $this->catalogId(CauseOfLoss::class, 'cause_of_loss_uuids.'.$index, $uuid, null);
        }

        $changes = $claim->causesOfLoss()->sync($ids);

        if ($changes['attached'] === [] && $changes['detached'] === []) {
            return false;
        }

        // A pivot sync fires no model events, so it is audited here.
        $this->audit->log('claim.causes_changed', $claim, [
            'attached' => array_values($changes['attached']),
            'detached' => array_values($changes['detached']),
        ], $actor, 'claim');

        return true;
    }

    /** @param ClaimInput $input */
    private function syncAlliances(Claim $claim, array $input): bool
    {
        if (! isset($input['alliances'])) {
            return false;
        }

        $current = $claim->alliances()
            ->with('allianceCompany:id,uuid')
            ->get()
            ->keyBy(static fn (ClaimAlliance $row): string => $row->allianceCompany->uuid);
        $changed = false;

        foreach (array_values($input['alliances']) as $index => $entry) {
            $row = $current->pull($entry['alliance_company_uuid']);

            if ($row === null) {
                $claim->alliances()->create([
                    'alliance_company_id' => $this->catalogId(
                        AllianceCompany::class,
                        'alliances.'.$index.'.alliance_company_uuid',
                        $entry['alliance_company_uuid'],
                        null,
                    ),
                    'assignment_date' => $entry['assignment_date'],
                ]);
                $changed = true;

                continue;
            }

            $row->fill(['assignment_date' => $entry['assignment_date']]);

            if ($row->isDirty()) {
                $row->save();
                $changed = true;
            }
        }

        // One by one, so each removal is audited.
        $current->each(static fn (ClaimAlliance $row) => $row->delete());

        return $changed || $current->isNotEmpty();
    }

    /**
     * The key of an active catalogue record. The one already on the claim stays
     * valid after it is deleted.
     *
     * @param class-string<Model> $model
     */
    private function catalogId(string $model, string $field, string $uuid, ?int $current): int
    {
        $record = $model::query()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->first(['id', 'deleted_at']);

        if ($record === null || ($record->getAttribute('deleted_at') !== null && $record->getKey() !== $current)) {
            throw ValidationException::withMessages([$field => 'This record is not available.']);
        }

        return (int) $record->getKey();
    }

    /**
     * Report another module's validation errors under the field the claim
     * request sent them in.
     *
     * @template TReturn
     *
     * @param Closure(): TReturn $step
     * @return TReturn
     */
    private function under(string $field, Closure $step): mixed
    {
        try {
            return $step();
        } catch (ValidationException $exception) {
            $errors = [];

            foreach ($exception->errors() as $key => $messages) {
                $errors[$field.'.'.$key] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }
}
