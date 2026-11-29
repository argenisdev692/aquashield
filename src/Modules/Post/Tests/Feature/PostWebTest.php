<?php

declare(strict_types=1);

use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Blog\Models\BlogCategory;
use Modules\Post\Domain\Enums\PostStatus;
use Modules\Post\Infrastructure\Persistence\Eloquent\Models\PostEloquentModel;
use Modules\Post\Tests\Support\PostTestFixtures;
use Shared\Domain\Enums\Permission as PermissionName;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Cache::flush();
    Storage::fake('r2');

    $this->admin = PostTestFixtures::superAdmin();
    $this->category = BlogCategory::factory()->create(['blog_category_name' => 'Alpha']);
});

/** @param list<string> $permissions */
function postWebActor(array $permissions): User
{
    foreach ($permissions as $permission) {
        Permission::query()->firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
    }

    $user = User::factory()->create();
    $user->givePermissionTo($permissions);

    return $user;
}

/**
 * @param array<string, mixed> $overrides
 * @return array<string, mixed>
 */
function postWebPayload(BlogCategory $category, array $overrides = []): array
{
    return [
        'title' => 'Web draft',
        'content' => '<p>Web body</p>',
        'category_uuid' => $category->uuid,
        'status' => 'draft',
        ...$overrides,
    ];
}

it('redirects guests to login', function (): void {
    $this->get('/posts')->assertRedirect('/login');
    $this->post('/posts', [])->assertRedirect('/login');
});

it('forbids authenticated users without post permissions', function (): void {
    $actor = User::factory()->create();

    $this->actingAs($actor)->get('/posts')->assertForbidden();
    $this->actingAs($actor)->get('/posts/create')->assertForbidden();
    $this->actingAs($actor)->post('/posts', [])->assertForbidden();
});

it('requires the exact singular permission on every web route', function (): void {
    $post = PostEloquentModel::factory()->create(['category_id' => $this->category->id]);
    $unknown = '018f0f4e-7b6a-7cc2-8a4e-9d0f6f52d111';
    $cases = [
        [PermissionName::ViewAnyPost->value, 'get', '/posts', [], 200],
        [PermissionName::CreatePost->value, 'get', '/posts/create', [], 200],
        [PermissionName::CreatePost->value, 'post', '/posts', [], 302],
        [PermissionName::ViewPost->value, 'get', "/posts/{$post->uuid}", [], 200],
        [PermissionName::UpdatePost->value, 'get', "/posts/{$post->uuid}/edit", [], 200],
        [PermissionName::UpdatePost->value, 'put', "/posts/{$post->uuid}", [], 302],
        [PermissionName::DeletePost->value, 'delete', "/posts/{$unknown}", [], 404],
        [PermissionName::RestorePost->value, 'patch', "/posts/{$unknown}/restore", [], 404],
        [PermissionName::BulkDeletePost->value, 'post', '/posts/bulk-delete', [], 302],
        [PermissionName::BulkRestorePost->value, 'post', '/posts/bulk-restore', [], 302],
    ];

    foreach ($cases as [$permission, $method, $url, $data, $expectedStatus]) {
        $wrongPermission = $permission === PermissionName::ViewAnyPost->value
            ? PermissionName::CreatePost->value
            : PermissionName::ViewAnyPost->value;
        $send = fn (User $actor): TestResponse => match ($method) {
            'get' => $this->actingAs($actor)->get($url),
            'post' => $this->actingAs($actor)->post($url, $data),
            'put' => $this->actingAs($actor)->put($url, $data),
            'delete' => $this->actingAs($actor)->delete($url, $data),
            'patch' => $this->actingAs($actor)->patch($url, $data),
        };

        $send(postWebActor([$wrongPermission]))->assertForbidden();
        $send(postWebActor([$permission]))->assertStatus($expectedStatus);
    }
});

it('renders filtered posts and active category options with capabilities', function (): void {
    $post = PostEloquentModel::factory()->create([
        'category_id' => $this->category->id,
        'post_title' => 'Beta draft',
        'post_status' => 'draft',
    ]);
    PostEloquentModel::factory()->published()->create(['category_id' => $this->category->id]);
    BlogCategory::factory()->suspended()->create();
    $deleted = BlogCategory::factory()->create();
    $deleted->delete();

    $this->actingAs($this->admin)
        ->get('/posts?search=Beta&filter[status]=draft&sort=-post_title&per_page=1')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Posts/Index')
            ->has('posts.data', 1)
            ->where('posts.data.0.uuid', $post->uuid)
            ->where('posts.meta.total', 1)
            ->where('filters.status', 'draft')
            ->where('filters.sort_field', 'post_title')
            ->where('filters.sort_order', -1)
            ->has('categoryOptions', 1)
            ->where('categoryOptions.0.uuid', $this->category->uuid)
            ->where('canCreate', true)
            ->where('canView', true)
            ->where('canUpdate', true)
            ->where('canDelete', true)
            ->where('canRestore', true)
            ->where('canBulkDelete', true)
            ->where('canBulkRestore', true)
        );
});

