<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\TaxDocuments\Actions\DeleteW9DraftAction;
use Modules\TaxDocuments\Actions\SaveW9DraftAction;
use Modules\TaxDocuments\Actions\SignW9Action;
use Modules\TaxDocuments\Enums\TaxClassification;
use Modules\TaxDocuments\Enums\W9Status;
use Modules\TaxDocuments\Models\W9Form;
use Modules\TaxDocuments\Tests\Support\TaxDocumentFixtures;
use Shared\Domain\Ports\HtmlPdfPort;
use Shared\Domain\Ports\TransactionPort;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2_private');
    TaxDocumentFixtures::storeTemplate();
});

/** A draft with everything signing needs. The number is an obvious placeholder. */
function signableDraft(): W9Form
{
    return W9Form::factory()->for(TaxDocumentFixtures::companyPayee(), 'payee')->create([
        'name' => 'Example Company LLC',
        'tax_classification' => TaxClassification::Partnership,
        'address' => '100 Sample Street',
        'city' => 'Houston',
        'state' => 'TX',
        'zip_code' => '77000',
    ])->refresh();
}

/** Swaps the renderer for one that runs `$during` while the document is being produced. */
function renderingW9(Closure $during): void
{
    app()->instance(HtmlPdfPort::class, new class($during) implements HtmlPdfPort
    {
        public function __construct(private Closure $during) {}

        public function render(string $html, array $variables = []): string
        {
            ($this->during)();

            return '%PDF-1.7 rendered';
        }
    });
}

function signNow(W9Form $form): W9Form
{
    return app(SignW9Action::class)->electronically($form, 'data:image/png;base64,AAAA', TaxDocumentFixtures::reviewed($form), User::factory()->create(), null, null);
}

it('does not delete a form that was signed after the caller read it', function (): void {
    renderingW9(static fn (): null => null);
    $stale = signableDraft();
    signNow(W9Form::query()->findOrFail($stale->id));

    expect(fn () => app(DeleteW9DraftAction::class)->execute($stale))->toThrow(ValidationException::class)
        ->and(W9Form::query()->findOrFail($stale->id)->status)->toBe(W9Status::Signed);
});

it('refuses an edit of a form that was signed after the caller read it', function (): void {
    renderingW9(static fn (): null => null);
    $stale = signableDraft();
    signNow(W9Form::query()->findOrFail($stale->id));

    expect(fn () => app(SaveW9DraftAction::class)->update($stale, ['name' => 'Too Late'], User::factory()->create()))->toThrow(ValidationException::class)
        ->and(W9Form::query()->findOrFail($stale->id)->name)->toBe('Example Company LLC');
});

it('renders outside the transaction, so no row stays locked meanwhile', function (): void {
    $baseline = DB::transactionLevel();
    $levels = [];
    renderingW9(static function () use (&$levels): void {
        $levels[] = DB::transactionLevel();
    });

    signNow(signableDraft());

    expect($levels)->toBe([$baseline]);
});

it('signs nothing and keeps no file when the draft changes while it is rendered', function (): void {
    $draft = signableDraft();
    renderingW9(static function () use ($draft): void {
        W9Form::query()->findOrFail($draft->id)->update(['address' => '200 Changed Street']);
    });

    expect(fn () => signNow($draft))->toThrow(ValidationException::class)
        ->and(W9Form::query()->findOrFail($draft->id)->status)->toBe(W9Status::Draft)
        ->and(TaxDocumentFixtures::signedFiles())->toBe([]);
});

it('keeps the file when the commit went through and only its answer was lost', function (): void {
    renderingW9(static fn (): null => null);
    $draft = signableDraft();
    app()->instance(TransactionPort::class, new class implements TransactionPort
    {
        public function run(Closure $callback): mixed
        {
            $callback();

            throw new RuntimeException('The connection dropped after the commit.');
        }
    });

    expect(fn () => signNow($draft))->toThrow(RuntimeException::class)
        ->and(W9Form::query()->findOrFail($draft->id)->status)->toBe(W9Status::Signed)
        ->and(TaxDocumentFixtures::signedFiles())->toHaveCount(1);
});
