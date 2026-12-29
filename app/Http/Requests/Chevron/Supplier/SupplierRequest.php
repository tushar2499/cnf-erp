<?php

namespace App\Http\Requests\Chevron\Supplier;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Every action of the Suppliers page. The route name gives the permission: store needs cnf.supplier.create. */
class SupplierRequest extends FormRequest
{
    private const ABILITIES = ['index' => 'list', 'store' => 'create', 'update' => 'edit', 'destroy' => 'delete'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('cnf.supplier.'.self::ABILITIES[$this->routeAction()]);
    }

    public function rules(): array
    {
        if (! in_array($this->routeAction(), ['store', 'update'], true)) {
            return [];
        }

        return [
            'name' => [
                'required', 'string', 'max:255',
                Rule::unique('chevron_suppliers', 'name')->ignore($this->route('supplier')),
            ],
            'address'   => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** Two spaces between words would otherwise make a second supplier of the same name. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }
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
