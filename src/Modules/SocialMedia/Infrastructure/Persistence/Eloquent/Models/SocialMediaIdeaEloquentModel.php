<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models;

use App\Models\User;
use Database\Factories\SocialMediaIdeaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $uuid
 * @property string|null $niche
 * @property string $title
 * @property string|null $angle
 * @property string|null $hook
 * @property string|null $key_trend
 * @property string|null $audience
 * @property string|null $platform
 * @property string|null $funnel_stage
 * @property string|null $business_goal
 * @property string $source
 * @property int|null $created_by
 * @property-read User|null $user
 */
#[Table('social_media_ideas')]
#[Fillable([
    'niche', 'title', 'angle', 'hook', 'key_trend', 'audience',
    'platform', 'funnel_stage', 'business_goal', 'source', 'created_by',
])]
final class SocialMediaIdeaEloquentModel extends Model
{
    /** @use HasFactory<SocialMediaIdeaFactory> */
    use HasFactory, HasUuids;

    protected $hidden = ['id', 'created_by'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function newFactory(): SocialMediaIdeaFactory
    {
        return SocialMediaIdeaFactory::new();
    }
}
