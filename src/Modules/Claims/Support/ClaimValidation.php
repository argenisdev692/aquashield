<?php

declare(strict_types=1);

namespace Modules\Claims\Support;

use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Shared\Domain\Ports\CustomerDirectory;
use Shared\Domain\Ports\PropertyDirectory;
use Shared\Support\StaleEditRule;

/**
 * The single write contract of a claim, shared by the web and the API. The
 * inline customer, property and company fields are the contract of the module
 * that owns them; claim intake only adds that the claimant needs a cell phone.
 *
 * This guards the shape. Whether a referenced record exists is decided once,
 * under lock, by `SaveClaimAction`.
 *
 * The inline `customer`, `property` and company records are the contracts of
 * their own modules, so their fields are not spelled out here.
 *
 * @phpstan-type ClaimSignerInput array{role: string, customer_uuid?: string|null, customer?: array<string, mixed>|null}
 * @phpstan-type ClaimInput array{
 *     claim_internal_id?: string,
 *     policy_number?: string,
 *     claim_number?: string|null,
 *     type_damage_uuid?: string,
 *     claim_status_uuid?: string,
 *     user_ref_by_uuid?: string,
 *     date_of_loss?: string|null,
 *     claim_date?: string|null,
 *     work_date?: string|null,
 *     number_of_floors?: int|string|null,
 *     description_of_loss?: string|null,
 *     damage_description?: string|null,
 *     scope_of_work?: string|null,
 *     customer_reviewed?: bool|int|string|null,
 *     customer_uuid?: string|null,
 *     customer?: array<string, mixed>|null,
 *     property_uuid?: string|null,
 *     property?: array<string, mixed>|null,
 *     customer_role?: string|null,
 *     signers?: list<ClaimSignerInput>,
 *     cause_of_loss_uuids?: array<int, string>,
 *     alliances?: array<int, array{alliance_company_uuid: string, assignment_date: string}>,
 *     insurance_company?: array<string, mixed>|null,
 *     insurance_company_uuid?: string|null,
 *     public_company?: array<string, mixed>|null,
 *     public_company_uuid?: string|null,
 *     mortgage_company?: array<string, mixed>|null,
 *     mortgage_company_uuid?: string|null
 * }
 */
