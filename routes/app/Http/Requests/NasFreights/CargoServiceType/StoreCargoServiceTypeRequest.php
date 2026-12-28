<?php

namespace App\Http\Requests\NasFreights\CargoServiceType;

use App\Http\Requests\NasFreights\Concerns\ChecksQuickAddPermission;
use Illuminate\Foundation\Http\FormRequest;

class StoreCargoServiceTypeRequest extends FormRequest
{
    use ChecksQuickAddPermission;

    /** The list has no page or permission of its own: whoever may fill the form may add to it. */
    public function authorize(): bool
    {
        return $this->mayAdd($this->user(), 'freight.rfq.create');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:20', 'unique:nas_freights_cargo_service_types,name'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create cargo service types.');
    }
}
