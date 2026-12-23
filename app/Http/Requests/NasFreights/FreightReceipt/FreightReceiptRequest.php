<?php

namespace App\Http\Requests\NasFreights\FreightReceipt;

use App\Enums\NasFreights\FreightReceiptDirectionEnum;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Permission check of the export and import money receipt screens: the route names the direction, the
 * controller method names the ability.
 */
class FreightReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        $direction = str_contains((string) $this->route()?->getName(), '.export-money-receipts.')
            ? FreightReceiptDirectionEnum::EXPORT
            : FreightReceiptDirectionEnum::IMPORT;

        $ability = match ($this->route()?->getActionMethod()) {
            'create', 'store' => 'create',
            'edit', 'update'  => 'edit',
            'destroy'         => 'delete',
            'show'            => 'view',
            'printView'       => 'print',
            default           => 'list',
        };

        return (bool) $this->user()?->hasPermission($direction->permission($ability));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to do this with money receipts.');
    }
}
