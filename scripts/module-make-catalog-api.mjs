/**
 * Sanctum REST surface of a catalogue module: controller, routes and tests.
 * Used by module-make-catalog.mjs; not run directly.
 */

const php = (body) => `<?php\n\ndeclare(strict_types=1);\n\n${body}`;
const imports = (lines) =>
    [...new Set(lines.filter(Boolean))]
        .sort()
        .map((line) => `use ${line};`)
        .join('\n');
const sentence = (value) => value.charAt(0).toUpperCase() + value.slice(1);

export function apiController(c, namespace) {
    const forbidden = `#[OpenApiResponse(403, 'Forbidden', type: 'array{message: string}')]`;
    const invalid = `#[OpenApiResponse(422, 'Validation error', type: 'array{message: string, errors: array<string, list<string>>}')]`;
    const missing = `#[OpenApiResponse(404, 'Not found', type: 'array{message: string}')]`;
    const uuid = `#[PathParameter('uuid', description: '${sentence(c.label)} UUID.', type: 'string', format: 'uuid')]`;

    return php(`namespace ${namespace}\\Http\\Controllers\\Api;

${imports([
    c.trackAuthor ? 'App\\Models\\User' : null,
    'Dedoc\\Scramble\\Attributes\\Parameter',
    'Dedoc\\Scramble\\Attributes\\PathParameter',
    'Dedoc\\Scramble\\Attributes\\Response as OpenApiResponse',
    'Illuminate\\Database\\Eloquent\\SoftDeletingScope',
    'Illuminate\\Http\\JsonResponse',
    'Illuminate\\Http\\Request',
    'Illuminate\\Http\\Response',
    `${namespace}\\Data\\${c.Entity}CollectionData`,
    `${namespace}\\Data\\${c.Entity}DetailData`,
    `${namespace}\\Data\\${c.Entity}FilterData`,
    `${namespace}\\Http\\Requests\\BulkDelete${c.Module}Request`,
    `${namespace}\\Http\\Requests\\BulkRestore${c.Module}Request`,
    `${namespace}\\Http\\Requests\\Store${c.Entity}Request`,
    `${namespace}\\Http\\Requests\\Update${c.Entity}Request`,
    `${namespace}\\Models\\${c.Entity}`,
    'Shared\\Application\\DTOs\\BulkUuidsData',
    'Shared\\Application\\DTOs\\CatalogBulkResultData',
    'Shared\\Infrastructure\\Http\\Requests\\CatalogAvailabilityRequest',
])}

/** Sanctum JSON surface of the ${c.label} catalogue. Same rules, data and permissions as the web. */
final readonly class ${c.Entity}Controller
{
    #[Parameter('query', 'search', type: 'string', description: 'Every word must match a searchable column.')]
    #[Parameter('query', 'trashed', type: 'boolean', default: false)]
    #[Parameter('query', 'sort', type: 'string', default: '${c.sortable[0]}', description: 'One of: ${c.sortable.join(', ')}; prefix - for descending.')]
    #[Parameter('query', 'page', type: 'integer', default: 1)]
    #[Parameter('query', 'per_page', type: 'integer', default: 15, description: 'Rows per page (1-100).')]
    ${forbidden}
    ${invalid}
    public function index(Request $request): JsonResponse
    {
        $filters = ${c.Entity}FilterData::forTableQuery($request->query());

        $page = ${c.Entity}::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return response()->json(${c.Entity}CollectionData::fromPaginator($page));
    }

    /** Is this name or phone already used? Only a taken name blocks a save. */
    #[Parameter('query', 'field', type: 'string', description: 'name or phone.')]
    #[Parameter('query', 'value', type: 'string')]
    #[Parameter('query', 'ignore_uuid', type: 'string', description: 'The record being edited.')]
    ${forbidden}
    ${invalid}
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(${c.Entity}::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    ${forbidden}
    ${invalid}
    public function store(Store${c.Entity}Request $request): JsonResponse
    {
        $${c.entity} = new ${c.Entity};
${
    c.trackAuthor
        ? `        $actor = $request->user();
        // Server-owned: never mass assignable, never read from the payload.
        $${c.entity}->user_id = $actor instanceof User ? (int) $actor->id : null;
`
        : ''
}        $${c.entity}->saveUnique($request->validated());

        return response()->json($this->detail($${c.entity}->uuid), 201);
    }

    ${uuid}
    ${forbidden}
    ${missing}
    public function show(string $uuid): JsonResponse
    {
        return response()->json($this->detail($uuid));
    }

    ${uuid}
    ${forbidden}
    ${missing}
    ${invalid}
    public function update(Update${c.Entity}Request $request, string $uuid): JsonResponse
    {
        ${c.Entity}::query()->where('uuid', $uuid)->firstOrFail()->saveUnique($request->validated());

        return response()->json($this->detail($uuid));
    }

    ${uuid}
    ${forbidden}
    ${missing}
    public function destroy(string $uuid): Response
    {
        if (${c.Entity}::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->noContent();
    }

    ${uuid}
    ${forbidden}
    ${missing}
    public function restore(string $uuid): JsonResponse
    {
        if (${c.Entity}::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return response()->json($this->detail($uuid));
    }

    ${forbidden}
    ${invalid}
    public function bulkDelete(BulkDelete${c.Module}Request $request): JsonResponse
    {
        $affected = ${c.Entity}::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    ${forbidden}
    ${invalid}
    public function bulkRestore(BulkRestore${c.Module}Request $request): JsonResponse
    {
        $affected = ${c.Entity}::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return response()->json(new CatalogBulkResultData($affected));
    }

    /** Deleted records are readable, so a client can offer to restore them. */
    private function detail(string $uuid): ${c.Entity}DetailData
    {
        return ${c.Entity}DetailData::fromModel(${c.Entity}::query()
            ->withListRelations()
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('uuid', $uuid)
            ->firstOrFail());
    }
}
`);
}

