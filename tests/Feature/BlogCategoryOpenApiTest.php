<?php

declare(strict_types=1);

it('documents blog category filters, authorization errors, and both update verbs', function (): void {
    $document = json_decode(
        (string) file_get_contents(base_path('api.json')),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    $index = $document['paths']['/blog-categories']['get'];
    expect(array_column($index['parameters'], 'name'))
        ->toContain('search', 'status', 'trashed', 'sort', 'page', 'per_page')
        ->and($index['responses'])->toHaveKey('403')
        ->and($index['responses'])->toHaveKey('422');

    $category = $document['paths']['/blog-categories/{uuid}'];
    expect($category)->toHaveKeys(['get', 'put', 'patch', 'delete']);
    $uuid = collect($category['get']['parameters'])->firstWhere('name', 'uuid');
    expect($uuid['schema']['format'])->toBe('uuid')
        ->and($category['get']['responses'])->toHaveKey('403');
});

it('documents streamed category export formats and public pagination', function (): void {
    $document = json_decode(
        (string) file_get_contents(base_path('api.json')),
        true,
        512,
        JSON_THROW_ON_ERROR,
    );

    $export = $document['paths']['/blog-categories/export/{format}']['get'];
    expect($export['responses'][200]['content'])->toHaveKeys([
        'text/csv',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ]);
    expect($export['responses'][200]['content'])->not->toHaveKey('application/json')
        ->and($export['responses'])->toHaveKey('403')
        ->and($export['responses'])->toHaveKey('422')
        ->and(array_column($export['parameters'], 'name'))->toContain('format', 'sort', 'per_page');

    $public = $document['paths']['/public/blog-categories']['get'];
    expect(array_column($public['parameters'], 'name'))->toContain('page', 'per_page')
        ->and($public['responses'])->toHaveKey('422');
});
