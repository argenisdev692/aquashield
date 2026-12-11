<?php

declare(strict_types=1);

it('documents the multipart upload, the filters and the file downloads of every kind', function (string $slug): void {
    $document = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR);

    $collection = $document['paths']["/{$slug}"];
    expect(array_column($collection['get']['parameters'], 'name'))
        ->toContain('search', 'type', 'date_from', 'date_to', 'sort', 'per_page')
        ->and($collection['post']['requestBody']['content'])->toHaveKey('multipart/form-data')
        ->and($collection['post']['responses'])->toHaveKeys(['403', '422']);

    $body = static fn (array $response): string => $response['content']['application/json']['schema']['$ref'] ?? '';

    expect($body($collection['post']['responses']['201']))->toEndWith('/DocumentTemplateDetailData')
        ->and($body($document['paths']["/{$slug}/{uuid}"]['put']['responses']['200']))->toEndWith('/DocumentTemplateDetailData');

    // Filling is a body on `POST`; the blank PDF on `GET` takes nothing but the id.
    $pdf = $document['paths']["/{$slug}/{uuid}/pdf"];
    expect(array_column($pdf['get']['parameters'], 'name'))->toBe(['uuid'])
        ->and($pdf['post'])->toHaveKey('requestBody')
        ->and($pdf['post']['responses']['200']['content'])->toHaveKey('application/pdf');

    $export = $document['paths']["/{$slug}/export/{format}"]['get'];
    expect($export['responses']['200']['content'])->toHaveKeys([
        'text/csv',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/pdf',
    ]);
})->with(['document-templates', 'document-template-alliances', 'document-template-adjusters']);
