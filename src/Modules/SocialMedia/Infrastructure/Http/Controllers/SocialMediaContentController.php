<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\SocialMedia\Application\Commands\BulkDeleteSocialMediaContentHandler;
use Modules\SocialMedia\Application\Commands\BulkRestoreSocialMediaContentHandler;
use Modules\SocialMedia\Application\Commands\DeleteSocialMediaContentHandler;
use Modules\SocialMedia\Application\Commands\PublishDueSocialMediaContentHandler;
use Modules\SocialMedia\Application\Commands\PublishSocialMediaContentHandler;
use Modules\SocialMedia\Application\Commands\RegenerateSocialMediaPlatformImageHandler;
use Modules\SocialMedia\Application\Commands\RestoreSocialMediaContentHandler;
use Modules\SocialMedia\Application\Commands\UpdateSocialMediaContentHandler;
use Modules\SocialMedia\Application\DTOs\SocialMediaContentCollectionData;
use Modules\SocialMedia\Application\DTOs\SocialMediaContentData;
use Modules\SocialMedia\Application\DTOs\SocialMediaContentFilterData;
use Modules\SocialMedia\Application\DTOs\UpdateSocialMediaContentData;
use Modules\SocialMedia\Application\Ports\SocialMediaContentRepositoryPort;
use Modules\SocialMedia\Application\Ports\SocialMediaIdeaRepositoryPort;
use Modules\SocialMedia\Application\Queries\GetSocialMediaContentDetailHandler;
use Modules\SocialMedia\Application\Queries\GetSocialMediaContentHandler;
use Modules\SocialMedia\Domain\Enums\SocialMediaImageMode;
use Modules\SocialMedia\Infrastructure\Http\Requests\PublishSocialMediaContentRequest;
use Modules\SocialMedia\Infrastructure\Http\Requests\RegenerateSocialMediaPlatformImageRequest;
use Shared\Application\DTOs\BulkUuidsData;
use Shared\Domain\Enums\Permission;

/**
 * Social media content management. Every route is authorized via
 * `permission:*_SOCIAL_MEDIA` middleware (not roles) — see Routes. There is no
 * `create`/`store`: content is always AI-born via
 * {@see SocialMediaAiAssistController} —
 * this controller only reviews, edits, publishes, and manages the lifecycle
 * of an already-generated package.
 */
