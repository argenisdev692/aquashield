<?php

declare(strict_types=1);

namespace Modules\Claims\Queries;

use App\Models\User;
use Modules\Users\Enums\UserStatus;
use Shared\Support\SearchPattern;

/** The people a claim manager can put on a claim: active accounts only. */
final class AssignablePeopleQuery
{
    /** @return array<string, string> uuid => full name */
    public function options(?string $search, bool $publicAdjustersOnly, int $limit): array
    {
        $query = User::query()->where('status', UserStatus::Active->value);

        if ($publicAdjustersOnly) {
            $query->publicAdjusters();
        }

        foreach (preg_split('/\s+/u', trim((string) $search), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $query->where(static function ($name) use ($word): void {
                $name->where(static fn ($first) => SearchPattern::apply($first, 'first_name', $word))
                    ->orWhere(static fn ($last) => SearchPattern::apply($last, 'last_name', $word));
            });
        }

        $options = [];

        foreach ($query->orderBy('first_name')->orderBy('uuid')->limit($limit)->get(['uuid', 'first_name', 'last_name']) as $user) {
            $options[$user->uuid] = trim($user->first_name.' '.$user->last_name);
        }

        return $options;
    }
}
