/**
 * module-make-catalog.mjs — FLAT reference catalogue (`"kind": "catalog"` in the spec).
 *
 * Reference module: src/Modules/InsuranceCompanies. The query, audit, uniqueness
 * and bulk-write behaviour lives once in Shared; this writes only what differs
 * per catalogue. A catalogue is global (no row ownership), has a unique name,
 * soft deletes, bulk delete/restore and permission-gated Inertia routes.
 *
 * Called by module-make.mjs; not run directly. Usage guide: GUIDE/module-make.md.
 */

import { execSync } from 'node:child_process';
import { existsSync, mkdirSync, readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { apiController, apiRoutes, apiTest } from './module-make-catalog-api.mjs';

const FIELD_TYPES = ['string', 'text', 'phone', 'email', 'url', 'severity', 'date'];

const ACTIONS = [
    'ViewAny',
    'View',
    'Create',
    'Update',
    'Delete',
    'Restore',
    'BulkDelete',
    'BulkRestore',
];

export function makeCatalog(spec, { root, dry, force, skipExisting }) {
    const fail = (message) => {
        console.error(`module-make: ERROR — ${message}`);
        process.exit(1);
    };

    for (const key of ['module', 'entity', 'table', 'route', 'permission', 'name', 'label']) {
        if (!spec[key] || typeof spec[key] !== 'string') fail(`spec.${key} is required (string).`);
    }

    for (const key of ['userOwned', 'api', 'exports']) {
        if (spec[key])
            fail(`"${key}" is not part of a catalogue. Drop "kind" or use /backend-new.`);
    }

    const fields = (spec.fields ?? []).map((field) => ({
        ...field,
        max: field.max ?? (field.type === 'text' ? 2000 : 255),
    }));

    for (const field of fields) {
        if (!/^[a-z][a-z0-9_]*$/.test(field.name ?? '') || !FIELD_TYPES.includes(field.type)) {
            fail(`bad field ${JSON.stringify(field)} (type: ${FIELD_TYPES.join('|')}).`);
        }
        if (['id', 'uuid', 'user_id', spec.name].includes(field.name)) {
            fail(`'${field.name}' is already part of the catalogue.`);
        }
        if (['phone', 'email'].includes(field.type) && field.name !== field.type) {
            fail(`a ${field.type} field must be named '${field.type}'.`);
        }
    }

    const context = buildContext(spec, fields);
    const moduleDir = join(root, 'src/Modules', context.Module);

    if (existsSync(moduleDir) && !force && !dry) {
        if (skipExisting) {
            console.log(`module-make: SKIP — src/Modules/${context.Module}/ already exists.`);
            return;
        }
        fail(`src/Modules/${context.Module}/ already exists. Delete it or re-run with --force.`);
    }

    const files = {
        ...moduleFiles(context),
        ...databaseFiles(context, root, fail),
    };
    const patches = buildPatches(context);

    if (dry) {
        console.log(
            `module-make: DRY-RUN — ${Object.keys(files).length} files + ${patches.length} patches:\n`,
        );
        for (const path of Object.keys(files)) console.log(`  + ${path}`);
        for (const patch of patches) console.log(`  ~ ${patch.file} (${patch.describe})`);
        return;
    }

    for (const [path, content] of Object.entries(files)) {
        mkdirSync(dirname(join(root, path)), { recursive: true });
        writeFileSync(join(root, path), content);
    }

    for (const patch of patches) {
        const path = join(root, patch.file);
        const original = readFileSync(path, 'utf8');
        const eol = original.includes('\r\n') ? '\r\n' : '\n';
        const source = original.replaceAll('\r\n', '\n');
        const patched = patch.apply(source);

        if (patched === null) fail(`${patch.file}: no match for ${patch.describe}.`);
        if (patched !== source) writeFileSync(path, patched.replaceAll('\n', eol));
        console.log(
            `module-make: ${patched === source ? 'already ok' : 'patched'} — ${patch.file} (${patch.describe})`,
        );
    }

    try {
        const targets = [`src/Modules/${context.Module}`, 'app/Models/User.php']
            .concat(Object.keys(files).filter((path) => path.startsWith('database/')))
            .concat(['src/Shared/Domain/Enums/Permission.php']);
        execSync(`php vendor/bin/pint ${targets.join(' ')} --format agent`, {
            cwd: root,
            stdio: 'pipe',
        });
        console.log('module-make: pint clean.');
    } catch {
        console.warn('module-make: WARN — pint failed, run `composer pint` manually.');
    }

    console.log(`
module-make: catalogue ${context.Module} written (${Object.keys(files).length} files).
Next:
  php artisan migrate
  php artisan db:seed --class=RolePermissionSeeder   # only if the permissions are new
  php artisan test --compact src/Modules/${context.Module}
  npm run module:codegen
  # pages ${context.Module}/Index|Create|Show|Edit: /frontend-new
`);
}

/* ------------------------------------------------------------------ context */

function buildContext(spec, fields) {
    const camel = (value) => value.replace(/_([a-z0-9])/g, (_, letter) => letter.toUpperCase());
    const lowerFirst = (value) => value.charAt(0).toLowerCase() + value.slice(1);
    const has = (type) => fields.some((field) => field.type === type);

    return {
        Module: spec.module,
        Entity: spec.entity,
        entity: lowerFirst(spec.entity),
        table: spec.table,
        route: spec.route,
        permission: spec.permission,
        name: spec.name,
        fields,
        camel,
        has,
        label: spec.label,
        labelPlural: spec.labelPlural ?? `${spec.label}s`,
        prop: spec.prop ?? lowerFirst(spec.entity),
        propPlural: spec.propPlural ?? lowerFirst(spec.module),
        relation: lowerFirst(spec.module),
        trackAuthor: spec.trackAuthor === true,
        existingTable: spec.existingTable === true,
        seeder: spec.seeder ?? null,
        columns: [spec.name, ...fields.map((field) => field.name)],
        searchColumns: [
            spec.name,
            ...fields.filter((field) => field.searchable).map((field) => field.name),
        ],
        sortable: [
            spec.name,
            ...fields.filter((field) => field.sortable).map((field) => field.name),
            'created_at',
            'updated_at',
        ],
        permissionCase: (action) => `Permission::${action}${spec.entity}->value`,
    };
}

const php = (body) => `<?php\n\ndeclare(strict_types=1);\n\n${body}`;
const list = (values) => values.map((value) => `'${value}'`).join(', ');
const imports = (lines) =>
    [...new Set(lines.filter(Boolean))]
        .sort()
        .map((line) => `use ${line};`)
        .join('\n');
const sentence = (value) => value.charAt(0).toUpperCase() + value.slice(1);

/* ------------------------------------------------------------- module files */

function moduleFiles(c) {
    const base = `src/Modules/${c.Module}`;
    const namespace = `Modules\\${c.Module}`;

    return {
        [`${base}/ARCHITECTURE.md`]: architecture(c),
        [`${base}/Models/${c.Entity}.php`]: model(c, namespace),
        [`${base}/Data/${c.Entity}Data.php`]: data(c, namespace),
        [`${base}/Data/${c.Entity}CollectionData.php`]: collectionData(c, namespace),
        [`${base}/Data/${c.Entity}DetailData.php`]: detailData(c, namespace),
        [`${base}/Data/${c.Entity}FilterData.php`]: filterData(c, namespace),
        [`${base}/Support/${c.Entity}Validation.php`]: validation(c, namespace),
        [`${base}/Http/Controllers/${c.Entity}Controller.php`]: controller(c, namespace),
        [`${base}/Http/Requests/Store${c.Entity}Request.php`]: writeRequest(c, namespace, 'Store'),
        [`${base}/Http/Requests/Update${c.Entity}Request.php`]: writeRequest(
            c,
            namespace,
            'Update',
        ),
        [`${base}/Http/Requests/BulkDelete${c.Module}Request.php`]: bulkRequest(
            c,
            namespace,
            'BulkDelete',
        ),
        [`${base}/Http/Requests/BulkRestore${c.Module}Request.php`]: bulkRequest(
            c,
            namespace,
            'BulkRestore',
        ),
        [`${base}/Routes/web.php`]: routes(c, namespace),
        [`${base}/Routes/api.php`]: apiRoutes(c, namespace),
        [`${base}/Http/Controllers/Api/${c.Entity}Controller.php`]: apiController(c, namespace),
        [`${base}/Tests/Feature/${c.Entity}ApiTest.php`]: apiTest(c, namespace),
        [`${base}/Providers/${c.Module}ServiceProvider.php`]: provider(c, namespace),
        [`${base}/Tests/Feature/${c.Entity}CatalogTest.php`]: test(c, namespace),
    };
}

function model(c, namespace) {
    const property = (field) => {
        if (field.type === 'severity') return ` * @property Severity $${field.name}`;
        if (field.type === 'date')
            return ` * @property \\Carbon\\CarbonImmutable|null $${field.name}`;

        return ` * @property string|null $${field.name}`;
    };
    const casts = [
        c.trackAuthor ? `'user_id' => 'integer',` : null,
        ...c.fields.map((field) => {
            if (field.type === 'severity') return `'${field.name}' => Severity::class,`;
            if (field.type === 'date') return `'${field.name}' => 'immutable_date',`;

            return null;
        }),
    ].filter(Boolean);
    const severity = c.fields.filter((field) => field.type === 'severity');

    return php(`namespace ${namespace}\\Models;

${imports([
    c.trackAuthor ? 'App\\Models\\User' : null,
    `Database\\Factories\\${c.Entity}Factory`,
    'Illuminate\\Database\\Eloquent\\Attributes\\Fillable',
    'Illuminate\\Database\\Eloquent\\Attributes\\Table',
    'Illuminate\\Database\\Eloquent\\Attributes\\UseEloquentBuilder',
    'Illuminate\\Database\\Eloquent\\Factories\\HasFactory',
    'Illuminate\\Database\\Eloquent\\HasBuilder',
    c.trackAuthor ? 'Illuminate\\Database\\Eloquent\\Relations\\BelongsTo' : null,
    c.has('severity') ? 'Shared\\Domain\\Enums\\Severity' : null,
    'Shared\\Infrastructure\\Persistence\\Catalog\\CatalogBuilder',
    'Shared\\Infrastructure\\Persistence\\Catalog\\CatalogModel',
])}

/**
 * @property string $${c.name}
${c.fields.map(property).join('\n')}${c.trackAuthor ? '\n * @property int|null $user_id\n * @property-read User|null $user' : ''}
 *
 * @mixin \\Eloquent
 */
#[Table('${c.table}')]
#[Fillable([${list(c.columns)}])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class ${c.Entity} extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<${c.Entity}>> */
    use HasBuilder;

    /** @use HasFactory<${c.Entity}Factory> */
    use HasFactory;
${
    severity.length > 0
        ? `
    /** @var array<string, string> */
    protected $attributes = [${severity.map((field) => `'${field.name}' => 'low'`).join(', ')}];
`
        : ''
}
    public static function nameColumn(): string
    {
        return '${c.name}';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return [${list(c.searchColumns)}];
    }
${
    c.trackAuthor
        ? `
    /** @return list<string> */
    public static function listRelations(): array
    {
        return ['user:id,uuid,first_name,last_name'];
    }

    /**
     * Who added the record. Audit metadata, not row ownership.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
`
        : ''
}${
        casts.length > 0
            ? `
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            ${casts.join('\n            ')}
        ];
    }
`
            : ''
    }
    protected static function newFactory(): ${c.Entity}Factory
    {
        return ${c.Entity}Factory::new();
    }
}
`);
}

function data(c, namespace) {
    const type = (field) => (field.type === 'severity' ? 'Severity' : '?string');
    const value = (field) =>
        field.type === 'date'
            ? `$${c.entity}->${field.name}?->format('Y-m-d')`
            : `$${c.entity}->${field.name}`;

    return php(`namespace ${namespace}\\Data;

${imports([
    `${namespace}\\Models\\${c.Entity}`,
    c.has('severity') ? 'Shared\\Domain\\Enums\\Severity' : null,
    'Spatie\\LaravelData\\Attributes\\MapOutputName',
    'Spatie\\LaravelData\\Data',
    'Spatie\\LaravelData\\Mappers\\SnakeCaseMapper',
])}

#[MapOutputName(SnakeCaseMapper::class)]
final class ${c.Entity}Data extends Data
{
    public function __construct(
        public string $uuid,
        public string $${c.camel(c.name)},
${c.fields.map((field) => `        public ${type(field)} $${c.camel(field.name)},`).join('\n')}${c.trackAuthor ? '\n        public ?string $createdBy,' : ''}
        public ?string $createdAt,
        public ?string $updatedAt,
        public ?string $deletedAt,
    ) {}

    public static function fromModel(${c.Entity} $${c.entity}): self
    {
${c.trackAuthor ? `        $author = $${c.entity}->relationLoaded('user') ? $${c.entity}->user : null;\n\n` : ''}        return new self(
            uuid: $${c.entity}->uuid,
            ${c.camel(c.name)}: $${c.entity}->${c.name},
${c.fields.map((field) => `            ${c.camel(field.name)}: ${value(field)},`).join('\n')}${c.trackAuthor ? "\n            createdBy: $author === null ? null : trim($author->first_name.' '.$author->last_name)," : ''}
            createdAt: $${c.entity}->created_at?->toIso8601String(),
            updatedAt: $${c.entity}->updated_at?->toIso8601String(),
            deletedAt: $${c.entity}->deleted_at?->toIso8601String(),
        );
    }
}
`);
}

function collectionData(c, namespace) {
    return php(`namespace ${namespace}\\Data;

use Illuminate\\Contracts\\Pagination\\LengthAwarePaginator;
use Spatie\\LaravelData\\Attributes\\MapOutputName;
use Spatie\\LaravelData\\Data;
use Spatie\\LaravelData\\Mappers\\SnakeCaseMapper;

#[MapOutputName(SnakeCaseMapper::class)]
final class ${c.Entity}CollectionData extends Data
{
    /** @param list<${c.Entity}Data> $data */
    public function __construct(
        public array $data,
        public int $currentPage,
        public int $perPage,
        public int $total,
    ) {}

    public static function fromPaginator(LengthAwarePaginator $paginator): self
    {
        return new self(
            data: array_values(array_map(${c.Entity}Data::fromModel(...), $paginator->items())),
            currentPage: $paginator->currentPage(),
            perPage: $paginator->perPage(),
            total: $paginator->total(),
        );
    }
}
`);
}

function detailData(c, namespace) {
    return php(`namespace ${namespace}\\Data;

use ${namespace}\\Models\\${c.Entity};
use Spatie\\LaravelData\\Attributes\\MapOutputName;
use Spatie\\LaravelData\\Data;
use Spatie\\LaravelData\\Mappers\\SnakeCaseMapper;

/** The \`${c.prop}\` prop of the show and edit screens. */
#[MapOutputName(SnakeCaseMapper::class)]
final class ${c.Entity}DetailData extends Data
{
    public function __construct(public ${c.Entity}Data $data) {}

    public static function fromModel(${c.Entity} $${c.entity}): self
    {
        return new self(${c.Entity}Data::fromModel($${c.entity}));
    }
}
`);
}

function filterData(c, namespace) {
    return php(`namespace ${namespace}\\Data;

use Shared\\Application\\DTOs\\CatalogFilterData;

final class ${c.Entity}FilterData extends CatalogFilterData
{
    /** @return non-empty-list<string> */
    public static function sortable(): array
    {
        return [${list(c.sortable)}];
    }
}
`);
}

function validation(c, namespace) {
    const rules = (field) => {
        switch (field.type) {
            case 'phone':
                return 'CatalogInput::phoneRules()';
            case 'email':
                return 'CatalogInput::emailRules()';
            case 'url':
                return `CatalogInput::urlRules(${field.max})`;
            case 'severity':
                return `['sometimes', 'required', Rule::enum(Severity::class)]`;
            case 'date':
                return `['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today']`;
            default:
                return `['sometimes', 'nullable', 'string', 'max:${field.max}']`;
        }
    };

    return php(`namespace ${namespace}\\Support;

${imports([
    c.has('severity') ? 'Illuminate\\Validation\\Rule' : null,
    `${namespace}\\Models\\${c.Entity}`,
    c.has('severity') ? 'Shared\\Domain\\Enums\\Severity' : null,
    'Shared\\Infrastructure\\Persistence\\Catalog\\UniqueCatalogName',
    'Shared\\Support\\CatalogInput',
])}

/** One definition of the write contract shared by create and update. */
final class ${c.Entity}Validation
{
    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        return CatalogInput::normalize($input, '${c.name}');
    }

    /**
     * @param string|null $uuid the record being updated, excluded from the name check
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $uuid = null, bool $partial = false): array
    {
        return [
            '${c.name}' => [
                ...($partial ? ['sometimes'] : []),
                'bail',
                'required',
                'string',
                'max:255',
                new UniqueCatalogName(${c.Entity}::class, $uuid),
            ],
${c.fields.map((field) => `            '${field.name}' => ${rules(field)},`).join('\n')}
        ];
    }
}
`);
}

function controller(c, namespace) {
    const permission = (action) => `$actor->can(${c.permissionCase(action)})`;
    const find = (extra) =>
        `${c.Entity}::query()->withListRelations()${extra}->where('uuid', $uuid)->firstOrFail()`;

    return php(`namespace ${namespace}\\Http\\Controllers;

${imports([
    'App\\Models\\User',
    'Illuminate\\Database\\Eloquent\\SoftDeletingScope',
    'Illuminate\\Http\\JsonResponse',
    'Illuminate\\Http\\RedirectResponse',
    'Illuminate\\Http\\Request',
    'Inertia\\Response as InertiaResponse',
    `${namespace}\\Data\\${c.Entity}CollectionData`,
    `${namespace}\\Data\\${c.Entity}DetailData`,
    `${namespace}\\Data\\${c.Entity}FilterData`,
    `${namespace}\\Http\\Requests\\BulkDelete${c.Module}Request`,
    `${namespace}\\Http\\Requests\\BulkRestore${c.Module}Request`,
    `${namespace}\\Http\\Requests\\Store${c.Entity}Request`,
    `${namespace}\\Http\\Requests\\Update${c.Entity}Request`,
    `${namespace}\\Models\\${c.Entity}`,
    'Shared\\Application\\DTOs\\BulkUuidsData',
    'Shared\\Domain\\Enums\\Permission',
    'Shared\\Infrastructure\\Http\\Requests\\CatalogAvailabilityRequest',
])}

/** Inertia transport for the ${c.label} catalogue. */
final readonly class ${c.Entity}Controller
{
    public function index(Request $request): InertiaResponse
    {
        $filters = ${c.Entity}FilterData::forTableQuery($request->query());
        $actor = $this->actor($request);

        $page = ${c.Entity}::query()
            ->matching($filters)
            ->withListRelations()
            ->paginate($filters->perPage, ['*'], 'page', $filters->page);

        return inertia('${c.Module}/Index', [
            '${c.propPlural}' => ${c.Entity}CollectionData::fromPaginator($page),
            'filters' => $filters,
            'canCreate' => ${permission('Create')},
            'canView' => ${permission('View')},
            'canUpdate' => ${permission('Update')},
            'canDelete' => ${permission('Delete')},
            'canRestore' => ${permission('Restore')},
            'canBulkDelete' => ${permission('BulkDelete')},
            'canBulkRestore' => ${permission('BulkRestore')},
        ]);
    }

    /** JSON for the form's while-typing check; the FormRequest stays authoritative. */
    public function availability(CatalogAvailabilityRequest $request): JsonResponse
    {
        return response()->json(${c.Entity}::query()->availability(
            $request->string('field')->value(),
            $request->string('value')->value(),
            $request->string('ignore_uuid')->value() ?: null,
        ));
    }

    public function create(): InertiaResponse
    {
        return inertia('${c.Module}/Create');
    }

    /** Includes deleted records: the screen offers to restore them. */
    public function show(Request $request, string $uuid): InertiaResponse
    {
        $${c.entity} = ${find('->withoutGlobalScope(SoftDeletingScope::class)')};
        $actor = $this->actor($request);
        $deleted = $${c.entity}->deleted_at !== null;

        return inertia('${c.Module}/Show', [
            '${c.prop}' => ${c.Entity}DetailData::fromModel($${c.entity}),
            'canUpdate' => ! $deleted && ${permission('Update')},
            'canDelete' => ! $deleted && ${permission('Delete')},
            'canRestore' => $deleted && ${permission('Restore')},
        ]);
    }

    public function edit(string $uuid): InertiaResponse
    {
        $${c.entity} = ${find('')};

        return inertia('${c.Module}/Edit', [
            '${c.prop}' => ${c.Entity}DetailData::fromModel($${c.entity}),
        ]);
    }

    public function store(Store${c.Entity}Request $request): RedirectResponse
    {
        $${c.entity} = new ${c.Entity};
${c.trackAuthor ? `        // Server-owned: never mass assignable, never read from the payload.\n        $${c.entity}->user_id = (int) $this->actor($request)->id;\n` : ''}        $${c.entity}->saveUnique($request->validated());

        return to_route('${c.route}.show', ['uuid' => $${c.entity}->uuid])
            ->with('status', '${sentence(c.label)} created.');
    }

    public function update(Update${c.Entity}Request $request, string $uuid): RedirectResponse
    {
        $${c.entity} = ${c.Entity}::query()->where('uuid', $uuid)->firstOrFail();
        $${c.entity}->saveUnique($request->validated());

        return to_route('${c.route}.show', ['uuid' => $${c.entity}->uuid])
            ->with('status', '${sentence(c.label)} updated.');
    }

    public function destroy(string $uuid): RedirectResponse
    {
        if (${c.Entity}::query()->deleteEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', '${sentence(c.label)} deleted.');
    }

    public function restore(string $uuid): RedirectResponse
    {
        if (${c.Entity}::query()->restoreEach([$uuid]) === 0) {
            abort(404);
        }

        return back()->with('status', '${sentence(c.label)} restored.');
    }

    public function bulkDelete(BulkDelete${c.Module}Request $request): RedirectResponse
    {
        $affected = ${c.Entity}::query()->deleteEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'deleted'));
    }

    public function bulkRestore(BulkRestore${c.Module}Request $request): RedirectResponse
    {
        $affected = ${c.Entity}::query()->restoreEach(BulkUuidsData::from($request->validated())->uuids);

        return back()->with('status', $this->summary($affected, 'restored'));
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            abort(401);
        }

        return $actor;
    }

    private function summary(int $affected, string $verb): string
    {
        return $affected.' '.($affected === 1 ? '${c.label}' : '${c.labelPlural}').' '.$verb.'.';
    }
}
`);
}

function writeRequest(c, namespace, kind) {
    const update = kind === 'Update';
    const keys = list(
        [c.name, 'phone', 'email'].filter((key) => key === c.name || c.columns.includes(key)),
    );

    return php(`namespace ${namespace}\\Http\\Requests;

