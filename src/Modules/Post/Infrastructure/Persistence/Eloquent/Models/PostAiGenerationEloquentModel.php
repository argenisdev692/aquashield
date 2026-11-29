<?php

declare(strict_types=1);

namespace Modules\Post\Infrastructure\Persistence\Eloquent\Models;

use App\Models\User;
use Database\Factories\PostAiGenerationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Post\Domain\Enums\PostAiGenerationStatus;
use Modules\Post\Domain\Enums\PostImageMode;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $id
 * @property string $uuid
 * @property string $topic
 * @property string|null $angle
 * @property string|null $key_trend
 * @property string $provider
 * @property string $model
 * @property PostImageMode $image_mode
 * @property PostAiGenerationStatus $status
 * @property string|null $stage_message
 * @property int $progress
 * @property int $iteration
 * @property array<string, mixed>|null $result
 * @property string|null $error_message
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property int|null $created_by
 */
final class PostAiGenerationEloquentModel extends Model
{
    /** @use HasFactory<PostAiGenerationFactory> */
    use HasFactory;

    use HasUuids;
    use LogsActivity;

    protected $table = 'post_ai_generations';

    protected $fillable = [
        'uuid', 'topic', 'angle', 'key_trend', 'provider', 'model', 'image_mode', 'status',
        'stage_message', 'progress', 'iteration', 'result', 'error_message',
        'started_at', 'finished_at', 'created_by',
    ];

    protected $hidden = ['id', 'created_by'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /** @return BelongsTo<User, $this> */
    public function causer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => PostAiGenerationStatus::class,
            'image_mode' => PostImageMode::class,
            'result' => 'array',
            'progress' => 'integer',
            'iteration' => 'integer',
            'created_by' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'iteration', 'progress'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('post');
    }

    protected static function newFactory(): PostAiGenerationFactory
    {
        return PostAiGenerationFactory::new();
    }
}
