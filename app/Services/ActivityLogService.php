<?php

namespace App\Services;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Enums\Activity\AuthActivityEnum;
use App\Enums\Activity\ImportActivityEnum;
use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Spatie\Activitylog\Contracts\Activity;

/**
 * The one way to write the activity log. Call it after a write (before it, for a delete),
 * inside the same transaction when there is one.
 */
class ActivityLogService
{
    private const HIDDEN_KEYS = [
        'password', 'password_confirmation', 'current_password', 'new_password', 'new_password_confirmation',
        'portal_password', 'remember_token', 'token', '_token', 'access_token', 'refresh_token', 'secret', 'api_key',
    ];

    /** The log already says who did it, so these columns are not repeated as changed values. */
    private const AUDIT_KEYS = ['created_by', 'updated_by'];

    /** First path segment of the company pages => session key of that company's branch. */
    private const BRANCH_SESSION_KEYS = [
        'chevron'      => 'active_branch_id',
        'nas-freights' => 'nas_freights_branch_id',
        'nas-trading'  => 'nas_trading_branch_id',
    ];

    public function logAuth(AuthActivityEnum $event, ?Model $subject = null): ?Activity
    {
        return $this->log(
            logName: ActivityLogNameEnum::AUTH,
            description: $event->value,
            subject: $subject,
            causer: $subject,
            event: $event->name,
        );
    }

    public function logFailedLogin(string $login): ?Activity
    {
        return $this->log(
            logName: ActivityLogNameEnum::AUTH,
            description: AuthActivityEnum::LOGIN_FAILED->value,
            additionalProperties: ['attempted_login' => Str::limit($login, 255, '')],
            event: AuthActivityEnum::LOGIN_FAILED->name,
        );
    }

    /**
     * The causer defaults to the signed-in user. Company and branch default to the ones of the
     * company page being used; pass them when the record belongs to a company chosen elsewhere.
     * Returns null when the package is switched off (ACTIVITY_LOGGER_ENABLED=false).
     *
     * @param  array<string, mixed>  $additionalProperties
     */
    public function log(
        ActivityLogNameEnum $logName,
        string $description,
        ?Model $subject = null,
        ?Model $causer = null,
        array $additionalProperties = [],
        ?string $event = null,
        ?int $companyId = null,
        ?int $branchId = null,
    ): ?Activity {
        if ($companyId === null) {
            [$companyId, $branchId] = $this->currentCompanyAndBranch();
        }

        $activity = activity($logName->value)
            ->withProperties($this->sanitizeProperties([
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
                ...$additionalProperties,
            ]))
            ->tap(function (Activity $entry) use ($companyId, $branchId): void {
                $entry->company_id = $companyId;
                $entry->branch_id = $branchId;
            });

        if ($event) {
            $activity->event($event);
        }

        if ($causer) {
            $activity->causedBy($causer);
        }

        if ($subject) {
            $activity->performedOn($subject);
        }

        return $activity->log($description);
    }

    /**
     * One entry for a whole import run, never one per row. The uploaded file name is added.
     *
     * @param  array<string, mixed>  $result  The import's answer; a list (such as the skipped rows) is stored as its size.
     * @param  ?string  $companySlug  Only for imports that are not on a company page (API, admin).
     */
    public function logImport(ActivityLogNameEnum $logName, string $what, array $result, ?string $companySlug = null): ?Activity
    {
        $counts = collect($result)->except('message')
            ->map(fn (mixed $value) => is_array($value) && $value !== [] && array_is_list($value) ? count($value) : $value)
            ->all();

        return $this->log(
            logName: $logName,
            description: ImportActivityEnum::IMPORT->value.': '.$what,
            additionalProperties: ['attributes' => array_filter(['file' => request()->file('file')?->getClientOriginalName()]) + $counts],
            event: ImportActivityEnum::IMPORT->name,
            companyId: $companySlug ? Company::where('slug', $companySlug)->value('id') : null,
        );
    }