use Illuminate\\Foundation\\Http\\FormRequest;
use ${namespace}\\Support\\${c.Entity}Validation;
use Shared\\Domain\\Enums\\Permission;

final class ${kind}${c.Entity}Request extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(${c.permissionCase(update ? 'Update' : 'Create')}) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
${
    update
        ? `        $uuid = $this->route('uuid');

        return ${c.Entity}Validation::rules(is_string($uuid) ? $uuid : null, partial: true);`
        : `        return ${c.Entity}Validation::rules();`
}
    }

    protected function prepareForValidation(): void
    {
        $this->merge(${c.Entity}Validation::normalize($this->only([${keys}])));
    }
}
`);
}

function bulkRequest(c, namespace, action) {
    return php(`namespace ${namespace}\\Http\\Requests;

use Illuminate\\Foundation\\Http\\FormRequest;
use Shared\\Application\\DTOs\\BulkUuidsData;
use Shared\\Domain\\Enums\\Permission;

final class ${action}${c.Module}Request extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(${c.permissionCase(action)}) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return BulkUuidsData::rules();
    }
}
`);
}

function routes(c, namespace) {
    const route = (verb, uri, method, action, name, uuid = false) =>
        `        Route::${verb}('${uri}', [${c.Entity}Controller::class, '${method}'])
