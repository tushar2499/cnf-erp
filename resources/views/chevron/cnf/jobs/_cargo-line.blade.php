{{-- One cargo line of the job form. $i is the row index; $line is a saved line, old input, or null for a new one. --}}
@php($isLcl = data_get($line, 'load_type') === 'lcl')
<tr data-line>
    <td>
        <select name="cargo_lines[{{ $i }}][load_type]" class="form-select form-select-sm cargo-choice line-load-type" aria-label="Load type">
            <option value="container" @selected(! $isLcl)>Container</option>
            <option value="lcl" @selected($isLcl)>LCL</option>
        </select>
        @error("cargo_lines.$i.load_type") <div class="text-danger small">{{ $message }}</div> @enderror
    </td>
    <td>
        <div class="line-container-only {{ $isLcl ? 'd-none' : '' }}">
            <select name="cargo_lines[{{ $i }}][cargo_type_id]" class="form-select form-select-sm cargo-choice" data-lookup="container" data-placeholder="Select container type"
                @disabled($isLcl) aria-label="Container type">
                <option value=""></option>
                @if (auth()->user()?->hasPermission('cnf.cargo-type.create'))
                    <option value="__add_new__">+ Add new…</option>
                @endif
                @foreach ($cargoTypes->get('container', []) as $cargoType)
                    <option value="{{ $cargoType->id }}" @selected((string) data_get($line, 'cargo_type_id') === (string) $cargoType->id)>{{ $cargoType->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="line-lcl-only {{ $isLcl ? '' : 'd-none' }}">
            <select name="cargo_lines[{{ $i }}][cargo_type_id]" class="form-select form-select-sm cargo-choice" data-lookup="lcl" data-placeholder="Select package type"
                @disabled(! $isLcl) aria-label="Package type">
                <option value=""></option>
                @if (auth()->user()?->hasPermission('cnf.cargo-type.create'))
                    <option value="__add_new__">+ Add new…</option>
                @endif
                @foreach ($cargoTypes->get('lcl', []) as $cargoType)
                    <option value="{{ $cargoType->id }}" @selected((string) data_get($line, 'cargo_type_id') === (string) $cargoType->id)>{{ $cargoType->name }}</option>
                @endforeach
            </select>
        </div>
        @error("cargo_lines.$i.cargo_type_id") <div class="text-danger small">{{ $message }}</div> @enderror
    </td>
    <td>
        <input type="number" name="cargo_lines[{{ $i }}][quantity]" class="form-control form-control-sm text-end line-quantity"
            min="1" step="1" value="{{ data_get($line, 'quantity') }}" placeholder="e.g. 1" aria-label="Quantity">
        @error("cargo_lines.$i.quantity") <div class="text-danger small">{{ $message }}</div> @enderror
    </td>
    <td>
        <textarea name="cargo_lines[{{ $i }}][container_no]" rows="1" @disabled($isLcl)
            class="form-control form-control-sm cargo-numbers line-container-only {{ $isLcl ? 'd-none' : '' }}"
            placeholder="e.g. MSCU1234567, TGHU7654321" aria-label="Container number">{{ data_get($line, 'container_no') }}</textarea>
        @error("cargo_lines.$i.container_no") <div class="text-danger small">{{ $message }}</div> @enderror
    </td>
    <td class="text-end">
        <button type="button" class="btn btn-sm btn-outline-danger job-line-remove" aria-label="Remove cargo line">
            <i class="fa fa-times" aria-hidden="true"></i>
        </button>
    </td>
</tr>
