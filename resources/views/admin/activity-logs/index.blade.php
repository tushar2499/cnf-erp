@extends('admin.layouts.app')

@section('title', 'User Activity Report')

@section('content')
<div class="page-header">
    <h4><i class="fa fa-clock-rotate-left me-2 text-success"></i> User Activity Report</h4>
</div>

@include('shared.activity-log._report', ['showUsers' => true])
@endsection

@push('scripts')
@include('shared.activity-log._script', [
    'showUsers' => true,
    'ajaxUrl'   => route('admin.activity-logs.index'),
    'exportUrl' => route('admin.activity-logs.export', '__FORMAT__'),
])
@endpush