${uuid ? "            ->whereUuid('uuid')\n" : ''}            ->middleware('permission:'.${c.permissionCase(action)})
            ->name('${name}');`;

    return php(`use Illuminate\\Support\\Facades\\Route;
use ${namespace}\\Http\\Controllers\\${c.Entity}Controller;
use Shared\\Domain\\Enums\\Permission;

// Typing fires this probe, so it has its own rate budget.
Route::middleware(['web', 'auth', 'verified', 'throttle:90,1,catalog-availability'])
    ->prefix('${c.route}')
    ->name('${c.route}.')
    ->group(function (): void {
        Route::get('/availability', [${c.Entity}Controller::class, 'availability'])
            ->middleware('permission:'.${c.permissionCase('Create')}.'|'.${c.permissionCase('Update')})
            ->name('availability');
    });

Route::middleware(['web', 'auth', 'verified', 'throttle:60,1'])
    ->prefix('${c.route}')
    ->name('${c.route}.')
    ->group(function (): void {
${[
    route('get', '/', 'index', 'ViewAny', 'index'),
    route('get', '/create', 'create', 'Create', 'create'),
    route('post', '/', 'store', 'Create', 'store'),
    route('post', '/bulk-delete', 'bulkDelete', 'BulkDelete', 'bulk-delete'),
    route('post', '/bulk-restore', 'bulkRestore', 'BulkRestore', 'bulk-restore'),
    route('get', '/{uuid}', 'show', 'View', 'show', true),
    route('get', '/{uuid}/edit', 'edit', 'Update', 'edit', true),
    route('put', '/{uuid}', 'update', 'Update', 'update', true),
    route('delete', '/{uuid}', 'destroy', 'Delete', 'destroy', true),
    route('patch', '/{uuid}/restore', 'restore', 'Restore', 'restore', true),
].join('\n\n')}
    });
