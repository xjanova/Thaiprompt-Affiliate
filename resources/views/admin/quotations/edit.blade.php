@extends('layouts.admin-v3')
@section('title', 'Edit Quotation')
@section('content')
<div class="">
    <div class="rounded-lg p-6 mb-6 bg-tr-navy">
        <div class="flex items-center justify-between">
            <div><h1 class="text-2xl font-bold text-white">Edit Quotation</h1></div>
            <a href="{{ route('admin.software-quotations.index') }}" class="text-tr-warning px-4 py-2 rounded-lg bg-tr-surface">Back</a>
        </div>
    </div>
    <div class="border-l-4 border-tr-warning p-4 mb-6 bg-tr-warning-soft"><p class="text-sm text-tr-warning"><strong>Under Development:</strong> Edit quotation functionality.</p></div>
    <div class="rounded-lg shadow p-6 bg-tr-surface">
        <form>
            <div class="grid grid-cols-2 gap-6">
                <div><label class="block text-sm font-medium text-tr-ink mb-2">Status</label><select class="w-full px-4 py-2 border rounded-lg"><option>Draft</option><option>Sent</option><option>Accepted</option></select></div>
            </div>
            <div class="flex justify-end space-x-3 mt-6">
                <a href="{{ route('admin.software-quotations.index') }}" class="px-6 py-2 border rounded-lg">Cancel</a>
                <button type="submit" class="px-6 py-2 text-white rounded-lg bg-tr-warning-fill">Update</button>
            </div>
        </form>
    </div>
</div>
@endsection