final readonly class ClaimValidation
{
    private const array TEXT_KEYS = ['claim_internal_id', 'claim_number', 'policy_number'];

    /** The names that do not follow from the field itself. */
    private const array NAMES = [
        'claim_internal_id' => 'claim number',
        'claim_number' => 'insurer claim number',
        'claim_status_uuid' => 'status',
        'type_damage_uuid' => 'damage type',
        'user_ref_by_uuid' => 'referred by',
        'cause_of_loss_uuids' => 'causes of loss',
        'cause_of_loss_uuids.*' => 'cause of loss',
    ];

    public function __construct(
        private CustomerDirectory $customers,
        private PropertyDirectory $properties,
        private ClaimCompanies $companies,
    ) {}

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> only the keys it rewrote
     */
    public function normalize(array $input): array
    {
        $normalized = [];

        foreach (self::TEXT_KEYS as $key) {
            if (is_string($input[$key] ?? null)) {
                $normalized[$key] = Str::squish($input[$key]);
            }
        }

        if (is_array($input['customer'] ?? null)) {
            $normalized['customer'] = $this->customers->normalizeInput($input['customer']);
        }

        if (is_array($input['property'] ?? null)) {
            $normalized['property'] = $this->properties->normalizeInput($input['property']);
        }

        if (is_array($input['signers'] ?? null)) {
            $normalized['signers'] = array_map(
                fn (mixed $signer): mixed => is_array($signer) && is_array($signer['customer'] ?? null)
                    ? [...$signer, 'customer' => $this->customers->normalizeInput($signer['customer'])]
                    : $signer,
                $input['signers'],
            );
        }

        foreach ($this->companies->all() as $key => $directory) {
            if (is_array($input[$key] ?? null)) {
                $normalized[$key] = $directory->normalizeInput($input[$key]);
            }
        }

        return $normalized;
    }

    /**
     * @param string|null $uuid the claim being updated; null to create one
     * @return array<string, array<int, mixed>>
     */
    public function rules(?string $uuid = null): array
    {
        $partial = $uuid !== null;
        $required = [...($partial ? ['sometimes'] : []), 'bail', 'required'];

        $rules = [
            // Left out on a new claim, `SaveClaimAction` numbers it.
            'claim_internal_id' => [...($partial ? $required : ['sometimes', 'nullable']), 'string', 'max:100', Rule::unique('claims', 'claim_internal_id')->ignore($uuid, 'uuid')],
            'policy_number' => [...$required, 'string', 'max:100'],
            'claim_number' => ['sometimes', 'nullable', 'string', 'max:100'],
            'type_damage_uuid' => [...$required, 'uuid'],
            'claim_status_uuid' => [...$required, 'uuid'],
            'user_ref_by_uuid' => ['sometimes', 'required', 'uuid'],
            'date_of_loss' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'claim_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'work_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'number_of_floors' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:200'],
            'description_of_loss' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'damage_description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'scope_of_work' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'customer_reviewed' => ['sometimes', 'nullable', 'boolean'],
            'customer_role' => ['sometimes', 'nullable', 'string', Rule::in(array_keys($this->properties->joinableRoles()))],
            'cause_of_loss_uuids' => ['sometimes', 'array', 'max:30'],
            'cause_of_loss_uuids.*' => ['required', 'uuid', 'distinct'],
            'alliances' => ['sometimes', 'array', 'max:20'],
            'alliances.*.alliance_company_uuid' => ['required', 'uuid', 'distinct'],
            'alliances.*.assignment_date' => ['required', 'date_format:Y-m-d'],
        ];

        foreach ($this->companies->all() as $key => $directory) {
            $rules[$key.'_uuid'] = ['sometimes', 'nullable', 'uuid', 'prohibits:'.$key];
            $rules += $this->inline($key, $directory->inputRules());
        }

        if ($partial) {
            // Who and where change by picking an existing record; a new one is registered in its own module.
            return $rules + [
                'customer_uuid' => ['sometimes', 'required', 'uuid'],
                'property_uuid' => ['sometimes', 'required', 'uuid'],
                'customer' => ['prohibited'],
                'property' => ['prohibited'],
                'signers' => ['prohibited'],
                ...StaleEditRule::rules(),
            ];
        }

        $customer = $this->customers->inputRules();
        $customer['cell_phone'] = ['bail', 'required', ...array_values(array_diff($customer['cell_phone'], ['sometimes', 'nullable']))];

        return $rules
            + [
                'customer_uuid' => ['required_without:customer', 'nullable', 'uuid', 'prohibits:customer'],
                'property_uuid' => ['required_without:property', 'nullable', 'uuid', 'prohibits:property'],
            ]
            + $this->inline('customer', $customer, orElse: 'customer_uuid')
            + $this->inline('property', $this->properties->inputRules(), orElse: 'property_uuid')
            + $this->signers($customer);
    }

    /**
     * Field names as a person reads them in a message.
     *
     * @param array<string, array<int, mixed>> $rules
     * @return array<string, string>
     */
    public function attributes(array $rules): array
    {
        $names = [];

        foreach (array_keys($rules) as $field) {
            $names[$field] = self::NAMES[$field] ?? self::readable($field);
        }

        return $names;
    }

    /** `signers.*.customer.email` reads "signer customer email". */
    private static function readable(string $field): string
    {
        $words = [];

        foreach (explode('.', str_replace(['signers', 'alliances'], ['signer', 'alliance'], $field)) as $part) {
            if ($part === '*') {
                continue;
            }

            $word = str_replace(['_uuid', '_'], ['', ' '], $part);
            $owner = array_last($words);

            // `insurance_company.insurance_company_name` says its owner once.
            if ($owner !== null && str_starts_with($word, $owner)) {
                array_pop($words);
            }

            $words[] = $word;
        }

        return implode(' ', $words);
    }

    /**
     * The people who sign besides the claimant. Each holds one joinable place on
     * the property, so there are never more signers than places.
     *
     * @param array<string, array<int, mixed>> $customer the write contract of a new claimant
     * @return array<string, array<int, mixed>>
     */
    private function signers(array $customer): array
    {
        $roles = array_keys($this->properties->joinableRoles());
        $rules = $this->inline('signers.*.customer', $customer, orElse: 'signers.*.customer_uuid');

        // Two new people in one request are not yet in the table the unique rule reads.
        array_push($rules['signers.*.customer.email'], 'distinct:ignore_case', 'different:customer.email');

        return [
            'signers' => ['sometimes', 'list', 'max:'.count($roles)],
            'signers.*' => ['array:role,customer_uuid,customer'],
            'signers.*.role' => ['bail', 'required', 'string', Rule::in($roles), 'distinct'],
            'signers.*.customer_uuid' => [
                'required_without:signers.*.customer', 'nullable', 'uuid',
                'prohibits:signers.*.customer', 'different:customer_uuid', 'distinct:ignore_case',
            ],
        ] + $rules;
    }

    /**
     * Nest another module's rules under `$key`. A required field is required only
     * when the object is sent.
     *
     * @param array<string, array<int, mixed>> $fields
     * @param string|null $orElse the reference that makes the object unnecessary
     * @return array<string, array<int, mixed>>
     */
    private function inline(string $key, array $fields, ?string $orElse = null): array
    {
        $rules = [$key => [
            ...($orElse === null ? ['sometimes'] : ['required_without:'.$orElse]),
            'nullable',
            'array:'.implode(',', array_keys($fields)),
            'min:1',
        ]];

        foreach ($fields as $field => $fieldRules) {
            $rules[$key.'.'.$field] = array_map(
                static fn (mixed $rule): mixed => $rule === 'required' ? 'required_with:'.$key : $rule,
                $fieldRules,
            );
        }

        return $rules;
    }
}