`);
}

function provider(c, namespace) {
    return php(`namespace ${namespace}\\Providers;

use Illuminate\\Support\\Facades\\Route;
use Illuminate\\Support\\ServiceProvider;

final class ${c.Module}ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__.'/../Routes/web.php');

        Route::middleware('api')
            ->prefix('api')
            ->group(__DIR__.'/../Routes/api.php');
    }
}
`);
}

function architecture(c) {
    return `# ${c.Module} — ARCHITECTURE.md

mode: FLAT

## Why FLAT

One global reference catalogue (\`${c.table}\`): validation, a unique name and soft delete. No state
machine, second aggregate, tenancy rule or replaceable persistence.

## Triggers evaluated (0-1 of 4 to stay FLAT)

- [ ] ≥3 models with business rules
- [ ] Invariants (state machine, lifecycle, precondition)
- [ ] Tests that need to swap out persistence or an external service
- [ ] Roadmap: extraction to a microservice

## Boundaries

- \`Models/${c.Entity}.php\` extends \`Shared\\Infrastructure\\Persistence\\Catalog\\CatalogModel\`: uuid,
  soft deletes, audit of the fillable columns, the search columns and the unique save.
- Reads and audited bulk writes go through \`CatalogBuilder\`.
- \`Support/${c.Entity}Validation.php\` is the single write contract for create and update.
- \`Data/\` is the only response shape and never carries a numeric id.
- \`Http/Controllers/Api/\` is the Sanctum surface (\`/api/${c.route}\`): same requests, data and
  permissions as the web.
- \`availability\` (web and API) is a hint while typing, for users who can create or update. A
  taken name blocks; a shared phone only warns.
- Migrations and the factory live in the project's \`database/\` folder (FLAT layout).

## Security and consistency

- Every route is behind \`auth\`, \`verified\`, \`throttle:60,1\` and one \`*_${c.permission}\`
  permission. On a fresh install only SUPER_ADMIN holds them.
- The catalogue is global, so there is no owner check.${c.trackAuthor ? '\n  `user_id` records who added a row; it is not ownership.' : ''}
- The name is unique case-insensitively in validation; the database index is exact-match.
- A deleted record keeps its name: restore it rather than creating it again.

## Accepted debt

- No export: not requested.
- The Inertia pages (\`${c.Module}/Index|Create|Show|Edit\`) are not built; use \`/frontend-new\`.
`;
}

