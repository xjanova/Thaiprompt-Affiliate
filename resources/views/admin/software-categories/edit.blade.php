@extends('layouts.admin-v3')
@section('title', 'Edit Software Category')
@section('content')
<div class="">
    <div class="rounded-xl p-6 mb-6 bg-tr-navy">
        <div class="flex items-center justify-between">
            <div><h1 class="text-2xl font-bold text-white">Edit Software Category</h1></div>
            <a href="{{ route('admin.software-categories.index') }}" class="text-tr-danger px-4 py-2 tr-card">Back</a>
        </div>
    </div>
    <div class="border-l-4 border-tr-warning p-4 mb-6 bg-tr-warning-soft"><p class="text-sm text-tr-warning"><strong>Under Development:</strong> Edit category functionality.</p></div>
    <div class="shadow p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <form>
            <div class="grid grid-cols-2 gap-6">
                <div><label class="block text-sm font-medium text-tr-ink mb-2">Category Name</label><input type="text" value="Sample Category" class="w-full px-4 py-2 border rounded-xl"></div>
                <div><label class="block text-sm font-medium text-tr-ink mb-2">Status</label><select class="w-full px-4 py-2 border rounded-xl"><option>Active</option><option>Inactive</option></select></div>
            </div>
            <div class="flex justify-end space-x-3 mt-6">
                <a href="{{ route('admin.software-categories.index') }}" class="px-6 py-2 border rounded-xl">Cancel</a>
                <button type="submit" class="px-6 py-2 text-white rounded-xl bg-tr-danger-fill">Update</button>
            </div>
        </form>
    </div>
</div>
@endsection
