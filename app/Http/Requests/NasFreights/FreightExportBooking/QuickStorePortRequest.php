<?php

namespace App\Http\Requests\NasFreights\FreightExportBooking;

use App\Enums\NasFreights\LookupTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** A new name for the export POL or POD list. The route's {port} says which list. */
class QuickStorePortRequest extends FormRequest
{
    /** The lists have no page or permission of their own: whoever may fill the form may add to them. */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && ($user->hasPermission('freight.export-booking.create') || $user->hasPermission('freight.export-booking.edit'));
    }

    public function lookupType(): LookupTypeEnum
    {
        return $this->route('port') === 'pol' ? LookupTypeEnum::EXPORT_POL : LookupTypeEnum::EXPORT_POD;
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
                'required', 'string', 'max:100',
                Rule::unique('nas_freights_lookups', 'name')->where('type', $this->lookupType()->value),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => $this->route('port') === 'pol' ? 'port of loading' : 'port of discharge'];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to add ports.');
    }
}
