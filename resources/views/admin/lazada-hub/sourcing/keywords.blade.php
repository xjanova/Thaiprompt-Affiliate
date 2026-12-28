@extends('layouts.admin-royal')

@section('own-errors', '1')
@section('title', $pageTitle)

@section('content')
<x-royal.page-header :title="$pageTitle" icon="fa-tags" :back="route('admin.lazada-hub.sourcing.index')" sub="คำค้นประจำหมวดใช้หาของทุกวัน แคมเปญมีช่วงวัน จำนวน และกำไรของตัวเอง" />

<div class="space-y-4 md:space-y-5">
    @if($errors->any())
        <x-royal.alert tone="danger">{{ $errors->first() }}</x-royal.alert>
    @endif

    <div class="grid lg:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="เพิ่มคำค้นประจำหมวด" icon="fa-plus">
            <form method="POST" action="{{ route('admin.lazada-hub.sourcing.keywords.store') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="is_campaign" value="0">
                <div class="grid sm:grid-cols-2 gap-3">
                    <div><label class="tr-label" for="k-word">คำค้น</label><input id="k-word" name="keyword" class="tr-input w-full" maxlength="150" required placeholder="เช่น หูฟังบลูทูธ" value="{{ old('is_campaign') ? '' : old('keyword') }}"></div>
                    <div><label class="tr-label" for="k-cat">หมวดในร้าน</label>
                        <select id="k-cat" name="category_id" class="tr-select w-full" required><option value="">เลือกหมวด</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected(! old('is_campaign') && old('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                </div>
                <button class="tr-btn tr-btn-primary">เพิ่มคำค้น</button>
                <p class="tr-help">ทุกหมวดที่มีคำค้นจะได้ของวันละ {{ $settings['daily_per_category'] }} ชิ้น โดยสลับคำค้นไปเรื่อย ๆ</p>
            </form>
        </x-royal.card>

        <x-royal.card title="สร้างแคมเปญ" icon="fa-bullhorn">
            <form method="POST" action="{{ route('admin.lazada-hub.sourcing.keywords.store') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="is_campaign" value="1">
                @php($o = fn ($k) => old('is_campaign') ? old($k) : null)
                <div class="grid sm:grid-cols-2 gap-3">
                    <div><label class="tr-label" for="c-name">ชื่อแคมเปญ</label><input id="c-name" name="campaign_name" class="tr-input w-full" maxlength="150" placeholder="เช่น ของขวัญปีใหม่" value="{{ $o('campaign_name') }}"></div>
                    <div><label class="tr-label" for="c-word">คำค้น</label><input id="c-word" name="keyword" class="tr-input w-full" maxlength="150" required value="{{ $o('keyword') }}"></div>
                    <div><label class="tr-label" for="c-cat">หมวดในร้าน</label>
                        <select id="c-cat" name="category_id" class="tr-select w-full" required><option value="">เลือกหมวด</option>@foreach($categories as $c)<option value="{{ $c->id }}" @selected($o('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
                    <div><label class="tr-label" for="c-quota">จำนวนต่อวัน</label><input id="c-quota" type="number" min="1" max="200" name="daily_quota" class="tr-input tr-num w-full" required value="{{ $o('daily_quota') ?? 20 }}"></div>
                    <div><label class="tr-label" for="c-start">วันเริ่ม</label><input id="c-start" type="date" name="starts_on" class="tr-input w-full" value="{{ $o('starts_on') }}"></div>
                    <div><label class="tr-label" for="c-end">วันจบ</label><input id="c-end" type="date" name="ends_on" class="tr-input w-full" value="{{ $o('ends_on') }}"></div>
                    <div><label class="tr-label" for="c-markup">กำไรเฉพาะแคมเปญ (%)</label><input id="c-markup" type="number" step="0.01" min="0" max="500" name="markup_percent" class="tr-input tr-num w-full" placeholder="{{ $settings['markup_percent'] }}" value="{{ $o('markup_percent') }}"></div>
                </div>
                <button class="tr-btn tr-btn-primary">สร้างแคมเปญ</button>
                <p class="tr-help">ไม่กรอกวัน = ทำทุกวันจนกว่าจะปิด ไม่กรอกกำไร = ใช้ค่ากลาง</p>
            </form>
        </x-royal.card>
    </div>

    <x-royal.card title="แคมเปญ" icon="fa-bullhorn" flush>
        @if($campaigns->isEmpty())
            <x-royal.empty title="ยังไม่มีแคมเปญ" text="สร้างเมื่ออยากเติมของตามเทศกาลหรือโปรโมชัน" icon="fa-bullhorn" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>แคมเปญ</th><th>หมวด</th><th>ช่วงวัน</th><th>ต่อวัน</th><th>กำไร</th><th>สถานะ</th><th></th></tr></thead>
                <tbody>
                    @foreach($campaigns as $k)
                        <tr>
                            <td><strong>{{ $k->campaign_name ?: $k->keyword }}</strong><div class="tr-hint">ค้น: {{ $k->keyword }}</div></td>
                            <td>{{ $k->category?->name ?? 'หมวดที่ถูกลบ' }}</td>
                            <td>{{ $k->starts_on?->format('d/m/Y') ?? 'เริ่มทันที' }} ถึง {{ $k->ends_on?->format('d/m/Y') ?? 'ไม่กำหนด' }}</td>
                            <td class="tr-num">{{ $k->daily_quota }}</td>
                            <td class="tr-num">{{ $k->markup_percent ?? $settings['markup_percent'] }}%</td>
                            <td><x-royal.status :value="$k->is_active ? 'active' : 'inactive'" /></td>
                            <td><div class="flex gap-2">
                                <form method="POST" action="{{ route('admin.lazada-hub.sourcing.keywords.toggle', $k) }}">@csrf @method('PUT')<button class="tr-btn tr-btn-sm">{{ $k->is_active ? 'ปิด' : 'เปิด' }}</button></form>
                                <form method="POST" action="{{ route('admin.lazada-hub.sourcing.keywords.destroy', $k) }}" data-confirm="ลบแคมเปญนี้? สินค้าที่เข้าร้านแล้วยังขายต่อ" data-confirm-tone="danger">@csrf @method('DELETE')<button class="tr-btn tr-btn-sm tr-btn-ghost !text-tr-danger">ลบ</button></form>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-royal.card>

    <x-royal.card title="คำค้นประจำหมวด" icon="fa-tags">
        @forelse($groups as $name => $words)
            <div class="py-3">
                <strong>{{ $name }}</strong>
                <div class="flex flex-wrap gap-2 mt-2">
                    @foreach($words as $k)
                        <span class="tr-pill {{ $k->is_active ? 'is-success' : '' }}">
                            <form method="POST" action="{{ route('admin.lazada-hub.sourcing.keywords.toggle', $k) }}" class="inline">@csrf @method('PUT')<button title="{{ $k->is_active ? 'กดเพื่อปิด' : 'กดเพื่อเปิด' }}" class="{{ $k->is_active ? '' : 'line-through' }}">{{ $k->keyword }}</button></form>
                            <form method="POST" action="{{ route('admin.lazada-hub.sourcing.keywords.destroy', $k) }}" class="inline" data-confirm="ลบคำค้น {{ $k->keyword }}?" data-confirm-tone="danger">@csrf @method('DELETE')<button class="px-1.5" aria-label="ลบ {{ $k->keyword }}"><i class="fas fa-xmark" aria-hidden="true"></i></button></form>
                        </span>
                    @endforeach
                </div>
            </div>
        @empty
            <x-royal.empty title="ยังไม่มีคำค้น" text="เพิ่มคำค้นด้านบนเพื่อเริ่มหาของ" icon="fa-tags" />
        @endforelse
    </x-royal.card>
</div>
@endsection
