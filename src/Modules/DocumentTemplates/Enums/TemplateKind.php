<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Enums;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Modules\DocumentTemplates\Models\DocumentTemplate;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Modules\DocumentTemplates\Models\DocumentTemplateAlliance;
use Modules\DocumentTemplates\Models\TemplateModel;
use Modules\DocumentTemplates\Queries\TemplateBuilder;
use Shared\Domain\Enums\Permission;

/** Everything that differs between the three template resources, in one place. */
enum TemplateKind: string
{
    case General = 'general';
    case Alliance = 'alliance';
    case Adjuster = 'adjuster';

    /** For the code every resource routes to; the route name says which one was hit. */
    public static function ofRequest(Request $request): self
    {
        foreach ([self::Alliance, self::Adjuster] as $kind) {
            if ($request->routeIs('*'.$kind->slug().'.*')) {
                return $kind;
            }
        }

        return self::General;
    }

    /** URL prefix, route name and private storage directory. */
    public function slug(): string
    {
        return match ($this) {
            self::General => 'document-templates',
            self::Alliance => 'document-template-alliances',
            self::Adjuster => 'document-template-adjusters',
        };
    }

    /** Inertia page folder. */
    public function page(): string
    {
        return match ($this) {
            self::General => 'DocumentTemplates',
            self::Alliance => 'DocumentTemplateAlliances',
            self::Adjuster => 'DocumentTemplateAdjusters',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::General => 'document template',
            self::Alliance => 'alliance document template',
            self::Adjuster => 'adjuster document template',
        };
    }

    /**
     * The 422 when the owner already holds its one active document.
     *
     * @return array<string, string>
     */
    public function duplicateMessages(): array
    {
        [$field, $owner] = match ($this) {
            self::General => ['file', 'The company'],
            self::Alliance => ['alliance_company_uuid', 'This alliance company'],
            self::Adjuster => ['public_adjuster_uuid', 'This public adjuster'],
        };

        return [$field => $owner.' already has a document. Replace its file, or delete it first.'];
    }

    public function auditEvent(string $verb): string
    {
        return str_replace(' ', '_', $this->label()).'.'.$verb;
    }

    public function permission(TemplateAbility $ability): Permission
    {
        $subject = match ($this) {
            self::General => 'DOCUMENT_TEMPLATE',
            self::Alliance => 'DOCUMENT_TEMPLATE_ALLIANCE',
            self::Adjuster => 'DOCUMENT_TEMPLATE_ADJUSTER',
        };

        return Permission::from($ability->value.'_'.$subject);
    }

    public function newModel(): TemplateModel
    {
        return match ($this) {
            self::General => new DocumentTemplate,
            self::Alliance => new DocumentTemplateAlliance,
            self::Adjuster => new DocumentTemplateAdjuster,
        };
    }

    /**
     * Every row, whoever is asking: for writes already authorised and for the
     * seeder. A request that reads goes through `queryFor()` or `findFor()`.
     *
     * @return TemplateBuilder<TemplateModel>
     */
    public function query(): TemplateBuilder
    {
        return $this->newModel()->newTemplateQuery();
    }

    /**
     * The rows this user may see.
     *
     * @return TemplateBuilder<TemplateModel>
     */
    public function queryFor(User $actor): TemplateBuilder
    {
        $query = $this->query();
        $ownerId = $this->restrictedOwnerId($actor);

        if ($ownerId !== null) {
            $query->where('public_adjuster_id', $ownerId);
        }

        return $query;
    }

    /**
     * One record, or 403 when it belongs to somebody else.
     *
     * @throws AuthorizationException
     */
    public function findFor(User $actor, string $uuid, bool $withTrashed = false): TemplateModel
    {
        $template = $this->query()->findByUuid($uuid, $withTrashed);
        $ownerId = $this->restrictedOwnerId($actor);

        if ($ownerId !== null && $template->getAttribute('public_adjuster_id') !== $ownerId) {
            throw new AuthorizationException;
        }

        return $template;
    }

    /**
     * The owner rule, in its only place: adjuster templates are limited to their
     * owner unless the user may edit them. By permission, never by role.
     *
     * @return int|null the only owner the user may see, null for no limit
     */
    private function restrictedOwnerId(User $actor): ?int
    {
        if ($this !== self::Adjuster || $actor->can($this->permission(TemplateAbility::Update)->value)) {
            return null;
        }

        return (int) $actor->id;
    }
}
