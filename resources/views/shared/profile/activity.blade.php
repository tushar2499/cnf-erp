@extends('layouts.profile')

@section('title', 'My Activity Log')

@push('styles')
<link href="https://cdn.datatables.net/2.0.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">
<style>
.profile-shell { max-width: 1200px; }
</style>
@endpush

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0"><i class="fa fa-clock-rotate-left me-2 text-primary"></i> My Activity Log</h5>
    <a href="{{ route('profile.show') }}" class="btn btn-sm btn-outline-secondary"><i class="fa fa-user-circle me-1"></i> My Profile</a>
</div>

@include('shared.activity-log._report', ['showUsers' => false])
@endsection

@push('scripts')
<script src="https://cdn.datatables.net/2.0.8/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.0.8/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
@include('shared.activity-log._script', [
    'showUsers' => false,
    'ajaxUrl'   => route('profile.activity'),
    'exportUrl' => route('profile.activity.export', '__FORMAT__'),
])
@endpush