it('combines category date trashed and ascending sort filters', function (): void {
    $actor = postWebActor([PermissionName::ViewAnyPost->value]);
    $otherCategory = BlogCategory::factory()->create();
    $from = now()->subDays(5)->toDateString();
    $to = now()->subDay()->toDateString();
    $target = PostEloquentModel::factory()->create([
        'category_id' => $this->category->id,
        'post_title' => 'Zeta target',
        'created_at' => now()->subDays(3),
    ]);
    PostEloquentModel::factory()->create([
        'category_id' => $otherCategory->id,
        'post_title' => 'Alpha other category',
        'created_at' => now()->subDays(3),
    ]);
    PostEloquentModel::factory()->create([
        'category_id' => $this->category->id,
        'post_title' => 'Old outside range',
        'created_at' => now()->subDays(10),
    ]);
    $deleted = PostEloquentModel::factory()->create([
        'category_id' => $this->category->id,
        'post_title' => 'Beta deleted',
        'created_at' => now()->subDays(2),
    ]);
    $deleted->delete();
    $query = [
        'filter' => [
            'category_uuid' => $this->category->uuid,
            'date_from' => $from,
            'date_to' => $to,
        ],
        'sort' => 'post_title',
    ];

    $this->actingAs($actor)
        ->get('/posts?'.http_build_query($query))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts.data', 1)
            ->where('posts.data.0.uuid', $target->uuid)
            ->where('filters.category_uuid', $this->category->uuid)
            ->where('filters.date_from', $from)
            ->where('filters.date_to', $to)
            ->where('filters.trashed', false)
            ->where('filters.sort_field', 'post_title')
            ->where('filters.sort_order', 1)
        );

    $query['filter']['trashed'] = 1;
    $this->actingAs($actor)
        ->get('/posts?'.http_build_query($query))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts.data', 1)
            ->where('posts.data.0.uuid', $deleted->uuid)
            ->where('posts.data.0.is_deleted', true)
            ->where('filters.trashed', true)
        );
});

it('renders the create screen and stores a draft through Inertia', function (): void {
    $actor = postWebActor([
        PermissionName::CreatePost->value,
        PermissionName::ViewPost->value,
    ]);

    $this->actingAs($actor)
        ->get('/posts/create')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Posts/Create')
            ->where('categoryOptions.0.uuid', $this->category->uuid)
        );

    $response = $this->actingAs($actor)
        ->from('/posts/create')
        ->post('/posts', postWebPayload($this->category));

    $post = PostEloquentModel::query()->sole();
    $response->assertRedirect(route('posts.show', ['uuid' => $post->uuid]))
        ->assertSessionHas('status', 'Post created.');

    expect($post->post_title)->toBe('Web draft')
        ->and($post->post_content)->toBe('<p>Web body</p>')
        ->and($post->post_status)->toBe(PostStatus::Draft);
});

it('returns write-only actors to destinations they can access', function (): void {
    $creator = postWebActor([PermissionName::CreatePost->value]);

    $this->actingAs($creator)
        ->post('/posts', postWebPayload($this->category))
        ->assertRedirect('/dashboard');

    $editor = postWebActor([PermissionName::UpdatePost->value]);
    $post = PostEloquentModel::factory()->create(['category_id' => $this->category->id]);

    $this->actingAs($editor)
        ->put("/posts/{$post->uuid}", postWebPayload($this->category, [
            'title' => 'Updated without view access',
        ]))
        ->assertRedirect(route('posts.edit', ['uuid' => $post->uuid]));
});

it('returns session validation errors from the web write boundary', function (): void {
    $actor = postWebActor([
        PermissionName::CreatePost->value,
        PermissionName::ViewAnyPost->value,
    ]);

    $this->actingAs($actor)
        ->from('/posts/create')
        ->post('/posts', [])
        ->assertSessionHasErrors(['title', 'content', 'category_uuid', 'status']);

    $this->actingAs($actor)
        ->getJson('/posts?filter[status]=suspended')
        ->assertStatus(422)
        ->assertJsonValidationErrors('status');

    $this->actingAs($actor)
        ->getJson('/posts?filter=invalid')
        ->assertStatus(422)
        ->assertJsonValidationErrors('filter');

    $this->actingAs($actor)
        ->getJson('/posts?sort[]=post_title')
        ->assertStatus(422)
        ->assertJsonValidationErrors('sort');

    $this->actingAs($actor)
        ->getJson('/posts?filter[sort][]=post_title')
        ->assertStatus(422)
        ->assertJsonValidationErrors('sort');
});

it('renders the edit screen and updates a post', function (): void {
    $actor = postWebActor([
        PermissionName::UpdatePost->value,
        PermissionName::ViewPost->value,
    ]);
    $post = PostEloquentModel::factory()->create(['category_id' => $this->category->id]);

    $this->actingAs($actor)
        ->get("/posts/{$post->uuid}/edit")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Posts/Edit')
            ->where('post.data.uuid', $post->uuid)
            ->where('categoryOptions.0.uuid', $this->category->uuid)
        );

    $this->actingAs($actor)
        ->put("/posts/{$post->uuid}", postWebPayload($this->category, [
            'title' => 'Updated web post',
            'content' => '<p>Updated body</p>',
        ]))
        ->assertRedirect(route('posts.show', ['uuid' => $post->uuid]))
        ->assertSessionHas('status', 'Post updated.');

    expect($post->refresh()->post_title)->toBe('Updated web post')
        ->and($post->post_content)->toBe('<p>Updated body</p>');
});

