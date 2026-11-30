<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * The users who created and last updated a record. Nothing is filled in automatically:
 * the code that writes the record sets created_by and updated_by, or calls one of the
 * "WithAudit" methods below.
 *
 * @property ?int $created_by
 * @property ?int $updated_by
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read ?User $createdBy
 * @property-read ?User $updatedBy
 *
 * @mixin Model
 */
trait HasAuditUsers
{
    public function initializeHasAuditUsers(): void
    {
        $this->mergeFillable(['created_by', 'updated_by']);
        $this->mergeCasts(['created_by' => 'integer', 'updated_by' => 'integer']);
    }

    /**
     * updateOrCreate() for imports: a new row names the signed-in user as creator and updater, an
     * existing row gets a new updater only when a value really changes, so a re-run leaves it alone.
     *
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $values
     */
    public static function updateOrCreateWithAudit(array $attributes, array $values = []): static
    {
        return static::firstOrNew($attributes)->saveWithAudit($values);
    }

    /**
     * Fill and save, naming the signed-in user only when something is new or different.
     *
     * @param  array<string, mixed>  $values
     */
    public function saveWithAudit(array $values = []): static
    {
        $this->fill($values);

        if (! $this->exists) {
            $this->created_by = Auth::id();
        }

        if (! $this->exists || $this->hasRealChanges()) {
            $this->updated_by = Auth::id();
            $this->save();
        }

        return $this;
    }

    /**
     * Whether a filled value differs from the stored one. Without a cast, Eloquent calls 100 and a
     * stored "100.00" different, so a decimal is compared at the number of places the database keeps.
     */
    private function hasRealChanges(): bool
    {
        foreach ($this->getDirty() as $column => $value) {
            $stored = $this->getRawOriginal($column);
            $sameNumber = is_numeric($value) && is_string($stored) && preg_match('/^-?\d+\.(\d+)$/', $stored, $places) === 1
                && round((float) $value, strlen($places[1])) === (float) $stored;

            if (! $sameNumber) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the screen shows about this record.
     *
     * @return array{created_by: string, created_at: ?string, updated_by: string, updated_at: ?string}
     */
    public function auditInfo(): array
    {
        return static::describeAudit($this->createdBy?->name, $this->created_at, $this->updatedBy?->name, $this->updated_at);
    }

    /**
     * An unknown user reads "Not recorded": the screen must not guess who it was.
     *
     * @return array{created_by: string, created_at: ?string, updated_by: string, updated_at: ?string}
     */
    public static function describeAudit(?string $createdBy, mixed $createdAt, ?string $updatedBy, mixed $updatedAt): array
    {
        $time = fn (mixed $value): ?string => blank($value) ? null : rescue(
            fn () => Carbon::parse($value)->setTimezone(config('app.timezone'))->format('d M Y, h:i A'),
            null,
            false,
        );

        return [
            'created_by' => $createdBy ?? 'Not recorded',
            'created_at' => $time($createdAt),
            'updated_by' => $updatedBy ?? 'Not recorded',
            'updated_at' => $time($updatedAt),
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
