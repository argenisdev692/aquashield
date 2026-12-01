<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Campaigns\Data\GenerateCampaignData;
use Shared\Domain\Enums\Permission;

final class StoreCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CreateCampaign->value) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...GenerateCampaignData::rules(),
            'brief' => ['required', 'string', 'min:20', 'max:5000'],
        ];
    }
}
