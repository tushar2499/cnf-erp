{{--
    How one side of an entry is laid out wherever the books show it: Dr or Cr, the chart head, ">>", then the ledger on
    its own line. Used by the ledger and cash book reports and by the statement upload screens.
--}}
@push('styles')
<style>
.side-cell .side-head { font-weight: 600; }
.side-cell .side-arrow { color: #6c757d; font-weight: 700; line-height: 1.2; }
.side-cell .side-ledger { overflow-wrap: anywhere; }
.side-cell .side-entry + .side-entry { border-top: 1px solid #dee2e6; margin-top: .25rem; padding-top: .25rem; }
.side-cell .side-mark { display: inline-block; min-width: 1.7rem; margin-right: .35rem; padding: 0 .25rem; border: 1px solid #6c757d; border-radius: .2rem; color: #343a40; font-size: .7rem; font-weight: 700; line-height: 1.35; text-align: center; }
.report-table td.side-cell { min-width: 16rem; max-width: 26rem; }
</style>
@endpush
