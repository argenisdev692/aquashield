<?php

declare(strict_types=1);

namespace Modules\Post\Http\Requests;

use Shared\Domain\Enums\Permission;

final class StorePostRequest extends PostMutationRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreatePost->value) ?? false;
    }
}
