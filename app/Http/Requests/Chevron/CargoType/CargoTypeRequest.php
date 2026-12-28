<?php

namespace App\Http\Requests\Chevron\CargoType;

use App\Models\Chevron\ChevronCargoType;
use App\Models\Chevron\ChevronJobCargoLine;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Every action of the Cargo Types page. The route name gives the permission: store needs cnf.cargo-type.create. */
class CargoTypeRequest extends FormRequest
{
    private const ABILITIES = ['index' => 'list', 'store' => 'create', 'update' => 'edit', 'destroy' => 'delete'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('cnf.cargo-type.'.self::ABILITIES[$this->routeAction()]);
    }

    public function rules(): array
    {
        if (! in_array($this->routeAction(), ['store', 'update'], true)) {
            return [];
        }

        $type = $this->route('type');

        return [
            'load_type' => [
                'required',
                Rule::in(array_keys(ChevronJobCargoLine::LOAD_TYPES)),
                // A job line says Container or LCL itself, so the type it names must stay in that group
                function (string $attribute, mixed $value, Closure $fail) use ($type) {
                    $saved = $type ? ChevronCargoType::find($type) : null;

                    if ($saved && $saved->load_type !== $value && $saved->cargoLines()->exists()) {
                        $fail($saved->name.' is used on a job, so its load type cannot change.');
                    }
                },
            ],
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('chevron_cargo_types', 'name')->where('load_type', (string) $this->input('load_type'))->ignore($type),
            ],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order'  => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active'   => ['sometimes', 'boolean'],
        ];
    }

    private function routeAction(): string
    {
        return Str::afterLast((string) $this->route()?->getName(), '.');
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to do this.');
    }
}
