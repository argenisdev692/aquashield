<?php

declare(strict_types=1);

namespace Modules\Campaigns\Infrastructure\Policies;

use App\Models\User;
use Modules\Campaigns\Domain\Models\CampaignRecord;
use Shared\Domain\Enums\Permission;

/**
 * Object-level authorization for a campaign.
 *
 * The route middleware proves the caller holds a capability; this policy proves
 * the capability applies to THIS row. Without it any editor could rewrite or
 * publish another author's campaign by UUID (OWASP API1).
 *
 * `SUPER_ADMIN` is the only global bypass. A normal `ADMIN` is still bound to
 * the campaigns they created; if the product needs a team-wide admin, that is a
 * deliberate role change, not an implicit one.
 */
final class CampaignPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        return $user->hasRole('SUPER_ADMIN') ? true : null;
    }

    public function view(User $user, CampaignRecord $campaign): bool
    {
        return $user->can(Permission::ViewCampaign->value) && $this->owns($user, $campaign);
    }

    public function update(User $user, CampaignRecord $campaign): bool
    {
        return $user->can(Permission::UpdateCampaign->value) && $this->owns($user, $campaign);
    }

    public function delete(User $user, CampaignRecord $campaign): bool
    {
        return $user->can(Permission::DeleteCampaign->value) && $this->owns($user, $campaign);
    }

    public function restore(User $user, CampaignRecord $campaign): bool
    {
        return $user->can(Permission::RestoreCampaign->value) && $this->owns($user, $campaign);
    }

    public function publish(User $user, CampaignRecord $campaign): bool
    {
        return $user->can(Permission::PublishCampaign->value) && $this->owns($user, $campaign);
    }

    public function approve(User $user, CampaignRecord $campaign): bool
    {
        return $user->can(Permission::UpdateCampaign->value) && $this->owns($user, $campaign);
    }

    public function generateAssets(User $user, CampaignRecord $campaign): bool
    {
        return $user->can(Permission::GenerateCampaign->value) && $this->owns($user, $campaign);
    }

    public function generateVideo(User $user, CampaignRecord $campaign): bool
    {
        return $user->can(Permission::GenerateCampaign->value) && $this->owns($user, $campaign);
    }

    public function assemble(User $user, CampaignRecord $campaign): bool
    {
        return $user->can(Permission::GenerateCampaign->value) && $this->owns($user, $campaign);
    }

    private function owns(User $user, CampaignRecord $campaign): bool
    {
        return $campaign->createdBy !== null && $campaign->createdBy === $user->getKey();
    }
}
