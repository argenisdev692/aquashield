<?php

declare(strict_types=1);

namespace Modules\DocumentTemplates\Queries;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Modules\AllianceCompanies\Models\AllianceCompany;
use Modules\DocumentTemplates\Data\DocumentTemplateFilterData;
use Modules\DocumentTemplates\Enums\TemplateField;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Modules\DocumentTemplates\Models\DocumentTemplateAlliance;
use Modules\DocumentTemplates\Models\TemplateModel;
use Shared\Infrastructure\Persistence\AuditedBulkSoftDeletes;
use Shared\Support\SearchPattern;

/**
 * The query vocabulary of every template table: one definition of the list
 * filters, the eager loads and the audited bulk writes.
 *
 * @template TModel of TemplateModel
 *
 * @extends Builder<TModel>
 */
final class TemplateBuilder extends Builder
{
    use AuditedBulkSoftDeletes;

    public function matching(DocumentTemplateFilterData $filters): static
    {
        if ($filters->trashed) {
            $this->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull($this->qualifyColumn('deleted_at'));
        }

        if ($filters->type !== null) {
            $this->where($this->model::column(TemplateField::Type), $filters->type);
        }

        // Subqueries on indexed foreign keys, so the list needs no join.
        if ($filters->uploadedBy !== null) {
            $this->whereIn('uploaded_by', User::query()->withTrashed()->where('uuid', $filters->uploadedBy)->select('id'));
        }

        if ($filters->allianceCompany !== null && $this->model instanceof DocumentTemplateAlliance) {
            $this->whereIn(
                'alliance_company_id',
                AllianceCompany::query()->withTrashed()->where('uuid', $filters->allianceCompany)->select('id'),
            );
        }

        if ($filters->publicAdjuster !== null && $this->model instanceof DocumentTemplateAdjuster) {
            $this->whereIn(
                'public_adjuster_id',
                User::query()->withTrashed()->where('uuid', $filters->publicAdjuster)->select('id'),
            );
        }

        return $this->createdBetween($filters->dateFrom, $filters->dateTo)
            ->search($filters->search)
            ->sortedBy($filters->sort);
    }

    /** One extra query per relation for the whole page, never one per row. */
    public function withListRelations(): static
    {
        return $this->with($this->model::listRelations());
    }

    /** Whole UTC days, both ends included, as a half-open range so the index is usable. */
    public function createdBetween(?string $from, ?string $to): static
    {
        if ($from !== null) {
            $this->where('created_at', '>=', CarbonImmutable::parse($from, 'UTC')->startOfDay());
        }

        if ($to !== null) {
            $this->where('created_at', '<', CarbonImmutable::parse($to, 'UTC')->startOfDay()->addDay());
        }

        return $this;
    }

    /** Every word must match the name, the description or the type. */
    public function search(?string $term): static
    {
        $columns = [
            $this->model::column(TemplateField::Name),
            $this->model::column(TemplateField::Description),
            $this->model::column(TemplateField::Type),
        ];

        foreach (preg_split('/\s+/u', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $this->where(static function (Builder $anyColumn) use ($columns, $word): void {
                foreach ($columns as $column) {
                    $anyColumn->orWhere(static function (Builder $match) use ($column, $word): void {
                        SearchPattern::apply($match, $column, $word);
                    });
                }
            });
        }

        return $this;
    }

    /**
     * `-` prefix sorts descending. The filter DTO allowlists the wire name. The
     * uuid breaks ties, so equal values never move between pages.
     */
    public function sortedBy(string $sort): static
    {
        $name = ltrim($sort, '-');
        $field = TemplateField::tryFrom($name);

        $this->orderBy(
            $field === null ? $name : $this->model::column($field),
            str_starts_with($sort, '-') ? 'desc' : 'asc',
        )->orderBy('uuid');

        return $this;
    }

    /** @return list<string> the types in use, for the list filter */
    public function types(): array
    {
        $column = $this->model::column(TemplateField::Type);

        return array_values(
            (clone $this)->toBase()->distinct()->orderBy($column)->pluck($column)
                ->filter(static fn (mixed $type): bool => is_string($type))
                ->all(),
        );
    }

    /** @return TModel */
    public function findByUuid(string $uuid, bool $withTrashed = false): TemplateModel
    {
        $query = clone $this;

        if ($withTrashed) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query->withListRelations()->where('uuid', $uuid)->firstOrFail();
    }
}