export function apiRoutes(c, namespace) {
    const permission = (action) => `'permission:'.${c.permissionCase(action)}`;
    const route = (verb, uri, method, action, name, uuid = false) =>
        `        Route::${verb}('${uri}', [${c.Entity}Controller::class, '${method}'])
${uuid ? "            ->whereUuid('uuid')\n" : ''}            ->middleware(${permission(action)})
            ->name('${name}');`;

    return php(`use Illuminate\\Support\\Facades\\Route;
use ${namespace}\\Http\\Controllers\\Api\\${c.Entity}Controller;
use Shared\\Domain\\Enums\\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['auth:sanctum', 'account.active', 'throttle:90,1,catalog-availability'])
    ->prefix('${c.route}')
    ->name('api.${c.route}.')
    ->group(function (): void {
        Route::get('/availability', [${c.Entity}Controller::class, 'availability'])
            ->middleware('permission:'.${c.permissionCase('Create')}.'|'.${c.permissionCase('Update')})
            ->name('availability');
    });

Route::middleware(['auth:sanctum', 'account.active', 'throttle:60,1'])
    ->prefix('${c.route}')
    ->name('api.${c.route}.')
    ->group(function (): void {
${[
    route('get', '/', 'index', 'ViewAny', 'index'),
    route('post', '/', 'store', 'Create', 'store'),
    route('post', '/bulk-delete', 'bulkDelete', 'BulkDelete', 'bulk-delete'),
    route('post', '/bulk-restore', 'bulkRestore', 'BulkRestore', 'bulk-restore'),
    route('get', '/{uuid}', 'show', 'View', 'show', true),
    route('put', '/{uuid}', 'update', 'Update', 'update', true),
    route('patch', '/{uuid}', 'update', 'Update', 'patch', true),
    route('delete', '/{uuid}', 'destroy', 'Delete', 'destroy', true),
    route('post', '/{uuid}/restore', 'restore', 'Restore', 'restore', true),
].join('\n\n')}
    });
`);
}

