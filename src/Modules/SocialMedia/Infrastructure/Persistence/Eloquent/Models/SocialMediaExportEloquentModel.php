<?php

declare(strict_types=1);

namespace Modules\SocialMedia\Infrastructure\Persistence\Eloquent\Models;

use App\Models\User;
use Database\Factories\SocialMediaExportFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $uuid
 * @property int $user_id
 * @property string $status
 * @property string|null $path
 * @property string|null $error
 * @property array<string, mixed>|null $filters
 * @property Carbon|null $expires_at
 * @property-read User|null $user
 */
#[Table('social_media_exports')]
#[Fillable(['user_id', 'status', 'path', 'error', 'filters', 'expires_at'])]
final class SocialMediaExportEloquentModel extends Model
{
    /** @use HasFactory<SocialMediaExportFactory> */
    use HasFactory, HasUuids;

    protected $hidden = ['id', 'user_id', 'path'];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function newFactory(): SocialMediaExportFactory
    {
        return SocialMediaExportFactory::new();
    }
}
