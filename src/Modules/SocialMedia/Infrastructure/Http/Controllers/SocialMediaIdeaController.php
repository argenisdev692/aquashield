<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\SocialMedia\Application\DTOs\SocialMediaIdeaInputData;
use Modules\SocialMedia\Application\Ports\SocialMediaIdeaRepositoryPort;

/**
 * The persisted idea bank. Ideas are personal to the creator: update/delete
 * are scoped by `created_by`, so a known UUID is not enough to mutate another
 * user's idea (OWASP API1).
 */
final readonly class SocialMediaIdeaController
{
    public function store(
        SocialMediaIdeaInputData $data,
        Request $request,
        SocialMediaIdeaRepositoryPort $ideas,
    ): RedirectResponse {
        $ideas->create([
            ...$data->toArray(),
            'source' => 'manual',
            'created_by' => (int) $request->user()->getAuthIdentifier(),
        ]);

        return back()->with('success', __('Idea saved.'));
    }

    public function update(
        string $uuid,
        SocialMediaIdeaInputData $data,
        Request $request,
        SocialMediaIdeaRepositoryPort $ideas,
    ): RedirectResponse {
        $idea = $ideas->update(
            $uuid,
            (int) $request->user()->getAuthIdentifier(),
            $data->toArray(),
        );

        abort_if($idea === null, 404);

        return back()->with('success', __('Idea updated.'));
    }

    public function destroy(
        string $uuid,
        Request $request,
        SocialMediaIdeaRepositoryPort $ideas,
    ): RedirectResponse {
        abort_unless(
            $ideas->delete($uuid, (int) $request->user()->getAuthIdentifier()),
            404,
        );

        return back()->with('success', __('Idea deleted.'));
    }
}
