@extends('layouts.admin-v3')
@section('title', 'Software Categories')
@section('content')
<div class="">
    <div class="rounded-xl p-6 mb-6 bg-tr-navy">
        <div class="flex items-center justify-between">
            <div><h1 class="text-2xl font-bold text-white">Software Categories</h1><p class="text-white/85 mt-1">Manage software product categories</p></div>
            <a href="{{ route('admin.software-categories.create') }}" class="text-tr-danger px-4 py-2 tr-card">New Category</a>
        </div>
    </div>
    <div class="border-l-4 border-tr-warning p-4 mb-6 bg-tr-warning-soft"><p class="text-sm text-tr-warning"><strong>Under Development:</strong> Software category management system.</p></div>
    <div class="shadow tr-card" border border-white/20 dark:border-white/10><table class="min-w-full divide-y divide-tr-line"><thead class="dark:bg-gray-800/50/50 bg-tr-sunken"><tr><th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Category Name</th><th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Slug</th><th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Products</th><th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Status</th><th class="px-6 py-3 text-left text-xs font-medium text-tr-muted uppercase">Actions</th></tr></thead><tbody class="tr-card"><tr><td colspan="5" class="px-6 py-8 text-center text-tr-muted">No categories found</td></tr></tbody></table></div>
</div>
@endsection