export function apiTest(c, namespace) {
    const fn = c.entity;
    const hasPhone = c.columns.includes('phone');
    const route = (key, verb, uri, action) =>
        `    '${key}' => ['${verb}', '/api/${c.route}${uri}', PermissionName::${action}${c.Entity}],`;
    const unknown = '0198f000-0000-7000-8000-000000000000';

    return php(`${imports([
        'App\\Models\\Permission',
        'App\\Models\\User',
        'Illuminate\\Foundation\\Testing\\RefreshDatabase',
        'Laravel\\Sanctum\\Sanctum',
        `${namespace}\\Models\\${c.Entity}`,
        'Shared\\Domain\\Enums\\Permission as PermissionName',
    ])}

uses(RefreshDatabase::class);

/** @param list<PermissionName> $permissions */
function ${fn}ApiUser(array $permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<PermissionName> */
function ${fn}ApiPermissions(): array
{
    return array_values(array_filter(
        PermissionName::cases(),
        static fn (PermissionName $permission): bool => str_ends_with($permission->value, '_${c.permission}'),
    ));
}

dataset('${fn} api routes', [
${[
    route('index', 'GET', '', 'ViewAny'),
    route('store', 'POST', '', 'Create'),
    route('bulk delete', 'POST', '/bulk-delete', 'BulkDelete'),
    route('bulk restore', 'POST', '/bulk-restore', 'BulkRestore'),
    route('show', 'GET', '/{uuid}', 'View'),
    route('update', 'PUT', '/{uuid}', 'Update'),
    route('patch', 'PATCH', '/{uuid}', 'Update'),
    route('destroy', 'DELETE', '/{uuid}', 'Delete'),
    route('restore', 'POST', '/{uuid}/restore', 'Restore'),
].join('\n')}
]);

it('rejects guests on the API', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', ${c.Entity}::factory()->create()->uuid, $uri);

    $this->json($method, $uri)->assertUnauthorized();
})->with('${fn} api routes');

it('forbids an API user lacking the one permission the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    Sanctum::actingAs(${fn}ApiUser(array_values(array_filter(
        ${fn}ApiPermissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ))));
    $record = ${c.Entity}::factory()->create();

    $this->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();
})->with('${fn} api routes');

it('creates, reads, edits, deletes and restores through the API', function (): void {
    $user = ${fn}ApiUser(${fn}ApiPermissions());
    Sanctum::actingAs($user);

    $uuid = $this->postJson('/api/${c.route}', ['${c.name}' => 'Qxalpha'])
        ->assertCreated()
        ->assertJsonPath('data.${c.name}', 'Qxalpha')
        ->assertJsonMissingPath('data.id')
        ->json('data.uuid');
${c.trackAuthor ? `\n    expect(${c.Entity}::query()->where('uuid', $uuid)->sole()->user_id)->toBe($user->id);\n` : ''}
    $this->getJson('/api/${c.route}?search=qxal')->assertOk()->assertJsonPath('data.0.uuid', $uuid);
    $this->getJson("/api/${c.route}/{$uuid}")->assertOk()->assertJsonPath('data.uuid', $uuid);
    $this->patchJson("/api/${c.route}/{$uuid}", ['${c.name}' => 'Qxbeta'])
        ->assertOk()
        ->assertJsonPath('data.${c.name}', 'Qxbeta');

    $this->deleteJson("/api/${c.route}/{$uuid}")->assertNoContent();
    $this->deleteJson("/api/${c.route}/{$uuid}")->assertNotFound();
    $this->getJson('/api/${c.route}?trashed=1')->assertOk()->assertJsonPath('total', 1);
    $this->postJson("/api/${c.route}/{$uuid}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);

    $this->postJson('/api/${c.route}/bulk-delete', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
    $this->postJson('/api/${c.route}/bulk-restore', ['uuids' => [$uuid]])->assertOk()->assertJsonPath('affected', 1);
});

it('validates API input and answers 404 for unknown identifiers', function (): void {
    Sanctum::actingAs(${fn}ApiUser(${fn}ApiPermissions()));
    ${c.Entity}::factory()->create(['${c.name}' => 'Qxalpha']);

    $this->postJson('/api/${c.route}', [])->assertUnprocessable()->assertJsonValidationErrors('${c.name}');
    $this->postJson('/api/${c.route}', ['${c.name}' => 'QXALPHA'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('${c.name}');
    $this->getJson('/api/${c.route}/${unknown}')->assertNotFound();
    $this->putJson('/api/${c.route}/${unknown}', [])->assertNotFound();
    $this->postJson('/api/${c.route}/${unknown}/restore')->assertNotFound();
});

it('reports a taken name while typing, on web and API', function (string $base): void {
    $record = ${c.Entity}::factory()->create(['${c.name}' => 'Qxalpha']);
    $record->delete();
    $other = ${c.Entity}::factory()->create(['${c.name}' => 'Qxbeta']);
    $this->actingAs(${fn}ApiUser([PermissionName::Update${c.Entity}]), $base === '' ? 'web' : 'sanctum');

    $this->getJson("{$base}/${c.route}/availability?field=name&value=qxALPHA")
        ->assertOk()
        ->assertJson(['available' => false, 'blocking' => true]);
    $this->getJson("{$base}/${c.route}/availability?field=name&value=Qxbeta&ignore_uuid={$other->uuid}")
        ->assertOk()
        ->assertJson(['available' => true, 'blocking' => false]);
    $this->getJson("{$base}/${c.route}/availability?field=id&value=1")
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
})->with(['web' => '', 'api' => '/api']);

it('keeps the availability probe from guests and from read-only users', function (string $base): void {
    $url = "{$base}/${c.route}/availability?field=name&value=Qx";

    $this->getJson($url)->assertUnauthorized();

    $this->actingAs(${fn}ApiUser([PermissionName::ViewAny${c.Entity}]), $base === '' ? 'web' : 'sanctum');
    $this->getJson($url)->assertForbidden();
})->with(['web' => '', 'api' => '/api']);
${
    hasPhone
        ? `
it('warns about a shared phone without blocking the save', function (): void {
    Sanctum::actingAs(${fn}ApiUser(${fn}ApiPermissions()));
    ${c.Entity}::factory()->create(['${c.name}' => 'Qxalpha', 'phone' => '+18887354611']);

    $this->getJson('/api/${c.route}/availability?field=phone&value='.urlencode('(888) 735-4611'))
        ->assertOk()
        ->assertJson([
            'available' => false,
            'blocking' => false,
            'message' => 'Also used by Qxalpha. You can still save.',
        ]);

    $this->postJson('/api/${c.route}', ['${c.name}' => 'Qxbeta', 'phone' => '(888) 735-4611'])->assertCreated();
});
`
        : `
it('rejects a phone probe on a catalogue without phones', function (): void {
    Sanctum::actingAs(${fn}ApiUser([PermissionName::Create${c.Entity}]));

    $this->getJson('/api/${c.route}/availability?field=phone&value=8887354611')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('field');
});
`
}
it('is documented in the OpenAPI file', function (): void {
    $paths = json_decode((string) file_get_contents(base_path('api.json')), true, 512, JSON_THROW_ON_ERROR)['paths'];

    expect($paths['/${c.route}'])->toHaveKeys(['get', 'post'])
        ->and($paths['/${c.route}/{uuid}'])->toHaveKeys(['get', 'put', 'patch', 'delete'])
        ->and($paths['/${c.route}/{uuid}/restore'])->toHaveKey('post')
        ->and($paths['/${c.route}/availability'])->toHaveKey('get');
});
`);
}
