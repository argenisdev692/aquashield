<?php

declare(strict_types=1);

namespace Modules\Estimates\Http\Controllers;

use App\Models\User;
use Dedoc\Scramble\Attributes\PathParameter;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Modules\Estimates\Data\EstimateDetailData;
use Modules\Estimates\Models\Estimate;
use Modules\Estimates\Support\EstimateAccess;
use Shared\Domain\Ports\AuditPort;
use Shared\Domain\Ports\ExportPort;

/**
 * The printed estimate. Text only and capped at `Estimate::MAX_ITEMS`, so it is
 * rendered in the request and nothing is stored.
 */
final readonly class EstimateDocumentController
{
    public function __construct(
        private EstimateAccess $access,
        private ExportPort $exporter,
        private AuditPort $audit,
    ) {}

    #[PathParameter('uuid', description: 'Estimate UUID.', type: 'string', format: 'uuid')]
    #[OpenApiResponse(200, 'The estimate', mediaType: 'application/pdf', type: 'string', format: 'binary')]
    #[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]
    #[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]
    public function __invoke(Request $request, string $uuid): Response
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        $id = $this->access->find($actor, $uuid)->id;
        $estimate = Estimate::query()->withDetailRelations()->findOrFail($id);
        $data = EstimateDetailData::fromModel($estimate);
        $claim = $estimate->claim;
        abort_if($claim === null, 404);

        $this->audit->log('estimate.pdf_downloaded', $estimate, [], $actor, 'estimate');

        $property = $claim->property;

        return $this->exporter->pdf(
            'estimate-'.Str::slug($data->summary->number).'.pdf',
            'exports.estimate',
            [
                'estimate' => $data,
                'date' => $estimate->created_at?->setTimezone((string) config('claims.timezone'))->format('m/d/Y') ?? '',
                'billTo' => [
                    'name' => $data->summary->claimant,
                    'lines' => array_values(array_filter([
                        $property->address,
                        $property->address_2,
                        implode(', ', array_filter([$property->city, trim($property->state.' '.$property->zip_code)])),
                    ])),
                ],
                'claimFacts' => [
                    'Insurer' => $claim->insuranceCompany?->insurance_company_name,
                    'Claim no.' => $claim->claim_internal_id,
                    'Policy no.' => $claim->policy_number,
                    'Date of loss' => $claim->date_of_loss?->format('m/d/Y'),
                ],
            ],
            'letter',
            'portrait',
        );
    }
}