/* --------------------------------------------------------------------- test */

function test(c, namespace) {
    const fn = c.entity;
    const dataset = `${c.entity} routes`;
    const invalid = c.fields.map((field) => {
        const bad = {
            string: `str_repeat('a', ${field.max + 1})`,
            text: `str_repeat('a', ${field.max + 1})`,
            phone: `'12345'`,
            email: `'consultar@'`,
            url: `'javascript:alert(1)'`,
            severity: `'extreme'`,
            date: `'2999-01-01'`,
        }[field.type];

        return `    'bad ${field.name}' => [['${field.name}' => ${bad}], '${field.name}'],`;
    });
    const sample = {
        string: `'Updated value'`,
        text: `'Updated value'`,
        phone: `'+18885550100'`,
        email: `'updated@example.com'`,
        url: `'https://updated.example.com'`,
        severity: `'high'`,
        date: `'2026-01-15'`,
    };
    const changed = c.fields.find((field) => field.type !== 'date');
    const route = (key, verb, uri, action) =>
        `    '${key}' => ['${verb}', '/${c.route}${uri}', PermissionName::${action}${c.Entity}],`;
    const unknown = '0198f000-0000-7000-8000-000000000000';

    return php(`${imports([
        'App\\Models\\Permission',
        'App\\Models\\User',
        c.seeder ? `Database\\Seeders\\${c.seeder}` : null,
        'Illuminate\\Foundation\\Testing\\RefreshDatabase',
        'Illuminate\\Support\\Facades\\DB',
        c.seeder ? 'Illuminate\\Support\\Facades\\Validator' : null,
        'Inertia\\Testing\\AssertableInertia as Assert',
        `${namespace}\\Data\\${c.Entity}Data`,
        c.seeder ? `${namespace}\\Models\\${c.Entity}` : `${namespace}\\Models\\${c.Entity}`,
        c.seeder ? `${namespace}\\Support\\${c.Entity}Validation` : null,
        'Shared\\Domain\\Enums\\Permission as PermissionName',
        'Spatie\\Activitylog\\Models\\Activity',
    ])}

uses(RefreshDatabase::class);

/** @return list<PermissionName> */
function ${fn}Permissions(): array
{
    return [
${ACTIONS.map((action) => `        PermissionName::${action}${c.Entity},`).join('\n')}
    ];
}

/** @param list<PermissionName>|null $permissions null grants all of them */
function ${fn}Actor(?array $permissions = null): User
{
    $user = User::factory()->create();

    foreach ($permissions ?? ${fn}Permissions() as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission->value, 'guard_name' => 'web']);
        $user->givePermissionTo($permission->value);
    }

    return $user;
}

/** @return list<string> */
function ${fn}Names(string $query = ''): array
{
    $names = [];

    test()->get('/${c.route}'.$query)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$names): void {
            $page->component('${c.Module}/Index', false);
            $names = array_column($page->toArray()['props']['${c.propPlural}']['data'], '${c.name}');
        });

    return $names;
}

dataset('${dataset}', [
${[
    route('index', 'GET', '', 'ViewAny'),
    route('create', 'GET', '/create', 'Create'),
    route('store', 'POST', '', 'Create'),
    route('bulk delete', 'POST', '/bulk-delete', 'BulkDelete'),
    route('bulk restore', 'POST', '/bulk-restore', 'BulkRestore'),
    route('show', 'GET', '/{uuid}', 'View'),
    route('edit', 'GET', '/{uuid}/edit', 'Update'),
    route('update', 'PUT', '/{uuid}', 'Update'),
    route('destroy', 'DELETE', '/{uuid}', 'Delete'),
    route('restore', 'PATCH', '/{uuid}/restore', 'Restore'),
].join('\n')}
]);

it('rejects guests', function (string $method, string $uri): void {
    $uri = str_replace('{uuid}', ${c.Entity}::factory()->create()->uuid, $uri);

    $this->call($method, $uri)->assertRedirect('/login');
    $this->json($method, $uri)->assertUnauthorized();
})->with('${dataset}');

it('forbids a user holding every permission except the one the route requires', function (
    string $method,
    string $uri,
    PermissionName $required,
): void {
    $others = array_values(array_filter(
        ${fn}Permissions(),
        static fn (PermissionName $permission): bool => $permission !== $required,
    ));
    $record = ${c.Entity}::factory()->create();

    $this->actingAs(${fn}Actor($others))
        ->json($method, str_replace('{uuid}', $record->uuid, $uri), ['uuids' => [$record->uuid]])
        ->assertForbidden();

    expect(${c.Entity}::query()->count())->toBe(1);
})->with('${dataset}');

it('answers 404 for an unknown or malformed identifier', function (): void {
    $this->actingAs(${fn}Actor());

    $this->get('/${c.route}/1')->assertNotFound();
    $this->get('/${c.route}/${unknown}')->assertNotFound();
    $this->get('/${c.route}/${unknown}/edit')->assertNotFound();
    $this->put('/${c.route}/${unknown}', [])->assertNotFound();
    $this->delete('/${c.route}/${unknown}')->assertNotFound();
    $this->patch('/${c.route}/${unknown}/restore')->assertNotFound();
});

it('creates a record with a canonical name and ignores server-owned fields', function (): void {
    $actor = ${fn}Actor();

    $response = $this->actingAs($actor)->post('/${c.route}', [
        '${c.name}' => '  Qxalpha    Record ',
${c.columns.includes('phone') ? "        'phone' => '(888) 735-4611',\n" : ''}${c.columns.includes('email') ? "        'email' => 'Info@Example.COM',\n" : ''}        'uuid' => '${unknown}',${c.trackAuthor ? "\n        'user_id' => User::factory()->create()->id," : ''}
    ]);

    $record = ${c.Entity}::query()->sole();

    $response->assertRedirect("/${c.route}/{$record->uuid}");
    expect($record->${c.name})->toBe('Qxalpha Record')
        ->and($record->uuid)->not->toBe('${unknown}')${c.columns.includes('phone') ? "\n        ->and($record->phone)->toBe('+18887354611')" : ''}${c.columns.includes('email') ? "\n        ->and($record->email)->toBe('info@example.com')" : ''}${c.trackAuthor ? '\n        ->and($record->user_id)->toBe($actor->id)' : ''};
});

it('rejects invalid input without writing', function (array $payload, string $field): void {
    $this->actingAs(${fn}Actor())
        ->postJson('/${c.route}', ['${c.name}' => 'Qxalpha', ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(${c.Entity}::query()->count())->toBe(0);
})->with([
    'missing name' => [['${c.name}' => ''], '${c.name}'],
    'name too long' => [['${c.name}' => str_repeat('a', 256)], '${c.name}'],
${invalid.join('\n')}
]);

it('keeps the name unique regardless of case, including deleted records', function (): void {
    $this->actingAs(${fn}Actor());
    $record = ${c.Entity}::factory()->create(['${c.name}' => 'Qxalpha Record']);

    $this->postJson('/${c.route}', ['${c.name}' => 'QXALPHA record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('${c.name}');

    $record->delete();

    $this->postJson('/${c.route}', ['${c.name}' => 'Qxalpha Record'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('${c.name}');
});

it('updates only the submitted fields and accepts the unchanged name', function (): void {
    $this->actingAs(${fn}Actor());
    $record = ${c.Entity}::factory()->create(['${c.name}' => 'Qxalpha']);

    $this->put("/${c.route}/{$record->uuid}", [
        '${c.name}' => 'Qxalpha',${changed ? `\n        '${changed.name}' => ${sample[changed.type]},` : ''}
    ])->assertRedirect("/${c.route}/{$record->uuid}");
${changed ? `\n    expect($record->fresh()->getRawOriginal('${changed.name}'))->toBe(${sample[changed.type]})\n        ->and($record->fresh()->${c.name})->toBe('Qxalpha');\n` : ''}
    $this->putJson("/${c.route}/{$record->uuid}", ['${c.name}' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('${c.name}');
});

it('deletes and restores one record and audits each change with its actor', function (): void {
    $actor = ${fn}Actor();
    $this->actingAs($actor);
    $record = ${c.Entity}::factory()->create();

    $this->delete("/${c.route}/{$record->uuid}")->assertRedirect();
    $this->assertSoftDeleted($record);
    $this->delete("/${c.route}/{$record->uuid}")->assertNotFound();

    $this->patch("/${c.route}/{$record->uuid}/restore")->assertRedirect();
    $this->assertNotSoftDeleted($record);
    $this->patch("/${c.route}/{$record->uuid}/restore")->assertNotFound();

    $entries = Activity::query()
        ->where('subject_type', $record->getMorphClass())
        ->where('causer_id', $actor->id)
        ->pluck('event');

    expect($entries->all())->toContain('deleted', 'restored');
});

it('bulk deletes and bulk restores, reporting only the rows it changed', function (): void {
    $this->actingAs(${fn}Actor());
    $records = ${c.Entity}::factory()->count(3)->create();

    $this->post('/${c.route}/bulk-delete', ['uuids' => $records->take(2)->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 ${c.labelPlural} deleted.');
    expect(${c.Entity}::query()->count())->toBe(1);

    $this->post('/${c.route}/bulk-restore', ['uuids' => $records->pluck('uuid')->all()])
        ->assertSessionHas('status', '2 ${c.labelPlural} restored.');
    expect(${c.Entity}::query()->count())->toBe(3);
});

it('validates bulk payloads', function (string $uri): void {
    $this->actingAs(${fn}Actor());
    $uuid = ${c.Entity}::factory()->create()->uuid;

    $this->postJson($uri, ['uuids' => []])->assertUnprocessable()->assertJsonValidationErrors('uuids');
    $this->postJson($uri, ['uuids' => ['1']])->assertUnprocessable()->assertJsonValidationErrors('uuids.0');
    $this->postJson($uri, ['uuids' => [$uuid, $uuid]])->assertUnprocessable()->assertJsonValidationErrors('uuids.1');
})->with(['/${c.route}/bulk-delete', '/${c.route}/bulk-restore']);

it('searches, sorts, paginates and separates deleted records', function (): void {
    $this->actingAs(${fn}Actor());
    ${c.Entity}::factory()->create(['${c.name}' => 'Qxalpha']);
    ${c.Entity}::factory()->create(['${c.name}' => 'Qxzulu']);
    ${c.Entity}::factory()->create(['${c.name}' => 'Qxgone'])->delete();

    expect(${fn}Names())->toBe(['Qxalpha', 'Qxzulu'])
        ->and(${fn}Names('?search=qxzu'))->toBe(['Qxzulu'])
        ->and(${fn}Names('?search=%25'))->toBe([])
        ->and(${fn}Names('?sort=-${c.name}'))->toBe(['Qxzulu', 'Qxalpha'])
        ->and(${fn}Names('?per_page=1&page=2'))->toBe(['Qxzulu'])
        ->and(${fn}Names('?filter%5Btrashed%5D=1'))->toBe(['Qxgone']);
});

it('rejects list parameters outside the allowlist', function (string $query, string $field): void {
    $this->actingAs(${fn}Actor())
        ->getJson('/${c.route}?'.$query)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    ['sort=id', 'sort'],
    ['per_page=101', 'per_page'],
    ['page=0', 'page'],
]);

it('exposes no numeric identifier', function (): void {
    $this->actingAs(${fn}Actor());
    $record = ${c.Entity}::factory()->create();

    expect(array_keys(${c.Entity}Data::fromModel($record->fresh())->toArray()))
        ->not->toContain('id', 'user_id');
});

it('runs the same number of queries for one row as for a full page', function (): void {
    $this->actingAs(${fn}Actor());
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/${c.route}')->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    ${c.Entity}::factory()->create(${c.trackAuthor ? "['user_id' => User::factory()]" : ''});
    // Warm the permission cache so both measurements start from the same state.
    $count();
    $single = $count();

    ${c.Entity}::factory()->count(10)->create(${c.trackAuthor ? "['user_id' => User::factory()]" : ''});

    expect($count())->toBe($single);
});
${
    c.seeder
        ? `
it('accepts every seeded row on update, so imported records stay editable', function (): void {
    $this->seed(${c.seeder}::class);
    $records = ${c.Entity}::query()->get();

    expect($records)->not->toBeEmpty();

    foreach ($records as $record) {
        $errors = Validator::make(
            ${c.Entity}Validation::normalize(${c.Entity}Data::fromModel($record)->toArray()),
            ${c.Entity}Validation::rules($record->uuid, partial: true),
        )->errors()->all();

        expect($errors)->toBe([], $record->${c.name});
    }
});
`
        : ''
}`);
}

