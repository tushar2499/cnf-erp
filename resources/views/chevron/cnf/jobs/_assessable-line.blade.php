{{-- One assessable value of the job form. $i is the row index; $line is a saved line, old input, or null for a new one. --}}
<div class="input-group input-group-sm mb-1" data-line>
    <input type="number" name="assessable_values[{{ $i }}][assessable_value]"
        class="form-control form-control-sm text-end line-assessable-value" step="0.01" min="0"
        value="{{ data_get($line, 'assessable_value') }}" placeholder="e.g. 86295.57" aria-label="Assessable value">
    <button type="button" class="btn btn-outline-danger job-line-remove" aria-label="Remove assessable value">
        <i class="fa fa-times" aria-hidden="true"></i>
    </button>
</div>
