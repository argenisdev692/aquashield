<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One active document per owner: one company agreement, one per alliance company
 * and one per public adjuster. The index is the rule, so two simultaneous uploads
 * cannot both commit. Deleted rows are outside it, which lets a new document
 * follow a deleted one. PostgreSQL and SQLite have partial indexes; no other
 * driver is supported by this rule.
 */
return new class extends Migration
{
    /** @var array<string, array{table: string, key: string}> */
    private const array INDEXES = [
        // The company is a singleton, so every active row shares one key.
        'document_templates_one_active' => ['table' => 'document_templates', 'key' => '((deleted_at is null))'],
        'document_template_alliances_one_active' => ['table' => 'document_template_alliances', 'key' => '(alliance_company_id)'],
        'document_template_adjusters_one_active' => ['table' => 'document_template_adjusters', 'key' => '(public_adjuster_id)'],
    ];

    public function up(): void
    {
        if (! $this->supportsPartialIndex()) {
            throw new RuntimeException('The one-document-per-owner rule needs PostgreSQL or SQLite.');
        }

        foreach (self::INDEXES as $index => ['table' => $table, 'key' => $key]) {
            DB::statement("create unique index {$index} on {$table} {$key} where deleted_at is null");
        }
    }

    public function down(): void
    {
        if ($this->supportsPartialIndex()) {
            foreach (array_keys(self::INDEXES) as $index) {
                DB::statement("drop index if exists {$index}");
            }
        }
    }

    private function supportsPartialIndex(): bool
    {
        return in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'sqlite'], true);
    }
};
