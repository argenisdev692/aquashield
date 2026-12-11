<?php

declare(strict_types=1);

it('documents the multipart upload, the filters, the assignment and the downloads', function (): void {
    $document = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR);

    $collection = $document['paths']['/esx-files'];
    expect(array_column($collection['get']['parameters'], 'name'))
        ->toContain('search', 'uploaded_by', 'public_adjuster', 'date_from', 'date_to', 'sort', 'per_page')
        ->and($collection['post']['requestBody']['content'])->toHaveKey('multipart/form-data')
        ->and($collection['post']['responses'])->toHaveKeys(['201', '403', '422']);

    $body = static fn (array $response): string => $response['content']['application/json']['schema']['$ref'] ?? '';

    expect($body($collection['post']['responses']['201']))->toEndWith('/EsxFileDetailData')
        ->and($body($document['paths']['/esx-files/{uuid}']['put']['responses']['200']))->toEndWith('/EsxFileDetailData')
        ->and($document['paths']['/esx-files/{uuid}/assignments']['put']['requestBody']['content'])->toHaveKey('application/json')
        ->and($document['paths']['/esx-files/{uuid}/download']['get']['responses'])->toHaveKey('200');

    $export = $document['paths']['/esx-files/export/{format}']['get'];
    expect($export['responses']['200']['content'])->toHaveKeys([
        'text/csv',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/pdf',
    ]);
});
