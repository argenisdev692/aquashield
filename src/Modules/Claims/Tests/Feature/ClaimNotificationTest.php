<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Claims\Jobs\EmailAssignedAdjusterJob;
use Modules\Claims\Jobs\GenerateClaimAdjusterPdfJob;
use Modules\Claims\Jobs\GenerateClaimAgreementJob;
use Modules\Claims\Jobs\NotifyClaimPartiesJob;
use Modules\Claims\Jobs\SendClaimNotificationJob;
use Modules\Claims\Mail\ClaimAssignedAdjusterMail;
use Modules\Claims\Mail\ClaimCustomerNotificationMail;
use Modules\Claims\Mail\ClaimOfficeNotificationMail;
use Modules\Claims\Models\Claim;
use Modules\Claims\Models\ClaimAgreement;
use Modules\Claims\Models\ClaimPublicAdjuster;
use Modules\Claims\Support\ClaimDocumentVariables;
use Modules\Customers\Enums\PropertyRole;
use Modules\Customers\Models\Customer;
use Modules\Customers\Models\CustomerProperty;
use Modules\Customers\Models\Property;
use Modules\DocumentTemplates\Models\DocumentTemplate;
use Modules\DocumentTemplates\Models\DocumentTemplateAdjuster;
use Shared\Domain\Enums\Permission as PermissionName;
use Shared\Domain\Enums\Role as RoleName;
use Shared\Domain\Ports\HtmlPdfPort;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/../Support/claim-helpers.php';

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Storage::fake('r2');
    Storage::fake('r2_private');
    config(['filesystems.disks.r2_private.bucket' => 'private-test', 'filesystems.disks.r2.bucket' => 'public-test']);
});

/** @return array{0: Claim, 1: Customer, 2: Customer} a claim, its claimant and a co-owner */
function claimWithTwoCustomers(): array
{
    $property = Property::factory()->create(['address' => '12 Bayou Road']);
    $claimant = Customer::factory()->create(['first_name' => 'Maria', 'last_name' => 'Lopez', 'email' => 'maria@example.com']);
    $coOwner = Customer::factory()->create(['first_name' => 'Juan', 'last_name' => 'Perez', 'email' => 'juan@example.com']);
    CustomerProperty::link($claimant->id, $property->id, PropertyRole::Owner);
    CustomerProperty::link($coOwner->id, $property->id, PropertyRole::CoOwner);

    $claim = Claim::factory()->create(['property_id' => $property->id]);
    $claim->customer_id = $claimant->id;
    $claim->save();

    return [$claim, $claimant, $coOwner];
}

/** An adjuster with an HTML template that names the customers. */
function adjusterWithTemplate(): User
{
    $adjuster = userInRole(RoleName::PublicAdjuster, ['email' => 'adjuster@example.com']);
    $path = 'document-template-adjusters/test/agreement.html';
    Storage::disk('r2_private')->put($path, '<!DOCTYPE html><html><body>${client_names} ${address}</body></html>');
    DocumentTemplateAdjuster::factory()->create(['public_adjuster_id' => $adjuster->id, 'template_path_adjuster' => $path]);

    return $adjuster;
}

/** The company agreement, naming the customers. */
function companyAgreement(): void
{
    $path = 'document-templates/test/agreement.html';
    Storage::disk('r2_private')->put($path, '<!DOCTYPE html><html><body>${client_names} ${address}</body></html>');
    DocumentTemplate::factory()->create(['template_path' => $path]);
}

it('queues the agreement only when a claim is created', function (): void {
    Queue::fake();
    $manager = claimUser(claimPermissions(manager: true));
    Sanctum::actingAs($manager);

    $uuid = $this->postJson('/api/claims', claimPayload())->assertCreated()->json('summary.uuid');
    $this->patchJson('/api/claims/'.$uuid, ['claim_number' => 'CLM-9'])->assertOk();

    Queue::assertPushedTimes(GenerateClaimAgreementJob::class, 1);
    Queue::assertPushedOn('heavy', GenerateClaimAgreementJob::class);
    Queue::assertNotPushed(NotifyClaimPartiesJob::class);
});