/* ----------------------------------------------------------------- database */

function databaseFiles(c, root, fail) {
    const files = {};
    const migrations = readdirSync(join(root, 'database/migrations'));
    const now = new Date().toISOString().replace(/[-:T]/g, '').slice(0, 14);
    let stamp = `${now.slice(0, 4)}_${now.slice(4, 6)}_${now.slice(6, 8)}_${now.slice(8)}`;

    if (c.existingTable) {
        const create = migrations.find((file) => file.endsWith(`_create_${c.table}_table.php`));

        if (!create)
            fail(`existingTable: no create_${c.table}_table migration in database/migrations.`);

        // The index must run after the table exists, whatever the clock says.
        if (stamp <= create.slice(0, 17)) {
            const next = String(Number(create.slice(11, 17)) + 1).padStart(6, '0');
            stamp = `${create.slice(0, 11)}${next}`;
        }

        const suffix = `_add_unique_index_to_${c.table}_name.php`;

        if (!migrations.some((file) => file.endsWith(suffix))) {
            files[`database/migrations/${stamp}${suffix}`] = indexMigration(c);
        }
    } else if (!migrations.some((file) => file.endsWith(`_create_${c.table}_table.php`))) {
        files[`database/migrations/${stamp}_create_${c.table}_table.php`] = createMigration(c);
    }

    files[`database/factories/${c.Entity}Factory.php`] = factory(c);

    return files;
}

