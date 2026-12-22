@extends('layouts.admin-v4')
@section('own-errors', '1')

@section('title', 'คลิปเสียงทั้งหมด')

@php
    $input = 'w-full rounded-lg border-tr-border text-sm';
    $purposeNames = [
        'chat' => 'ข้อความห้องแชท', 'sample' => 'ฟังเทียบเสียง', 'library' => 'คลังบทพูด',
        'greeting' => 'ทักลูกค้าคุ้นเคย', 'narration' => 'เล่าคำทำนาย',
    ];
    $statusBadge = [
        'completed' => ['สำเร็จ', 'text-tr-success bg-tr-success-soft'],
        'pending' => ['กำลังสร้าง', 'text-tr-warning bg-tr-warning-soft'],
        'failed' => ['ล้มเหลว', 'text-tr-danger bg-tr-danger-soft'],
    ];
@endphp

@section('content')
<div x-data="{ selected: [] }">
    <x-royal.page-header title="คลิปเสียงทั้งหมด" icon="fa-headphones" sub="ไฟล์เสียงที่สร้างไว้แล้วทั้งหมด"></x-royal.page-header>
    <p class="text-sm text-tr-muted mb-4" style="max-width:110ch;">
        ทุกไฟล์ที่สร้างจาก ElevenLabs — ข้อความในห้องแชท เสียงตัวอย่าง และคลังบทพูด · ไฟล์ที่ถูกเล่นซ้ำ (ครั้งที่เล่นจากแคช) = ประหยัดเครดิต
    </p>


    @include('admin.fortune.character-voices._tabs')
    @include('admin.fortune.character-voices._flash')

    {{-- ═══ ตัวกรอง ═══ --}}
    <form method="GET" action="{{ route('admin.fortune.character-voices.clips.index') }}" class="tr-card p-4 mb-4 grid grid-cols-2 md:grid-cols-6 gap-3 items-end">
        <div>
            <label class="block text-xs text-tr-muted mb-1">ตัวละคร</label>
            <select name="persona" class="{{ $input }}">
                <option value="">ทั้งหมด</option>
                @foreach($catalog as $key => $c)
                    <option value="{{ $key }}" @selected(($filters['persona'] ?? '') === $key)>{{ $c['label'] }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs text-tr-muted mb-1">ใช้ทำอะไร</label>
            <select name="purpose" class="{{ $input }}">
                <option value="">ทั้งหมด</option>
                @foreach($purposes as $p)
                    <option value="{{ $p }}" @selected(($filters['purpose'] ?? '') === $p)>{{ $purposeNames[$p] ?? $p }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs text-tr-muted mb-1">สถานะ</label>
            <select name="status" class="{{ $input }}">
                <option value="">ทั้งหมด</option>
                @foreach($statusBadge as $key => [$name])
                    <option value="{{ $key }}" @selected(($filters['status'] ?? '') === $key)>{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs text-tr-muted mb-1">โมเดล</label>
            <select name="model" class="{{ $input }}">
                <option value="">ทั้งหมด</option>
                @foreach($modelsUsed as $m)
                    <option value="{{ $m }}" @selected(($filters['model'] ?? '') === $m)>{{ $m }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-span-2 md:col-span-1">
            <label class="block text-xs text-tr-muted mb-1">ค้นข้อความ</label>
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="{{ $input }}">
        </div>
        <div class="col-span-2 md:col-span-1 flex gap-2">
            <button type="submit" class="tr-btn flex-1 justify-center"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> กรอง</button>
            <a href="{{ route('admin.fortune.character-voices.clips.index') }}" class="tr-btn justify-center">ล้าง</a>
        </div>
    </form>

    <div class="flex flex-wrap items-center justify-between gap-3 mb-3">
        <p class="text-sm text-tr-muted">
            {{ number_format($stats->n ?? 0) }} ไฟล์ · สร้างไป {{ number_format($stats->chars ?? 0) }} ตัวอักษร · เล่นซ้ำจากแคช {{ number_format($stats->hits ?? 0) }} ครั้ง
        </p>
        <form method="POST" action="{{ route('admin.fortune.character-voices.clips.destroy') }}"
              @submit="if (!selected.length) $event.preventDefault()"
              :data-confirm="'ลบคลิปเสียง ' + selected.length + ' ไฟล์? ลบแล้วกู้คืนไม่ได้ (ข้อความเดิมจะสร้างใหม่และเสียเครดิตเมื่อมีคนขอ)'" data-confirm-tone="danger" data-confirm-ok="ลบคลิป">
            @csrf
            @method('DELETE')
            <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <button type="submit" class="tr-btn text-tr-danger" :disabled="!selected.length"><i class="fas fa-trash" aria-hidden="true"></i> ลบที่เลือก (<span x-text="selected.length"></span>)</button>
        </form>
    </div>

    {{-- ═══ ตาราง ═══ --}}
    <div class="tr-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="tr-table">
                <thead class="text-xs text-tr-muted bg-tr-sunken">
                    <tr>
                        <th class="px-3 py-2 text-left">
                            <input type="checkbox" class="rounded text-tr-gold-ink" aria-label="เลือกทั้งหน้า"
                                   @change="selected = $event.target.checked ? {{ \Illuminate\Support\Js::from($clips->pluck('id')) }} : []">
                        </th>
                        <th class="px-3 py-2 text-left font-medium">ตัวละคร / ใช้ทำอะไร</th>
                        <th class="px-3 py-2 text-left font-medium min-w-[12rem]">ข้อความ</th>
                        <th class="px-3 py-2 text-left font-medium">เสียง / โมเดล</th>
                        <th class="px-3 py-2 text-right font-medium">ตัวอักษร</th>
                        <th class="px-3 py-2 text-right font-medium">เล่นซ้ำ</th>
                        <th class="px-3 py-2 text-left font-medium min-w-[12rem]">ไฟล์</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($clips as $clip)
                        @php [$statusName, $statusClass] = $statusBadge[$clip->status] ?? [$clip->status, 'text-tr-ink bg-tr-sunken']; @endphp
                        <tr class="align-top hover:bg-tr-sunken">
                            <td data-label="เลือก" class="px-3 py-3"><input type="checkbox" class="rounded text-tr-gold-ink" value="{{ $clip->id }}" x-model.number="selected" aria-label="เลือกคลิป {{ $clip->id }}"></td>
                            <td data-label="ตัวละคร / ใช้ทำอะไร" class="px-3 py-3 whitespace-nowrap">
                                <div class="text-tr-ink">{{ $catalog[$clip->persona]['label'] ?? $clip->persona }}</div>
                                <div class="text-xs text-tr-muted">{{ $purposeNames[$clip->purpose] ?? $clip->purpose }}</div>
                                @foreach($linesByClip[$clip->id] ?? [] as $line)
                                    <code class="text-[11px] text-tr-gold-ink">{{ $line->line_key }}</code>
                                @endforeach
                            </td>
                            <td data-label="ข้อความ" class="max-md:!block max-md:!text-left px-3 py-3 text-tr-ink">
                                <div class="line-clamp-3">{{ $clip->text }}</div>
                                <div class="text-[11px] text-tr-muted mt-0.5">#{{ $clip->id }} · {{ $clip->created_at?->format('d/m/Y H:i') }}</div>
                            </td>
                            <td data-label="เสียง / โมเดล" class="px-3 py-3 whitespace-nowrap text-xs text-tr-muted">
                                <div>{{ $voiceNames[$clip->voice_id] ?? $clip->voice_id }}</div>
                                <div><code>{{ $clip->model }}</code></div>
                            </td>
                            <td data-label="ตัวอักษร" class="px-3 py-3 text-right font-mono text-tr-ink">{{ number_format($clip->chars) }}</td>
                            <td data-label="เล่นซ้ำ" class="px-3 py-3 text-right font-mono text-tr-ink">{{ number_format($clip->hits) }}</td>
                            <td data-label="ไฟล์" class="max-md:!block max-md:!text-left px-3 py-3">
                                <span class="inline-block mb-1 px-1.5 py-0.5 rounded text-[11px] {{ $statusClass }}">{{ $statusName }}</span>
                                @if($clip->isCompleted())
                                    <audio controls preload="none" class="w-full h-9" src="{{ $clip->audio_url }}"></audio>
                                @elseif($clip->status === 'failed')
                                    <div class="text-xs text-tr-danger">{{ \Illuminate\Support\Str::limit($clip->error, 120) }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-3 py-12 text-center text-tr-muted">ไม่มีคลิปเสียงตามตัวกรองนี้</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-4">{{ $clips->links('components.royal.pagination') }}</div>
</div>
@endsection
