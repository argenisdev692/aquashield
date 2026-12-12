<?php

declare(strict_types=1);

namespace Modules\Customers\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Models\Customer;

/**
 * The only restore path of customers, web and API. A deleted customer gave up
 * its e-mail, so one that was taken since cannot return. The partial unique
 * index backs the check for a request that races this one.
 */
final readonly class RestoreCustomersAction
{
    /**
     * @param array<int, string> $uuids
     * @return int customers restored; unknown and active ids are skipped
     */
    public function execute(array $uuids): int
    {
        try {
            return DB::transaction(static function () use ($uuids): int {
                /** @var list<string> $emails */
                $emails = Customer::query()
                    ->onlyTrashed()
                    ->whereIn('uuid', $uuids)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->pluck('email')
                    ->map(static fn (string $email): string => mb_strtolower($email))
                    ->all();

                $takenByActive = $emails !== []
                    && Customer::query()->whereIn(DB::raw('lower(email)'), $emails)->exists();

                if ($takenByActive || count($emails) !== count(array_unique($emails))) {
                    throw ValidationException::withMessages([
                        'uuids' => 'Another customer now uses the e-mail of a customer you are restoring.',
                    ]);
                }

                return Customer::query()->restoreEach($uuids);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'uuids' => 'Another customer now uses the e-mail of a customer you are restoring.',
            ]);
        }
    }
}
