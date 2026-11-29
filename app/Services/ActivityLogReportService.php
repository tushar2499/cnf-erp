<?php

namespace App\Services;

use App\Enums\Activity\ActivityLogNameEnum;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Yajra\DataTables\Facades\DataTables;

/**
 * Reads the activity log for the User Activity Report, "My Activity Log" and their downloads.
 * Pass $onlyUserId to limit everything to one user's own entries.
 */
class ActivityLogReportService
{
    /**
     * @param  array<string, mixed>  $validated
     * @return array{from_date: string, to_date: string, user_ids: list<int>, events: list<string>, log_names: list<string>, company_ids: list<int>}
     */
    public function filters(array $validated): array
    {
        $today = now()->toDateString();
        $list = fn (string $key): array => array_values(array_filter($validated[$key] ?? []));

        return [
            'from_date'   => $validated['from_date'] ?? $today,
            'to_date'     => $validated['to_date'] ?? $today,
            'user_ids'    => array_map(intval(...), $list('user_ids')),
            'events'      => $list('events'),
            'log_names'   => $list('log_names'),
            'company_ids' => array_map(intval(...), $list('company_ids')),
        ];
    }

    /**
     * Filtered entries, not ordered.
     *
     * @param  array<string, mixed>  $filters  From filters()
     * @return Builder<Activity>
     */
    public function query(array $filters, ?int $onlyUserId = null): Builder
    {
        $userIds = $onlyUserId === null ? $filters['user_ids'] : [$onlyUserId];

        return Activity::query()
            ->leftJoin('users', fn ($join) => $join->on('users.id', '=', 'activity_log.causer_id')
                ->where('activity_log.causer_type', User::class))
            ->leftJoin('companies', 'companies.id', '=', 'activity_log.company_id')
            ->select('activity_log.*', 'users.name as causer_name', 'companies.name as company_name')
            ->whereBetween('activity_log.created_at', [$filters['from_date'].' 00:00:00', $filters['to_date'].' 23:59:59'])
            ->when($userIds, fn ($q) => $q->where('activity_log.causer_type', User::class)->whereIn('activity_log.causer_id', $userIds))
            ->when($filters['events'], fn ($q, $events) => $q->whereIn('activity_log.event', $events))
            ->when($filters['log_names'], fn ($q, $names) => $q->whereIn('activity_log.log_name', $names))
            ->when($filters['company_ids'], fn ($q, $ids) => $q->whereIn('activity_log.company_id', $ids));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function dataTable(array $filters, ?int $onlyUserId = null): JsonResponse
    {
        $query = $this->query($filters, $onlyUserId);
        $summary = $this->summary($query);

        // Latest entry first, until a column header is clicked: an unconditional order would override that sort.
        if (! request()->has('order')) {
            $query->orderByDesc('activity_log.created_at')->orderByDesc('activity_log.id');
        }

        $like = fn (string $column, ?callable $prepare = null) => fn ($q, string $keyword) => $q
            ->where($column, 'like', '%'.($prepare ? $prepare($keyword) : $keyword).'%');

        return DataTables::eloquent($query)
            ->addIndexColumn()
            ->addColumn('date_time', fn (Activity $a) => $this->row($a)['date_time'])
            ->addColumn('user', fn (Activity $a) => $this->row($a)['user'])
            ->addColumn('company', fn (Activity $a) => $this->row($a)['company'])
            ->addColumn('module', fn (Activity $a) => $this->row($a)['module'])
            ->addColumn('action', fn (Activity $a) => $this->row($a)['action'])
            ->addColumn('ip_address', fn (Activity $a) => $this->row($a)['ip_address'])
            ->addColumn('browser', fn (Activity $a) => $this->row($a)['browser'])
            ->addColumn('details', fn (Activity $a) => $this->details($a))
            ->filterColumn('user', $like('users.name'))
            ->filterColumn('company', $like('companies.name'))
            ->filterColumn('module', $like('activity_log.log_name', fn (string $k) => str_replace(' ', '_', Str::lower($k))))
            ->filterColumn('action', $like('activity_log.event', fn (string $k) => str_replace(' ', '_', Str::upper($k))))
            ->filterColumn('description', $like('activity_log.description'))
            ->filterColumn('ip_address', $like('activity_log.properties->ip_address'))
            ->orderColumn('date_time', 'activity_log.created_at $1, activity_log.id $1')
            ->orderColumn('user', 'users.name $1')
            ->orderColumn('company', 'companies.name $1')
            ->orderColumn('module', 'activity_log.log_name $1')
            ->orderColumn('action', 'activity_log.event $1')
            ->orderColumn('description', 'activity_log.description $1')
            ->orderColumn('ip_address', fn ($q, string $direction) => $q->orderBy('activity_log.properties->ip_address', $direction))
            ->only(['DT_RowIndex', 'date_time', 'user', 'company', 'module', 'action', 'event', 'description', 'ip_address', 'browser', 'details'])
            ->with('summary', $summary)
            ->toJson();
    }

    /**
     * The numbers above the table. They follow the filters, not the table's search box.
     *
     * @param  Builder<Activity>  $query
     * @return array{total: int, unique_users: int, top_action: string}
     */
    public function summary(Builder $query): array
    {
        $base = (clone $query)->toBase();

        $topEvent = (clone $base)
            ->select('activity_log.event')
            ->selectRaw('COUNT(*) as total')
            ->whereNotNull('activity_log.event')
            ->groupBy('activity_log.event')
            ->orderByDesc('total')
            ->value('event');

        return [
            'total'        => (clone $base)->count(),
            'unique_users' => (clone $base)->whereNotNull('activity_log.causer_id')->distinct()->count('activity_log.causer_id'),
            'top_action'   => $topEvent ? $this->eventLabel($topEvent) : '—',
        ];
    }

    /**
     * Choices for the filter boxes. Actions and modules are the ones that were really logged.
     *
     * @return array{users: array<int, string>, events: array<string, string>, modules: array<string, string>, companies: array<int, string>}
     */
    public function options(?int $onlyUserId = null): array
    {
        $distinct = fn (string $column) => Activity::query()
            ->when($onlyUserId, fn ($q, $id) => $q->where('causer_type', User::class)->where('causer_id', $id))
            ->whereNotNull($column)
            ->distinct()
            ->orderBy($column)
            ->pluck($column);

        return [
            'users'     => $onlyUserId === null ? User::orderBy('name')->pluck('name', 'id')->all() : [],
            'events'    => $distinct('event')->mapWithKeys(fn (string $e) => [$e => $this->eventLabel($e)])->all(),
            'modules'   => $distinct('log_name')->mapWithKeys(fn (string $n) => [$n => $this->moduleLabel($n)])->all(),
            'companies' => Company::orderBy('id')->pluck('name', 'id')->all(),
        ];
    }

    /**
     * One entry as shown on screen and in downloads. Expects the joined names from query().
     *
     * @return array{date_time: string, user: string, company: string, module: string, action: string, description: string, ip_address: string, browser: string}
     */
    public function row(Activity $activity): array
    {
        return [
            'date_time'   => $activity->created_at->format('d-m-Y H:i:s'),
            'user'        => $activity->causer_name ?? '—',
            'company'     => $activity->company_name ?? '—',
            'module'      => $this->moduleLabel((string) $activity->log_name),
            'action'      => $this->eventLabel((string) $activity->event),
            'description' => $activity->description,
            'ip_address'  => $activity->properties?->get('ip_address') ?? '—',
            'browser'     => $this->browser($activity->properties?->get('user_agent')),
        ];
    }

    /**
     * Old and new values for the detail view, plus any other property such as the attempted login.
     *
     * @return list<array{field: string, old: string, new: string}>
     */
    private function details(Activity $activity): array
    {
        $properties = $activity->properties?->toArray() ?? [];
        $new = $properties['attributes'] ?? [];
        $old = $properties['old'] ?? [];
        $other = Arr::except($properties, ['attributes', 'old', 'ip_address', 'user_agent']);

        $rows = [];

        foreach (array_keys($new + $old + $other) as $key) {
            $rows[] = [
                'field' => Str::headline((string) $key),
                'old'   => $this->display($old[$key] ?? null),
                'new'   => $this->display($new[$key] ?? $other[$key] ?? null),
            ];
        }

        return $rows;
    }

    private function display(mixed $value): string
    {
        return match (true) {
            $value === null, $value === '' => '—',
            is_bool($value)                => $value ? 'Yes' : 'No',
            is_array($value)               => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
            default                        => (string) $value,
        };
    }

    private function moduleLabel(string $logName): string
    {
        return ActivityLogNameEnum::tryFrom($logName)?->label() ?? Str::headline($logName);
    }

    private function eventLabel(string $event): string
    {
        return Str::headline(Str::lower($event));
    }

    private function browser(?string $userAgent): string
    {
        return match (true) {
            $userAgent === null, $userAgent === ''       => '—',
            Str::contains($userAgent, ['Edg/', 'Edge/']) => 'Edge',
            Str::contains($userAgent, ['OPR/', 'Opera']) => 'Opera',
            Str::contains($userAgent, 'Chrome/')         => 'Chrome',
            Str::contains($userAgent, 'Firefox/')        => 'Firefox',
            Str::contains($userAgent, 'Safari/')         => 'Safari',
            Str::contains($userAgent, 'PostmanRuntime/') => 'Postman',
            Str::contains($userAgent, 'curl/')           => 'cURL',
            default                                      => 'Other',
        };
    }
}