final readonly class SocialMediaContentController
{
    public function index(Request $request, SocialMediaContentRepositoryPort $repository): InertiaResponse|JsonResponse
    {
        $filters = SocialMediaContentFilterData::validateAndCreate($request);
        $content = $repository->paginate($filters, min(max($request->integer('per_page', 15), 1), 100));

        return match ($request->expectsJson()) {
            true => response()->json($content),
            false => Inertia::render('SocialMedia/Index', [
                'content' => SocialMediaContentCollectionData::fromPaginator($content),
                'filters' => $filters,
                'canCreate' => (bool) $request->user()?->can(Permission::CreateSocialMedia->value),
                'canView' => (bool) $request->user()?->can(Permission::ViewSocialMedia->value),
                'canDelete' => (bool) $request->user()?->can(Permission::DeleteSocialMedia->value),
                'canRestore' => (bool) $request->user()?->can(Permission::RestoreSocialMedia->value),
                'canPublish' => (bool) $request->user()?->can(Permission::PublishSocialMedia->value),
                'canExport' => (bool) $request->user()?->can(Permission::ExportSocialMedia->value),
                'canBulkDelete' => (bool) $request->user()?->can(Permission::BulkDeleteSocialMedia->value),
                'canBulkRestore' => (bool) $request->user()?->can(Permission::BulkRestoreSocialMedia->value),
            ]),
        };
    }

    public function create(Request $request, SocialMediaIdeaRepositoryPort $ideas): InertiaResponse
    {
        $userId = $request->user()?->getAuthIdentifier();

        return Inertia::render('SocialMedia/Create', [
            'ideas' => $ideas->latestForUser($userId !== null ? (int) $userId : null, 50),
            'canCreateIdea' => (bool) $request->user()?->can(Permission::CreateSocialMedia->value),
            'canUpdateIdea' => (bool) $request->user()?->can(Permission::UpdateSocialMedia->value),
            'canDeleteIdea' => (bool) $request->user()?->can(Permission::DeleteSocialMedia->value),
        ]);
    }

    public function edit(string $uuid, GetSocialMediaContentDetailHandler $get, Request $request): InertiaResponse
    {
        return Inertia::render('SocialMedia/Edit', [
            'content' => $get->handle($uuid),
            'canUpdate' => (bool) $request->user()?->can(Permission::UpdateSocialMedia->value),
            'canDelete' => (bool) $request->user()?->can(Permission::DeleteSocialMedia->value),
            'canRestore' => (bool) $request->user()?->can(Permission::RestoreSocialMedia->value),
            'canPublish' => (bool) $request->user()?->can(Permission::PublishSocialMedia->value),
        ]);
    }

    public function update(
        string $uuid,
        UpdateSocialMediaContentData $data,
        GetSocialMediaContentHandler $get,
        UpdateSocialMediaContentHandler $update,
    ): RedirectResponse {
        $update->handle($get->handle($uuid), $data);

        return redirect()
            ->route('social-media.edit', ['uuid' => $uuid])
            ->with('success', __('Content updated.'));
    }

    public function publish(string $uuid, PublishSocialMediaContentRequest $request, GetSocialMediaContentHandler $get, PublishSocialMediaContentHandler $publish): RedirectResponse
    {
        // Human-in-the-loop for AI-born content going live (OWASP LLM06): the
        // wizard confirms explicitly before the status flips. The 403 for
        // unauthorized users still fires first — permission middleware runs
        // before this validation.
        $publish->handle($get->handle($uuid), $request->user());

        return back()->with('success', __('Content marked as published.'));
    }

    public function regeneratePlatformImage(
        string $uuid,
        string $platform,
        RegenerateSocialMediaPlatformImageRequest $request,
        GetSocialMediaContentHandler $get,
        RegenerateSocialMediaPlatformImageHandler $handler,
    ): JsonResponse {
        abort_unless(
            in_array($platform, ['linkedin', 'twitter', 'instagram', 'facebook', 'tiktok'], true),
            422,
        );

        $content = $handler->handle(
            $get->handle($uuid),
            $platform,
            SocialMediaImageMode::from((string) $request->validated('image_mode')),
            $request->user(),
        );

        return response()->json(['data' => SocialMediaContentData::fromRecord($content)]);
    }

    public function destroy(string $uuid, DeleteSocialMediaContentHandler $delete): RedirectResponse
    {
        $delete->handle($uuid);

        return back()->with('success', __('Content suspended.'));
    }

    public function restore(string $uuid, RestoreSocialMediaContentHandler $restore): RedirectResponse
    {
        $restore->handle($uuid);

        return back()->with('success', __('Content restored.'));
    }

    public function bulkDelete(BulkUuidsData $data, BulkDeleteSocialMediaContentHandler $handler): RedirectResponse
    {
        $count = $handler->handle($data);

        return back()->with('success', __(':count content packages suspended.', ['count' => $count]));
    }

    public function bulkRestore(BulkUuidsData $data, BulkRestoreSocialMediaContentHandler $handler): RedirectResponse
    {
        $count = $handler->handle($data);

        return back()->with('success', __(':count content packages restored.', ['count' => $count]));
    }

    /**
     * Runs the scheduled-publish pass now instead of waiting for the next
     * `social-media:publish-scheduled` tick. Only packages already due are
     * published — nothing is pulled forward.
     */
    public function publishDue(PublishDueSocialMediaContentHandler $handler): JsonResponse
    {
        $lock = Cache::lock('social-media:publish-due', 60);

        if (! $lock->get()) {
            return response()->json(['message' => 'Another publish pass is already running.'], 409);
        }

        try {
            $published = $handler->handle();
        } finally {
            $lock->release();
        }

        return response()->json(['data' => ['published' => $published]]);
    }
}
