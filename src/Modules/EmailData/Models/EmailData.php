<?php

declare(strict_types=1);

namespace Modules\EmailData\Models;

use App\Models\User;
use Database\Factories\EmailDataFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\HasBuilder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Shared\Infrastructure\Persistence\Catalog\CatalogBuilder;
use Shared\Infrastructure\Persistence\Catalog\CatalogModel;

/**
 * @property string $email
 * @property string|null $phone
 * @property string|null $type
 * @property string|null $description
 * @property int|null $user_id
 * @property-read User|null $user
 *
 * @mixin \Eloquent
 */
#[Table('email_data')]
#[Fillable(['email', 'phone', 'type', 'description'])]
#[UseEloquentBuilder(CatalogBuilder::class)]
final class EmailData extends CatalogModel
{
    /** @use HasBuilder<CatalogBuilder<EmailData>> */
    use HasBuilder;

    /** @use HasFactory<EmailDataFactory> */
    use HasFactory;

    public static function nameColumn(): string
    {
        return 'email';
    }

    public static function nameLabel(): string
    {
        return 'email address';
    }

    /** @return list<string> */
    public static function searchColumns(): array
    {
        return ['email', 'phone', 'type', 'description'];
    }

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

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'user_id' => 'integer',
        ];
    }

    protected static function newFactory(): EmailDataFactory
    {
        return EmailDataFactory::new();
    }
}