it('generates the agreement and then notifies the signers and the office', function (): void {
    Mail::fake();
    companyAgreement();
    $admin = userInRole(RoleName::Admin, ['email' => 'boss@example.com']);
    [$claim] = claimWithTwoCustomers();

    GenerateClaimAgreementJob::dispatchSync($claim->uuid, $claim->user_id_ref_by);

    $path = $claim->agreements()->sole()->full_pdf_path;
    expect(Storage::disk('r2_private')->get($path))->toStartWith('%PDF');

    Mail::assertSent(ClaimCustomerNotificationMail::class, 2);
    Mail::assertSent(ClaimCustomerNotificationMail::class, fn (ClaimCustomerNotificationMail $mail): bool => $mail->hasTo('maria@example.com')
        && ! $mail->hasTo('juan@example.com')
        && count($mail->attachments()) === 1);
    Mail::assertSent(ClaimCustomerNotificationMail::class, fn (ClaimCustomerNotificationMail $mail): bool => $mail->hasTo('juan@example.com'));
    Mail::assertSent(ClaimOfficeNotificationMail::class, fn (ClaimOfficeNotificationMail $mail): bool => $mail->hasTo($admin->email)
        && $mail->hasTo(config('mail.from.address'))
        && $mail->claimant === 'Maria Lopez');
});

it('notifies without a document when there is no company agreement', function (): void {
    Mail::fake();
    [$claim] = claimWithTwoCustomers();

    GenerateClaimAgreementJob::dispatchSync($claim->uuid, $claim->user_id_ref_by);

    expect($claim->agreements()->count())->toBe(0);
    Mail::assertSent(ClaimCustomerNotificationMail::class, fn (ClaimCustomerNotificationMail $mail): bool => $mail->attachments() === []);
});

it('links to the agreement once it exists', function (): void {
    Mail::fake();
    Storage::disk('r2_private')->buildTemporaryUrlsUsing(fn (string $path): string => 'https://files.test/'.$path);
    companyAgreement();
    [$claim] = claimWithTwoCustomers();
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $url = '/api/claims/'.$claim->uuid.'/agreement/document';

    $this->getJson($url)->assertNotFound();
    GenerateClaimAgreementJob::dispatchSync($claim->uuid, $claim->user_id_ref_by);

    expect($this->getJson($url)->assertOk()->json('url'))->toEndWith('/agreement.pdf');
    $this->getJson('/api/claims/'.$claim->uuid)->assertJsonPath('agreement_ready', true);
});

it('renders the notification e-mails', function (): void {
    [$claim, $claimant] = claimWithTwoCustomers();

    ClaimCustomerNotificationMail::of($claim, $claimant)
        ->assertSeeInHtml($claim->claim_internal_id)
        ->assertSeeInHtml('12 Bayou Road');
    ClaimOfficeNotificationMail::of($claim)->assertSeeInHtml('/claims/'.$claim->uuid);
});

it('gives the adjuster the office\'s claim number, not the insurer\'s', function (): void {
    $adjuster = adjusterWithTemplate();
    [$claim] = claimWithTwoCustomers();
    $claim->forceFill(['claim_number' => 'INS-77'])->save();

    ClaimAssignedAdjusterMail::of($claim, $adjuster, null)
        ->assertSeeInOrderInHtml(['Claim number', $claim->claim_internal_id])
        ->assertDontSeeInHtml('INS-77');
});

it('announces nothing for a claim deleted before the worker ran', function (): void {
    Mail::fake();
    [$claim] = claimWithTwoCustomers();
    $claim->delete();

    NotifyClaimPartiesJob::dispatchSync($claim->uuid);

    Mail::assertNothingSent();
});

it('assigns an adjuster, stores the PDF and e-mails it', function (): void {
    Mail::fake();
    $adjuster = adjusterWithTemplate();
    [$claim] = claimWithTwoCustomers();
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));

    $this->putJson('/api/claims/'.$claim->uuid.'/public-adjuster', ['public_adjuster_uuid' => $adjuster->uuid])
        ->assertOk()
        ->assertJsonPath('public_adjuster.uuid', $adjuster->uuid);

    $assignment = ClaimPublicAdjuster::query()->sole();
    Storage::disk('r2_private')->assertExists((string) $assignment->full_pdf_path);
    expect(Storage::disk('r2_private')->get((string) $assignment->full_pdf_path))->toStartWith('%PDF');

    Mail::assertSent(ClaimAssignedAdjusterMail::class, fn (ClaimAssignedAdjusterMail $mail): bool => $mail->hasTo('adjuster@example.com')
        && count($mail->attachments()) === 1);
    Mail::assertSentCount(1);
});

