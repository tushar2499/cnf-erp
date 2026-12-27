<?php

namespace App\Http\Requests\NasFreights\Branch;

use Illuminate\Foundation\Http\FormRequest;

class StoreBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user && $user->hasPermission('freight.branch.create');
    }

    public function rules(): array
    {
        return [
            'name'            => ['required', 'string', 'max:255'],
            'sea_license_no'  => ['nullable', 'string', 'max:50'],
            'air_license_no'  => ['nullable', 'string', 'max:50'],
            'road_license_no' => ['nullable', 'string', 'max:50'],
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to create branches.');
    }
}
