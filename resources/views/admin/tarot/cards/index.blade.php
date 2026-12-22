@extends('layouts.admin-royal')

@section('title', 'จัดการไพ่ทาโร่ต์')

@section('content')
<div x-data="{ viewMode: localStorage.getItem('tarotViewMode') || 'grid' }" x-init="$watch('viewMode', v => localStorage.setItem('tarotViewMode', v))">
    <x-royal.page-header title="ไพ่ทาโรต์ทั้งสำรับ" icon="fa-clone" :sub="'ไพ่ '.number_format($cards->total()).' ใบ'">
        <a href="{{ route('admin.tarot.cards.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มไพ่ใหม่</a>
    </x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @include('admin.tarot._tabs')

    <section class="tr-card">
    <x-royal.toolbar :action="route('admin.tarot.cards.index')" search="search" placeholder="ค้นหาชื่อไพ่ไทยหรืออังกฤษ">
        <select name="type" class="tr-select" aria-label="ประเภท" onchange="this.form.submit()">
            <option value="">ทุกประเภท</option>
            <option value="major_arcana" @selected(request('type') === 'major_arcana')>Major Arcana</option>
            <option value="minor_arcana" @selected(request('type') === 'minor_arcana')>Minor Arcana</option>
        </select>
        <select name="suit" class="tr-select" aria-label="ชุด" onchange="this.form.submit()">
            <option value="">ทุกชุด</option>
            @foreach(['wands' => 'Wands (ไม้เท้า)', 'cups' => 'Cups (ถ้วย)', 'swords' => 'Swords (ดาบ)', 'pentacles' => 'Pentacles (เหรียญ)'] as $v => $label)
                <option value="{{ $v }}" @selected(request('suit') === $v)>{{ $label }}</option>
            @endforeach
        </select>
        <x-slot:actions>
            <span class="flex gap-2" role="group" aria-label="รูปแบบการแสดง">
                <button type="button" @click="viewMode = 'grid'" class="tr-btn tr-btn-sm" :class="{ 'tr-btn-primary': viewMode === 'grid' }" :aria-pressed="viewMode === 'grid'"><i class="fas fa-table-cells-large" aria-hidden="true"></i> การ์ด</button>
                <button type="button" @click="viewMode = 'table'" class="tr-btn tr-btn-sm" :class="{ 'tr-btn-primary': viewMode === 'table' }" :aria-pressed="viewMode === 'table'"><i class="fas fa-list" aria-hidden="true"></i> ตาราง</button>
            </span>
        </x-slot:actions>
    </x-royal.toolbar>

    @if($cards->isEmpty())
            <x-royal.empty title="ไม่พบไพ่" text="ลองเปลี่ยนตัวกรอง หรือเพิ่มไพ่ใบใหม่" icon="fa-clone">
                <a href="{{ route('admin.tarot.cards.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มไพ่</a>
            </x-royal.empty>
    @else
        <div x-show="viewMode === 'grid'" class="p-4 grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 2xl:grid-cols-8 gap-3">
            @foreach($cards as $card)
                <div class="tr-card overflow-hidden flex flex-col">
                    <a href="{{ route('admin.tarot.cards.edit', $card->id) }}" class="block aspect-[9/16] bg-tr-raised" aria-label="แก้ไข {{ $card->name_th }}">
                        @if($card->image_url)
                            <img src="{{ $card->image_url }}" alt="" loading="lazy" class="w-full h-full object-contain">
                        @else
                            <span class="w-full h-full flex items-center justify-center text-tr-muted"><i class="fas fa-image text-4xl" aria-hidden="true"></i></span>
                        @endif
                    </a>
                    <div class="p-3 flex-1 flex flex-col gap-2">
                        <div class="min-w-0">
                            <h2 class="font-semibold text-tr-ink text-sm truncate">{{ $card->name_th }}</h2>
                            <p class="tr-hint truncate">{{ $card->name_en }}@if($card->number !== null) · #{{ $card->number }}@endif</p>
                        </div>
                        <div class="flex flex-wrap gap-1">
                            <x-royal.status :value="$card->is_active ? 'active' : 'inactive'" />
                            <span class="tr-pill">{{ $card->type == 'major_arcana' ? 'Major' : ucfirst($card->suit ?? 'Minor') }}</span>
                        </div>
                        <div class="grid grid-cols-2 gap-1 mt-auto">
                            <a href="{{ route('admin.tarot.cards.edit', $card->id) }}" class="tr-btn tr-btn-sm" aria-label="แก้ไขไพ่" title="แก้ไขไพ่"><i class="fas fa-pen" aria-hidden="true"></i></a>
                            <a href="{{ route('admin.tarot.interpretations.edit', $card->id) }}" class="tr-btn tr-btn-sm" aria-label="แก้ไขคำทำนาย" title="แก้ไขคำทำนาย"><i class="fas fa-book-open" aria-hidden="true"></i></a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div x-show="viewMode === 'table'" x-cloak>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>รูป</th><th>ชื่อ</th><th>ประเภท</th><th>ชุด</th><th>สถานะ</th><th class="act">จัดการ</th></tr>
                    </thead>
                    <tbody>
                        @foreach($cards as $card)
                            <tr>
                                <td data-label="รูป">
                                    @if($card->image_url)
                                        <img src="{{ $card->image_url }}" alt="" loading="lazy" class="w-9 h-16 object-contain rounded">
                                    @else
                                        <i class="fas fa-image text-tr-muted" aria-hidden="true"></i>
                                    @endif
                                </td>
                                <td data-label="ชื่อ"><span class="font-medium text-tr-ink">{{ $card->name_th }}</span><span class="sub">{{ $card->name_en }}</span></td>
                                <td data-label="ประเภท">{{ $card->type == 'major_arcana' ? 'Major Arcana' : 'Minor Arcana' }}</td>
                                <td data-label="ชุด">{{ $card->suit ? ucfirst($card->suit) : '-' }}</td>
                                <td data-label="สถานะ"><x-royal.status :value="$card->is_active ? 'active' : 'inactive'" /></td>
                                <td data-label="จัดการ" class="act">
                                    <a href="{{ route('admin.tarot.cards.edit', $card->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                    <a href="{{ route('admin.tarot.interpretations.edit', $card->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-book-open" aria-hidden="true"></i> คำทำนาย</a>
                                    <form action="{{ route('admin.tarot.cards.destroy', $card->id) }}" method="POST" class="inline"
                                          data-confirm="ลบไพ่ {{ $card->name_th }}? คำทำนายของไพ่นี้และไพ่ในประวัติการดูดวงจะถูกลบไปด้วย กู้คืนไม่ได้" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

    @endif
    </section>

    @if($cards->hasPages())
        {{ $cards->links('components.royal.pagination') }}
    @endif
</div>
</div>
@endsection