it('fills the template with the claim and leaves signatures blank', function (): void {
    [$claim] = claimWithTwoCustomers();
    $claim->forceFill(['claim_number' => 'INS-77'])->save();

    $values = app(ClaimDocumentVariables::class)->for($claim);

    expect($values['client_names'])->toBe('Maria Lopez & Juan Perez')
        ->and($values['primary_client_name'])->toBe('Maria Lopez')
        ->and($values['second_client_name'])->toBe('Juan Perez')
        ->and($values['address'])->toBe('12 Bayou Road')
        ->and($values['policy_number'])->toBe($claim->policy_number)
        ->and($values['claim_number'])->toBe($claim->claim_internal_id)
        ->and($values)->not->toHaveKeys(['customer_signature_0', 'adjuster_signature', 'primary_client_initials', 'contract_price']);
});

it('prints the company signature from the private bucket only', function (): void {
    [$claim] = claimWithTwoCustomers();
    $claim->forceFill(['signature_path' => 'company/x/signature-a.png'])->save();
    Storage::disk('r2')->put('company/x/signature-a.png', 'public copy');

    expect(app(ClaimDocumentVariables::class)->for($claim)['signature_image'])->toBe('');

    Storage::disk('r2_private')->put('company/x/signature-a.png', 'private copy');

    expect(app(ClaimDocumentVariables::class)->for($claim)['signature_image'])
        ->toBe('data:image/png;base64,'.base64_encode('private copy'));
});

it('still tells an adjuster who has no template', function (): void {
    Mail::fake();
    $adjuster = userInRole(RoleName::PublicAdjuster);
    [$claim] = claimWithTwoCustomers();
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));

    $this->putJson('/api/claims/'.$claim->uuid.'/public-adjuster', ['public_adjuster_uuid' => $adjuster->uuid])
        ->assertOk()
        ->assertJsonPath('public_adjuster.document_ready', false);

    Mail::assertSent(ClaimAssignedAdjusterMail::class, fn (ClaimAssignedAdjusterMail $mail): bool => $mail->attachments() === []);
});

it('does not repeat the work when the same adjuster is assigned twice', function (): void {
    Queue::fake();
    $adjuster = userInRole(RoleName::PublicAdjuster);
    [$claim] = claimWithTwoCustomers();
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $payload = ['public_adjuster_uuid' => $adjuster->uuid];

    $this->putJson('/api/claims/'.$claim->uuid.'/public-adjuster', $payload)->assertOk();
    $this->putJson('/api/claims/'.$claim->uuid.'/public-adjuster', $payload)->assertOk();

    Queue::assertPushedTimes(GenerateClaimAdjusterPdfJob::class, 1);
    Queue::assertPushedOn('heavy', GenerateClaimAdjusterPdfJob::class);
    expect(ClaimPublicAdjuster::query()->count())->toBe(1);
});

it('keeps one active adjuster and sends nothing to the replaced one', function (): void {
    Queue::fake();
    $first = userInRole(RoleName::PublicAdjuster);
    $second = userInRole(RoleName::PublicAdjuster);
    [$claim] = claimWithTwoCustomers();
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));

    $this->putJson('/api/claims/'.$claim->uuid.'/public-adjuster', ['public_adjuster_uuid' => $first->uuid])->assertOk();
    $replaced = ClaimPublicAdjuster::query()->sole()->uuid;
    $this->putJson('/api/claims/'.$claim->uuid.'/public-adjuster', ['public_adjuster_uuid' => $second->uuid])->assertOk();

    expect(ClaimPublicAdjuster::query()->sole()->public_adjuster_id)->toBe($second->id)
        ->and(ClaimPublicAdjuster::query()->withTrashed()->count())->toBe(2);

    Mail::fake();
    app()->call([new GenerateClaimAdjusterPdfJob($replaced), 'handle'], ['renderer' => app(HtmlPdfPort::class)]);
    Mail::assertNothingSent();
});

it('sends nothing to an adjuster deleted before the worker ran', function (): void {
    Queue::fake();
    Mail::fake();
    $adjuster = userInRole(RoleName::PublicAdjuster);
    [$claim] = claimWithTwoCustomers();
    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $this->putJson('/api/claims/'.$claim->uuid.'/public-adjuster', ['public_adjuster_uuid' => $adjuster->uuid])->assertOk();

    $adjuster->delete();
    app()->call([new EmailAssignedAdjusterJob(ClaimPublicAdjuster::query()->sole()->uuid), 'handle']);

    Mail::assertNothingSent();
});

