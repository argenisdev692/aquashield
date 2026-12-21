<?php

declare(strict_types=1);

namespace Modules\Invoices\Http\Controllers;

use App\Models\User;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Modules\EmailData\Models\EmailData;
use Modules\Invoices\Data\InvoiceDetailData;
use Modules\Invoices\Models\Invoice;
use Modules\Invoices\Support\InvoiceAccess;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\ExportPort;

/**
 * The printed invoice. Text only and capped at `Invoice::MAX_ITEMS`, so it is
 * rendered in the request and nothing is stored.
 */
final readonly class InvoiceDocumentController
{
    public function __construct(
        private InvoiceAccess $access,
        private ExportPort $exporter,
        private AuditPort $audit,
    ) {}

    #[PathParameter('uuid', description: 'Invoice UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(200, 'The invoice', mediaType: 'application/pdf', type: 'string', format: 'binary')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function __invoke(Request $request, string $uuid): Response
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $id = $this->access->find($actor, $uuid)->id;
        $invoice = Invoice::query()->withDetailRelations()->findOrFail($id);
        $data = InvoiceDetailData::fromModel($invoice);

        $this->audit->log('invoice.pdf_downloaded', $invoice, [], $actor, 'invoice');

        return $this->exporter->pdf(
            'invoice-'.Str::slug($data->summary->number).'.pdf',
            'exports.invoice',
            [
                'invoice' => $data,
                // Billing questions go to the collections mailbox when the company has one.
                'contactEmail' => EmailData::query()->where('type', 'Collections')->value('email'),
            ],
            'letter',
            'portrait',
        );
    }
}