it('maps unknown updates and domain failures through the web error boundary', function (): void {
    $actor = postWebActor([
        PermissionName::UpdatePost->value,
        PermissionName::ViewPost->value,
    ]);
    $unknown = '018f0f4e-7b6a-7cc2-8a4e-9d0f6f52d111';

    $this->actingAs($actor)
        ->put("/posts/{$unknown}", postWebPayload($this->category))
        ->assertNotFound();

    $post = PostEloquentModel::factory()->create(['category_id' => $this->category->id]);

    $this->actingAs($actor)
        ->from("/posts/{$post->uuid}/edit")
        ->put("/posts/{$post->uuid}", [
            ...postWebPayload($this->category),
            'remove_cover' => true,
            'cover_image' => UploadedFile::fake()->image('cover.jpg', 1600, 900),
        ])
        ->assertSessionHasErrors('message');
});

it('shows soft-deletes and restores a post through Inertia routes', function (): void {
    $actor = postWebActor([
        PermissionName::ViewPost->value,
        PermissionName::DeletePost->value,
        PermissionName::RestorePost->value,
    ]);
    $post = PostEloquentModel::factory()->create(['category_id' => $this->category->id]);

    $this->actingAs($actor)
        ->get("/posts/{$post->uuid}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Posts/Show')
            ->where('post.data.uuid', $post->uuid)
            ->where('post.data.is_deleted', false)
            ->where('canUpdate', false)
            ->where('canDelete', true)
            ->where('canRestore', false)
            ->where('returnTo', '/dashboard')
        );

    $this->actingAs($actor)
        ->from("/posts/{$post->uuid}")
        ->delete("/posts/{$post->uuid}")
        ->assertRedirect("/posts/{$post->uuid}")
        ->assertSessionHas('status', 'Post deleted.');
    $this->assertSoftDeleted($post);

    $this->actingAs($actor)
        ->get("/posts/{$post->uuid}")
        ->assertInertia(fn (Assert $page) => $page
            ->where('post.data.is_deleted', true)
            ->where('canUpdate', false)
            ->where('canDelete', false)
            ->where('canRestore', true)
        );

    $this->actingAs($actor)
        ->from('/posts?filter[trashed]=1')
        ->patch("/posts/{$post->uuid}/restore")
        ->assertRedirect('/posts?filter[trashed]=1')
        ->assertSessionHas('status', 'Post restored.');
    $this->assertNotSoftDeleted($post);
});

it('bulk-deletes and bulk-restores selected posts', function (): void {
    $actor = postWebActor([
        PermissionName::BulkDeletePost->value,
        PermissionName::BulkRestorePost->value,
    ]);
    $posts = PostEloquentModel::factory()->count(3)->create(['category_id' => $this->category->id]);
    $uuids = $posts->pluck('uuid')->all();

    $this->actingAs($actor)
        ->from('/posts')
        ->post('/posts/bulk-delete', ['uuids' => $uuids])
        ->assertRedirect('/posts')
        ->assertSessionHas('status', '3 posts deleted.');

    foreach ($posts as $post) {
        $this->assertSoftDeleted($post);
    }

    $this->actingAs($actor)
        ->from('/posts?filter[trashed]=1')
        ->post('/posts/bulk-restore', ['uuids' => $uuids])
        ->assertRedirect('/posts?filter[trashed]=1')
        ->assertSessionHas('status', '3 posts restored.');

    foreach ($posts as $post) {
        $this->assertNotSoftDeleted($post);
    }
});

it('rejects malformed bulk UUID payloads on both lifecycle endpoints', function (): void {
    $uuid = '0192f0c0-0000-7000-8000-000000000001';
    $payloads = [
        [],
        ['uuids' => []],
        ['uuids' => ['not-a-uuid']],
        ['uuids' => [$uuid, $uuid]],
        ['uuids' => array_map(static fn (): string => (string) Str::uuid7(), range(1, 501))],
    ];

    foreach (['/posts/bulk-delete', '/posts/bulk-restore'] as $endpoint) {
        foreach ($payloads as $payload) {
            $this->actingAs($this->admin)
                ->postJson($endpoint, $payload)
                ->assertStatus(422)
                ->assertJsonStructure(['errors']);
        }
    }
});

it('returns 404 for malformed and unknown UUIDs', function (): void {
    $actor = postWebActor([PermissionName::ViewPost->value]);

    $this->actingAs($actor)->get('/posts/not-a-uuid')->assertNotFound();
    $this->actingAs($actor)
        ->get('/posts/018f0f4e-7b6a-7cc2-8a4e-9d0f6f52d111')
        ->assertNotFound();
});
