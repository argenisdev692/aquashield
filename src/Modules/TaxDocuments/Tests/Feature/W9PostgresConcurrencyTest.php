<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\TaxDocuments\Actions\DeleteW9DraftAction;
use Modules\TaxDocuments\Actions\SaveW9DraftAction;
use Modules\TaxDocuments\Actions\SignW9Action;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Models\TaxPayee;
use Modules\TaxDocuments\Models\W9Certification;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Tests\Support\TaxDocumentFixtures;
use Shared\Domain\Ports\HtmlPdfPort;

/*
 * SQLite has no row locks, so only this file proves them: two PostgreSQL
 * connections, each in its own process, with transactions that really overlap.
 *
 *     composer test:pgsql
 *
 * Nothing here is wrapped in a test transaction: the second process has to see
 * what the first one committed.
 */
describe('with two PostgreSQL connections', function (): void {
    beforeEach(function (): void {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs PostgreSQL: composer test:pgsql');
        }

        // `migrate:fresh` drops every table: only a database made for tests.
        expect((string) DB::connection()->getDatabaseName())->toEndWith('_test');

        $this->artisan('migrate:fresh')->assertSuccessful();
        Storage::fake('r2_private');
        TaxDocumentFixtures::storeTemplate();
        renderingOnPostgres(static fn (): null => null);

        $this->actor = User::factory()->create();
        $this->draft = W9Form::factory()->for(TaxDocumentFixtures::companyPayee(), 'payee')->create([
            'name' => 'Example Company LLC',
            'tax_classification' => TaxClassification::Partnership,
            'address' => '100 Sample Street',
            'city' => 'Houston',
            'state' => 'TX',
            'zip_code' => '77000',
        ])->refresh();
    });

    // The rows were committed, so the next test file starts from a clean schema.
    afterEach(function (): void {
        RefreshDatabaseState::$migrated = false;
    });

    it('makes a delete wait for a signature being written, then refuses it', function (): void {
        $second = null;
        W9Form::updated(function (W9Form $form) use (&$second): void {
            // The signature is written but not committed, and the row is locked.
            $second = secondConnection('delete', $this->draft->id, $this->actor->id);
            waitUntilBlocked($second);
        });

        signOnPostgres($this->draft, $this->actor);

        expectRefused($second, ValidationException::class, 'no longer a draft');
        expect(W9Form::query()->findOrFail($this->draft->id)->status)->toBe(W9Status::Signed);
    });

    it('makes an edit wait for a signature being written, then refuses it', function (): void {
        $second = null;
        W9Form::updated(function (W9Form $form) use (&$second): void {
            $second = secondConnection('update', $this->draft->id, $this->actor->id);
            waitUntilBlocked($second);
        });

        signOnPostgres($this->draft, $this->actor);

        expectRefused($second, ValidationException::class, 'no longer a draft');
        expect(W9Form::query()->findOrFail($this->draft->id)->address)->toBe('100 Sample Street');
    });

    it('lets one of two overlapping signatures through and keeps one file', function (): void {
        $second = null;
        W9Form::updated(function (W9Form $form) use (&$second): void {
            $second = secondConnection('sign', $this->draft->id, $this->actor->id);
            waitUntilBlocked($second);
        });

        signOnPostgres($this->draft, $this->actor);

        expectRefused($second, ValidationException::class, 'no longer a draft');
        expect(W9Certification::query()->count())->toBe(1)
            ->and(TaxDocumentFixtures::signedFiles())->toBe([W9Form::query()->findOrFail($this->draft->id)->signed_copy_path]);
    });

    it('makes a signature wait for a delete in progress, then finds nothing to sign', function (): void {
        $second = null;
        W9Form::deleting(function (W9Form $form) use (&$second): void {
            // The draft is locked, its DELETE not yet sent.
            $second = secondConnection('sign', $this->draft->id, $this->actor->id);
            waitUntilBlocked($second);
        });

        app(DeleteW9DraftAction::class)->execute($this->draft);

        expectRefused($second, ModelNotFoundException::class, 'No query results');
        expect(W9Form::query()->count())->toBe(0)
            ->and(TaxDocumentFixtures::signedFiles())->toBe([]);
    });

    it('creates one draft when two are asked for at once', function (): void {
        $vendor = TaxPayee::factory()->create();
        $second = null;
        W9Form::created(function (W9Form $form) use (&$second, $vendor): void {
            $second = secondConnection('create', $vendor->id, $this->actor->id);
            waitUntilBlocked($second);
        });

        app(SaveW9DraftAction::class)->create($vendor, [], $this->actor);

        expectRefused($second, ValidationException::class, 'already has a draft');
        expect($vendor->forms()->count())->toBe(1);
    });

    it('locks nothing while the document renders, and voids the signature if the draft changed', function (): void {
        renderingOnPostgres(function (): void {
            // Waiting for it to finish would never return if a lock were held here.
            $second = secondConnection('update', $this->draft->id, $this->actor->id);
            expect(resultOf($second)['outcome'])->toBe('done');
        });

        expect(fn () => signOnPostgres($this->draft, $this->actor))
            ->toThrow(ValidationException::class, 'changed while it was being signed')
            ->and(W9Form::query()->findOrFail($this->draft->id)->status)->toBe(W9Status::Draft)
            ->and(W9Certification::query()->count())->toBe(0)
            ->and(TaxDocumentFixtures::signedFiles())->toBe([]);
    });
});

