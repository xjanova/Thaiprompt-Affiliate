@extends('layouts.admin-v3')

@section('title', 'รูปแบบการเปิดไพ่')

@section('content')
<div class="">
    <h1 class="text-2xl font-bold mb-6">รูปแบบการเปิดไพ่</h1>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach($spreadTypes as $spread)
        <div class="shadow p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <h3 class="text-xl font-bold mb-2">{{ $spread->name_th }}</h3>
            <p class="text-tr-muted mb-3">{{ $spread->description_th }}</p>
            <div class="flex items-center justify-between">
                <span class="text-tr-gold-ink px-3 py-1 rounded-full text-sm bg-tr-raised">
                    {{ $spread->card_count }} ใบ
                </span>
                @if($spread->is_active)
                    <span class="text-tr-success text-sm">● Active</span>
                @else
                    <span class="text-tr-muted text-sm">● Inactive</span>
                @endif
            </div>
        </div>
        @endforeach
    </div>
</div>
@endsection
