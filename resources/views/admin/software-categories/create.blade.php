@extends('layouts.admin-v3')
@section('title', 'Create Software Category')
@section('content')
<div class="">
    <div class="rounded-xl p-6 mb-6 bg-tr-navy">
        <div class="flex items-center justify-between">
            <div><h1 class="text-2xl font-bold text-white">Create Software Category</h1></div>
            <a href="{{ route('admin.software-categories.index') }}" class="text-tr-danger px-4 py-2 tr-card">Back</a>
        </div>
    </div>
    <div class="border-l-4 border-tr-warning p-4 mb-6 bg-tr-warning-soft"><p class="text-sm text-tr-warning"><strong>Under Development:</strong> Category creation form.</p></div>
    <div class="shadow p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
        <form>
            <div class="grid grid-cols-2 gap-6">
                <div><label class="block text-sm font-medium text-tr-ink mb-2">Category Name</label><input type="text" class="w-full px-4 py-2 border rounded-xl"></div>
                <div><label class="block text-sm font-medium text-tr-ink mb-2">Slug</label><input type="text" class="w-full px-4 py-2 border rounded-xl"></div>
                <div class="col-span-2"><label class="block text-sm font-medium text-tr-ink mb-2">Description</label><textarea rows="3" class="w-full px-4 py-2 border rounded-xl"></textarea></div>
            </div>
            <div class="flex justify-end space-x-3 mt-6">
                <a href="{{ route('admin.software-categories.index') }}" class="px-6 py-2 border rounded-xl">Cancel</a>
                <button type="submit" class="px-6 py-2 text-white rounded-xl bg-tr-danger-fill">Create</button>
            </div>
        </form>
    </div>
</div>
@endsection