/** The first connection's renderer; `$during` runs while the document is produced. */
function renderingOnPostgres(Closure $during): void
{
    app()->instance(HtmlPdfPort::class, new class($during) implements HtmlPdfPort
    {
        public function __construct(private Closure $during) {}

        public function render(string $html, array $variables = []): string
        {
            ($this->during)();

            return '%PDF-1.7 from the first connection';
        }
    });
}

function signOnPostgres(W9Form $form, User $actor): W9Form
{
    return app(SignW9Action::class)->electronically($form, 'data:image/png;base64,AAAA', TaxDocumentFixtures::reviewed($form), $actor, null, null);
}

function secondConnection(string $operation, int $id, int $actorId): InvokedProcess
{
    return Process::timeout(90)->start([
        PHP_BINARY,
        __DIR__.'/../Support/w9-worker.php',
        $operation,
        (string) $id,
        Storage::disk('r2_private')->path(''),
        (string) $actorId,
    ]);
}

/** Returns once PostgreSQL itself reports a session waiting for a lock. */
function waitUntilBlocked(InvokedProcess $second): void
{
    $deadline = microtime(true) + 60;

    while (microtime(true) < $deadline) {
        if ((int) DB::scalar('select count(*) from pg_locks where not granted') > 0) {
            return;
        }

        if (! $second->running()) {
            throw new RuntimeException('The second connection did not wait: '.$second->wait()->output());
        }

        usleep(50_000);
    }

    throw new RuntimeException('The second connection never waited for a lock.');
}

/** @return array{pid: int, outcome: string, message: string} */
function resultOf(InvokedProcess $second): array
{
    $result = $second->wait();
    $lines = explode("\n", trim($result->output()));
    $decoded = json_decode((string) end($lines), true);

    if (! is_array($decoded)) {
        throw new RuntimeException('The second connection failed: '.$result->output().$result->errorOutput());
    }

    // Proof of two sessions, not one connection talking to itself.
    expect($decoded['pid'])->not->toBe((int) DB::scalar('select pg_backend_pid()'));

    return $decoded;
}

/** @param class-string<Throwable> $exception */
function expectRefused(?InvokedProcess $second, string $exception, string $message): void
{
    expect($second)->not->toBeNull();
    $result = resultOf($second);

    expect($result['outcome'])->toBe($exception)
        ->and($result['message'])->toContain($message);
}
