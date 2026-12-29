<?php

namespace App\Http\Requests\NasFreights\FreightExportBooking;

use App\Enums\NasFreights\LookupTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class QuickStoreIncotermRequest extends FormRequest
{
    /** The list has no page or permission of its own: whoever may fill the form may add to it. */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->hasPermission('freight.export-booking.create') || $user->hasPermission('freight.export-booking.edit'));
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::upper(Str::squish($this->input('name')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:20',
                Rule::unique('nas_freights_lookups', 'name')->where('type', LookupTypeEnum::EXPORT_INCOTERM->value),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'Incoterm'];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to add Incoterms.');
    }
}