    /**
     * The columns an update really changed, with their old values. Both sides are read the way the
     * database writes them, so a form value of 100 against a stored 100.00 is not a change.
     * Take $original with getRawOriginal() before the update.
     *
     * @param  array<string, mixed>  $original
     * @return array{attributes: array<string, mixed>, old: array<string, mixed>}
     */
    public function changes(Model $model, array $original): array
    {
        $current = $model->fresh()?->getAttributes() ?? $model->getAttributes();
        $text = fn (mixed $value): ?string => $value === null ? null : (string) (is_bool($value) ? (int) $value : $value);

        $keys = array_filter(
            array_keys(Arr::except($original, [$model->getUpdatedAtColumn(), ...self::AUDIT_KEYS])),
            fn (string $key) => $text($original[$key]) !== $text($current[$key] ?? null),
        );

        return ['attributes' => Arr::only($current, $keys), 'old' => Arr::only($original, $keys)];
    }

    /**
     * A record's filled-in values, for a create ('attributes') or delete ('old') entry.
     *
     * @return array<string, mixed>
     */
    public function values(Model $model): array
    {
        return Arr::except(
            array_filter($model->getAttributes(), fn (mixed $value) => $value !== null && $value !== ''),
            [$model->getKeyName(), $model->getCreatedAtColumn(), $model->getUpdatedAtColumn(), ...self::AUDIT_KEYS],
        );
    }

    /**
     * A document's rows as one readable line. $fields maps a column (or "relation.column") to the
     * word shown before its value, or '' for the value alone. Empty values are left out.
     *
     * @param  iterable<Model>  $rows
     * @param  array<string, string>  $fields
     */
    public function lines(iterable $rows, array $fields): string
    {
        return collect($rows)->map(fn (Model $row) => collect($fields)
            ->map(function (string $label, string $field) use ($row) {
                $value = data_get($row, $field);
                $value = $value instanceof \DateTimeInterface ? $value->format('d-m-Y') : (string) $value;

                return $value === '' ? null : trim("{$label} {$value}");
            })
            ->filter()
            ->implode(', '))->implode('; ');
    }

    /**
     * What differs between two readable snapshots taken before and after a change.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{attributes: array<string, mixed>, old: array<string, mixed>}
     */
    public function difference(array $before, array $after): array
    {
        $keys = array_keys(array_diff_assoc($after, $before) + array_diff_assoc($before, $after));

        return ['attributes' => Arr::only($after, $keys), 'old' => Arr::only($before, $keys)];
    }

    /**
     * A changed list (permissions, branches, customers) as `{name}_removed` and `{name}_added`.
     * Merge the result into the other properties with array_merge_recursive().
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     * @return array{attributes?: array<string, string>, old?: array<string, string>}
     */
    public function listChanges(string $name, array $before, array $after): array
    {
        $changes = [];

        if ($removed = array_diff($before, $after)) {
            $changes['old'] = ["{$name}_removed" => implode(', ', $removed)];
        }

        if ($added = array_diff($after, $before)) {
            $changes['attributes'] = ["{$name}_added" => implode(', ', $added)];
        }

        return $changes;
    }

    /**
     * @return array{?int, ?int}
     */
    private function currentCompanyAndBranch(): array
    {
        $branchKey = self::BRANCH_SESSION_KEYS[request()->segment(1)] ?? null;

        if ($branchKey === null) {
            return [null, null];
        }

        $companyId = session('active_company_id');
        $branchId = session($branchKey);

        return [$companyId ? (int) $companyId : null, $branchId ? (int) $branchId : null];
    }

    /**
     * @param  array<array-key, mixed>  $properties
     * @return array<array-key, mixed>
     */
    private function sanitizeProperties(array $properties): array
    {
        foreach ($properties as $key => $value) {
            if (in_array($key, self::HIDDEN_KEYS, true)) {
                $properties[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $properties[$key] = $this->sanitizeProperties($value);
            }
        }

        return $properties;
    }
}
