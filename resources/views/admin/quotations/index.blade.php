@extends('layouts.admin-v3')
@section('title', 'Quotations')
@section('content')
<div class="">
    <div class="rounded-lg p-6 mb-6 bg-tr-navy">
        <div class="flex items-center justify-between">
            <div><h1 class="text-2xl font-bold text-white">Quotations</h1><p class="text-white/85 mt-1">Manage customer quotations</p></div>
            
        </div>
    </div>
    <div class="border-l-4 border-tr-warning p-4 mb-6 bg-tr-warning-soft"><p class="text-sm text-tr-warning"><strong>Under Development:</strong> Quotation management system.</p></div>
    <div class="rounded-lg shadow bg-tr-surface"><table class="min-w-full divide-y divide-tr-line"><thead class="bg-tr-sunken"><tr><th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Quote #</th><th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Customer</th><th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Amount</th><th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Status</th><th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Actions</th></tr></thead><tbody class="bg-tr-surface"><tr><td colspan="5" class="px-6 py-8 text-center text-tr-muted">No quotations found</td></tr></tbody></table></div>
</div>
@endsection
