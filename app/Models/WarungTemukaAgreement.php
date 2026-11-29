<?php

namespace App\Models;

use BadMethodCallException;
use Database\Factories\WarungTemukaAgreementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'warung_id',
    'user_id',
    'tipe',
    'versi_kebijakan',
    'metadata',
    'created_at',
])]
class WarungTemukaAgreement extends Model
{
    /** @use HasFactory<WarungTemukaAgreementFactory> */
    use HasFactory;

    /**
     * The name of the "updated at" column.
     * This table is append-only and does not record updates.
     *
     * @var string|null
     */
    public const UPDATED_AT = null;

    /**
     * Boot model events to prevent updating or deleting.
     */
    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new BadMethodCallException('WarungTemukaAgreement is append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new BadMethodCallException('WarungTemukaAgreement is append-only and cannot be deleted.');
        });
    }

    public function warung(): BelongsTo
    {
        return $this->belongsTo(Warung::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Prevent updates to preserve append-only audit semantics.
     * Note: This is an application-level guard and does not replace database-level privileges.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $options
     */
    public function update(array $attributes = [], array $options = []): bool
    {
        throw new BadMethodCallException('WarungTemukaAgreement is append-only and cannot be updated.');
    }

    /**
     * Prevent deletion to preserve append-only audit semantics.
     * Note: This is an application-level guard and does not replace database-level privileges.
     */
    public function delete(): ?bool
    {
        throw new BadMethodCallException('WarungTemukaAgreement is append-only and cannot be deleted.');
    }

    /**
     * Prevent $model->save() from executing update queries on existing records.
     */
    protected function performUpdate(Builder $query): bool
    {
        throw new BadMethodCallException('WarungTemukaAgreement is append-only and cannot be updated.');
    }

    /**
     * Prevent internal model deletion logic.
     */
    protected function performDeleteOnModel(): void
    {
        throw new BadMethodCallException('WarungTemukaAgreement is append-only and cannot be deleted.');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
