{{-- One packing line of the job form. $i is the row index; $line is a saved line, old input, or null for a new one. --}}
<tr data-line>
    <td>
        <input type="number" name="packings[{{ $i }}][pack_quantity]"
            class="form-control form-control-sm text-end line-pack-quantity" step="0.001"
            value="{{ data_get($line, 'pack_quantity') }}" placeholder="e.g. 250" aria-label="Pack quantity">
    </td>
    <td>
        <input type="number" name="packings[{{ $i }}][gross_weight]"
            class="form-control form-control-sm text-end line-gross-weight" step="0.001"
            value="{{ data_get($line, 'gross_weight') }}" placeholder="e.g. 1450.500" aria-label="Gross weight">
    </td>
    <td>
        <input type="number" name="packings[{{ $i }}][net_weight]"
            class="form-control form-control-sm text-end line-net-weight" step="0.001"
            value="{{ data_get($line, 'net_weight') }}" placeholder="e.g. 1320.000" aria-label="Net weight">
    </td>
    <td>
        <input type="number" name="packings[{{ $i }}][chargeable_weight]"
            class="form-control form-control-sm text-end line-chargeable-weight" step="0.001" min="0"
            value="{{ data_get($line, 'chargeable_weight') }}" placeholder="e.g. 1520.500" aria-label="Chargeable weight">
    </td>
    <td class="text-end">
        <button type="button" class="btn btn-sm btn-outline-danger job-line-remove" aria-label="Remove packing line">
            <i class="fa fa-times" aria-hidden="true"></i>
        </button>
    </td>
</tr>