function indexMigration(c) {
    return php(`use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

/** The name is the natural key; the index also covers the default list order. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('${c.table}', function (Blueprint $table): void {
            $table->unique('${c.name}');
        });
    }

    public function down(): void
    {
        Schema::table('${c.table}', function (Blueprint $table): void {
            $table->dropUnique(['${c.name}']);
        });
    }
};
`);
}

function createMigration(c) {
    const column = (field) => {
        if (field.type === 'text') return `$table->text('${field.name}')->nullable();`;
        if (field.type === 'severity')
            return `$table->string('${field.name}', 10)->default('low');`;
        if (field.type === 'date') return `$table->date('${field.name}')->nullable();`;
        if (field.type === 'url')
            return `$table->string('${field.name}', ${field.max})->nullable();`;

        return `$table->string('${field.name}')->nullable();`;
    };

    return php(`use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('${c.table}', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('${c.name}')->unique();
${c.fields.map((field) => `            ${column(field)}`).join('\n')}${c.trackAuthor ? "\n            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnUpdate()->nullOnDelete();" : ''}
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('${c.table}');
    }
};
`);
}

function factory(c) {
    const fake = (field) =>
        ({
            string: 'fake()->words(2, true)',
            text: 'fake()->sentence()',
            phone: "'+1888'.fake()->numerify('#######')",
            email: 'fake()->unique()->safeEmail()',
            url: "'https://'.fake()->domainName()",
            severity: 'Severity::Low',
            date: 'null',
        })[field.type];
    const shape = (field) =>
        field.type === 'severity' ? 'Severity' : field.type === 'date' ? 'null' : 'string';

    return php(`namespace Database\\Factories;

${imports([
    'Illuminate\\Database\\Eloquent\\Factories\\Factory',
    `Modules\\${c.Module}\\Models\\${c.Entity}`,
    c.has('severity') ? 'Shared\\Domain\\Enums\\Severity' : null,
])}

/**
 * @extends Factory<${c.Entity}>
 */
class ${c.Entity}Factory extends Factory
{
    /** @var class-string<${c.Entity}> */
    protected $model = ${c.Entity}::class;

    /**
     * @return array{
     *     ${c.name}: string,
${c.fields.map((field) => `     *     ${field.name}: ${shape(field)},`).join('\n')}${c.trackAuthor ? '\n     *     user_id: null' : ''}
     * }
     */
    public function definition(): array
    {
        return [
            '${c.name}' => fake()->unique()->words(3, true),
${c.fields.map((field) => `            '${field.name}' => ${fake(field)},`).join('\n')}${c.trackAuthor ? "\n            'user_id' => null," : ''}
        ];
    }
}
`);
}