it('refuses an assignment from a guest, a non-manager and for a non-adjuster', function (): void {
    [$claim] = claimWithTwoCustomers();
    $adjuster = userInRole(RoleName::PublicAdjuster);
    $url = '/api/claims/'.$claim->uuid.'/public-adjuster';

    $this->putJson($url, ['public_adjuster_uuid' => $adjuster->uuid])->assertUnauthorized();

    $inspector = claimUser(claimPermissions(manager: false));
    $claim->user_id_ref_by = $inspector->id;
    $claim->save();
    Sanctum::actingAs($inspector);
    $this->putJson($url, ['public_adjuster_uuid' => $adjuster->uuid])->assertForbidden();

    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $this->putJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('public_adjuster_uuid');
    $this->putJson($url, ['public_adjuster_uuid' => User::factory()->create()->uuid])
        ->assertUnprocessable()->assertJsonValidationErrors('public_adjuster_uuid');

    expect(ClaimPublicAdjuster::query()->count())->toBe(0);
});

it('offers only active public adjusters, to managers only', function (): void {
    $adjuster = userInRole(RoleName::PublicAdjuster, ['first_name' => 'Rafael', 'last_name' => 'Soto']);
    User::factory()->create(['first_name' => 'Rafaela']);

    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $this->getJson('/api/claims/options/public-adjusters')->assertForbidden();

    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $this->getJson('/api/claims/options/public-adjusters?search=Rafa')
        ->assertOk()
        ->assertExactJson([['value' => $adjuster->uuid, 'label' => 'Rafael Soto']]);
});

it('links to the document only for someone who reaches the claim', function (): void {
    Mail::fake();
    Storage::disk('r2_private')->buildTemporaryUrlsUsing(fn (string $path): string => 'https://files.test/'.$path);
    $adjuster = adjusterWithTemplate();
    [$claim] = claimWithTwoCustomers();
    $url = '/api/claims/'.$claim->uuid.'/public-adjuster/document';
    $manager = claimUser(claimPermissions(manager: true));
    Sanctum::actingAs($manager);

    $this->getJson($url)->assertNotFound();
    $this->putJson('/api/claims/'.$claim->uuid.'/public-adjuster', ['public_adjuster_uuid' => $adjuster->uuid])->assertOk();
    expect($this->getJson($url)->assertOk()->json('url'))->toStartWith('https://files.test/claim-documents/');

    Sanctum::actingAs(claimUser([PermissionName::ViewClaim]));
    $this->getJson($url)->assertForbidden();
});

it('generates a missing agreement on request and tells only the signers', function (): void {
    Mail::fake();
    userInRole(RoleName::Admin, ['email' => 'boss@example.com']);
    [$claim] = claimWithTwoCustomers();
    $url = '/api/claims/'.$claim->uuid.'/agreement';

    Sanctum::actingAs(claimUser(claimPermissions(manager: false)));
    $this->postJson($url)->assertForbidden();

    Sanctum::actingAs(claimUser(claimPermissions(manager: true)));
    $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('agreement');
    Mail::assertNothingSent();

    companyAgreement();
    $this->postJson($url)->assertStatus(202)->assertJsonPath('agreement_ready', true);

    Mail::assertSent(ClaimCustomerNotificationMail::class, 2);
    Mail::assertNotSent(ClaimOfficeNotificationMail::class);
    $this->postJson($url)->assertUnprocessable()->assertJsonValidationErrors('agreement');
    expect($claim->agreements()->count())->toBe(1);
});

it('announces nothing when a requested agreement fails', function (): void {
    Queue::fake();
    [$claim] = claimWithTwoCustomers();

    (new GenerateClaimAgreementJob($claim->uuid, $claim->user_id_ref_by, onRequest: true))->failed();

    Queue::assertNotPushed(NotifyClaimPartiesJob::class);
});

it('holds one agreement per claim in the database', function (): void {
    [$claim] = claimWithTwoCustomers();
    $write = static function () use ($claim): void {
        $agreement = new ClaimAgreement;
        $agreement->claim_id = $claim->id;
        $agreement->user_id = $claim->user_id_ref_by;
        $agreement->full_pdf_path = 'claim-documents/'.$claim->uuid.'/agreement.pdf';
        $agreement->save();
    };

    $write();

    expect($write)->toThrow(UniqueConstraintViolationException::class);
});

it('records an e-mail that never left, without the address', function (): void {
    $claim = Claim::factory()->create();

    (new NotifyClaimPartiesJob($claim->uuid))->failed();
    (new SendClaimNotificationJob($claim->uuid))->failed();

    $records = Activity::query()->where('description', 'claim.notification_failed')->get();
    expect($records)->toHaveCount(2)
        ->and($records->toJson())->not->toContain('@');
});
