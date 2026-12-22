@extends('layouts.admin-v3')
@section('title', 'Quotation Details')
@section('content')
<div class="">
    <div class="rounded-lg p-6 mb-6 bg-tr-navy">
        <div class="flex items-center justify-between">
            <div><h1 class="text-2xl font-bold text-white">Quotation Details</h1></div>
            <div class="flex space-x-3">
                <a href="#" class="text-tr-warning px-4 py-2 rounded-lg bg-tr-surface">Edit</a>
                <a href="{{ route('admin.software-quotations.index') }}" class="text-white px-4 py-2 rounded-lg bg-tr-warning-fill">Back</a>
            </div>
        </div>
    </div>
    <div class="border-l-4 border-tr-warning p-4 mb-6 bg-tr-warning-soft"><p class="text-sm text-tr-warning"><strong>Under Development:</strong> Quotation details view.</p></div>
    <div class="rounded-lg shadow p-6 bg-tr-surface">
        <div class="grid grid-cols-2 gap-4">
            <div><p class="text-sm text-tr-muted">Quote Number</p><p class="font-medium">Q-2024-001</p></div>
            <div><p class="text-sm text-tr-muted">Customer</p><p class="font-medium">Sample Customer</p></div>
            <div><p class="text-sm text-tr-muted">Amount</p><p class="font-medium">฿10,000</p></div>
            <div><p class="text-sm text-tr-muted">Status</p><span class="px-2 py-1 text-tr-success rounded text-sm bg-tr-success-soft">Sent</span></div>
        </div>
    </div>
</div>
@endsection