/* ------------------------------------------------------------------ patches */

function buildPatches(c) {
    const provider = `Modules\\${c.Module}\\Providers\\${c.Module}ServiceProvider`;
    const insertBefore = (source, marker, text) => {
        const at = source.indexOf(marker);

        return at === -1 ? null : source.slice(0, at) + text + source.slice(at);
    };

    const patches = [
        {
            file: 'src/Shared/Domain/Enums/Permission.php',
            describe: `${c.Entity} permission cases`,
            apply: (source) => {
                if (source.includes(`case ViewAny${c.Entity} =`)) return source;

                const cases = ACTIONS.map((action) => {
                    const prefix = action.replace(/([a-z])([A-Z])/g, '$1_$2').toUpperCase();

                    return `    case ${action}${c.Entity} = '${prefix}_${c.permission}';`;
                }).join('\n');

                return insertBefore(source, '    /**\n     * @return list<string>', `${cases}\n\n`);
            },
        },
        {
            file: 'database/seeders/RolePermissionSeeder.php',
            describe: `${c.permission} in the permission matrix`,
            apply: (source) => {
                const start = source.indexOf('private const array MODULES = [');
                const end = source.indexOf('\n    ];', start);

                if (start === -1 || end === -1) return null;
                if (source.slice(start, end).includes(`'${c.permission}',`)) return source;

                return `${source.slice(0, end)}\n        '${c.permission}',${source.slice(end)}`;
            },
        },
        {
            file: 'database/seeders/RolePermissionSeeder.php',
            describe: `${c.permission} in the catalogue role matrix`,
            apply: (source) => {
                const start = source.indexOf('private const array CATALOG_MODULES = [');
                const end = source.indexOf('\n    ];', start);

                if (start === -1 || end === -1) return null;
                if (source.slice(start, end).includes(`'${c.permission}',`)) return source;

                return `${source.slice(0, end)}\n        '${c.permission}',${source.slice(end)}`;
            },
        },
        {
            file: 'bootstrap/providers.php',
            describe: `${c.Module}ServiceProvider registration`,
            apply: (source) => {
                if (source.includes(`    ${c.Module}ServiceProvider::class,`)) return source;

                const imported = insertBefore(
                    source,
                    'use Shared\\Providers\\',
                    `use ${provider};\n`,
                );

                return imported === null
                    ? null
                    : insertBefore(
                          imported,
                          '    SharedServiceProvider::class,',
                          `    ${c.Module}ServiceProvider::class,\n`,
                      );
            },
        },
    ];

    if (c.trackAuthor) {
        patches.push({
            file: 'app/Models/User.php',
            describe: `inverse ${c.relation}() relation`,
            apply: (source) => {
                if (source.includes(`function ${c.relation}()`)) return source;

                const imported = insertBefore(
                    source,
                    'use Modules\\Post\\',
                    `use Modules\\${c.Module}\\Models\\${c.Entity};\n`,
                );

                return imported === null
                    ? null
                    : insertBefore(
                          imported,
                          '    /**\n     * Posts authored by this user.',
                          `    /**
     * ${sentence(c.labelPlural)} added by this user.
     *
     * @return HasMany<${c.Entity}, $this>
     */
    public function ${c.relation}(): HasMany
    {
        return $this->hasMany(${c.Entity}::class);
    }

`,
                      );
            },
        });
    }

    return patches;
}
