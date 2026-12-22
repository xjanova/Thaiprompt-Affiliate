@extends('layouts.admin-v3')

@section('title', 'จัดการไพ่ทาโร่ต์')

@section('content')
<div class="" x-data="tarotCardManager()">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-6 gap-4">
        <div>
            <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-cards text-tr-gold-ink text-xl"></i>
                </div>
                จัดการไพ่ทาโร่ต์
            </h1>
            <p class="text-tr-muted mt-2">จัดการไพ่ทั้งหมด {{ $cards->total() }} ใบ</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route('admin.tarot.cards.create') }}"
               class="inline-flex items-center px-5 py-3 rounded-xl transition transform bg-tr-primary text-tr-on-primary">
                <i class="fas fa-plus mr-2"></i>
                เพิ่มไพ่ใหม่
            </a>
            <a href="{{ route('admin.tarot.index') }}"
               class="inline-flex items-center px-5 py-3 hover:bg-tr-sunken text-tr-ink rounded-xl transition bg-tr-sunken">
                <i class="fas fa-arrow-left mr-2"></i>
                กลับ
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="border border-tr-success text-tr-success px-6 py-4 rounded-xl mb-6 flex items-center gap-3 bg-tr-success-soft">
            <i class="fas fa-check-circle text-xl"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    {{-- Filter & View Toggle --}}
    <div class="shadow p-4 mb-6 tr-card">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            {{-- Filters --}}
            <div class="flex flex-wrap items-center gap-3">
                {{-- Type Filter --}}
                <select x-model="filterType" @change="applyFilter()"
                        class="rounded-xl border-tr-field text-sm focus:ring-tr-gold-line focus:border-tr-gold-line">
                    <option value="">ทุกประเภท</option>
                    <option value="major_arcana">Major Arcana</option>
                    <option value="minor_arcana">Minor Arcana</option>
                </select>

                {{-- Suit Filter --}}
                <select x-model="filterSuit" @change="applyFilter()"
                        class="rounded-xl border-tr-field text-sm focus:ring-tr-gold-line focus:border-tr-gold-line">
                    <option value="">ทุกชุด</option>
                    <option value="wands">Wands (ไม้เท้า)</option>
                    <option value="cups">Cups (ถ้วย)</option>
                    <option value="swords">Swords (ดาบ)</option>
                    <option value="pentacles">Pentacles (เหรียญ)</option>
                </select>

                {{-- Search --}}
                <div class="relative">
                    <input type="text" x-model="searchQuery" @input.debounce.300ms="applyFilter()"
                           placeholder="ค้นหาไพ่..."
                           class="pl-10 pr-4 py-2 rounded-xl border-tr-field text-sm focus:ring-tr-gold-line focus:border-tr-gold-line w-48">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-tr-muted"></i>
                </div>
            </div>

            {{-- View Toggle --}}
            <div class="flex items-center gap-2 rounded-xl p-1 bg-tr-sunken">
                <button @click="viewMode = 'grid'"
                        :class="viewMode === 'grid' ? 'shadow text-tr-gold-ink bg-tr-surface' : 'text-tr-muted'"
                        class="px-4 py-2 rounded-lg transition font-medium">
                    <i class="fas fa-th-large mr-2"></i>Grid
                </button>
                <button @click="viewMode = 'table'"
                        :class="viewMode === 'table' ? 'shadow text-tr-gold-ink bg-tr-surface' : 'text-tr-muted'"
                        class="px-4 py-2 rounded-lg transition font-medium">
                    <i class="fas fa-list mr-2"></i>Table
                </button>
            </div>
        </div>
    </div>

    {{-- Grid View --}}
    <div x-show="viewMode === 'grid'" x-transition class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
        @foreach($cards as $card)
            <div class="group shadow overflow-hidden transition-all duration-300 cursor-pointer tr-card"
                 @click="window.location.href='{{ route('admin.tarot.cards.edit', $card->id) }}'">
                {{-- Card Image --}}
                <div class="relative aspect-[9/16] overflow-hidden bg-tr-raised">
                    @if($card->image_url)
                        <img src="{{ $card->image_url }}" alt="{{ $card->name_th }}"
                             class="w-full h-full object-contain transition-transform duration-300">
                    @else
                        <div class="w-full h-full flex items-center justify-center text-tr-muted">
                            <i class="fas fa-image text-4xl"></i>
                        </div>
                    @endif

                    {{-- Status Badge --}}
                    <div class="absolute top-2 left-2">
                        @if($card->is_active)
                            <span class="inline-flex items-center px-2 py-1 text-xs font-medium rounded-full text-white shadow bg-tr-success-fill">
                                <i class="fas fa-check mr-1"></i>Active
                            </span>
                        @else
                            <span class="inline-flex items-center px-2 py-1 text-xs font-medium rounded-full text-tr-ink shadow bg-tr-surface">
                                <i class="fas fa-pause mr-1"></i>ปิด
                            </span>
                        @endif
                    </div>

                    {{-- Type Badge --}}
                    <div class="absolute top-2 right-2">
                        @if($card->type == 'major_arcana')
                            <span class="inline-flex items-center px-2 py-1 text-xs font-medium rounded-full text-white shadow bg-tr-navy">
                                Major
                            </span>
                        @else
                            <span class="inline-flex items-center px-2 py-1 text-xs font-medium rounded-full text-white shadow bg-tr-info-fill">
                                {{ ucfirst($card->suit ?? 'Minor') }}
                            </span>
                        @endif
                    </div>

                    {{-- Hover Overlay with Actions --}}
                    <div class="absolute inset-0 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex flex-col justify-end p-3 bg-tr-navy">
                        <div class="flex gap-2" @click.stop>
                            <a href="{{ route('admin.tarot.cards.edit', $card->id) }}"
                               class="flex-1 py-2 hover:bg-tr-primary-hover text-center rounded-lg text-sm font-medium transition bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-edit mr-1"></i>แก้ไข
                            </a>
                            <a href="{{ route('admin.tarot.interpretations.edit', $card->id) }}"
                               class="flex-1 py-2 hover:bg-tr-primary-hover text-center rounded-lg text-sm font-medium transition bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-book mr-1"></i>คำทำนาย
                            </a>
                        </div>
                    </div>
                </div>

                {{-- Card Info --}}
                <div class="p-3">
                    <h3 class="font-semibold text-tr-ink text-sm truncate">{{ $card->name_th }}</h3>
                    <p class="text-xs text-tr-muted truncate">{{ $card->name_en }}</p>
                    @if($card->number !== null)
                        <p class="text-xs text-tr-gold-ink mt-1">
                            #{{ $card->number }}
                        </p>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    {{-- Table View --}}
    <div x-show="viewMode === 'table'" x-transition class="shadow overflow-hidden tr-card">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-tr-line">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">รูป</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">ชื่อ</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">ประเภท</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-tr-muted uppercase tracking-wider">ชุด</th>
                        <th class="px-4 py-3 text-center text-xs font-semibold text-tr-muted uppercase tracking-wider">สถานะ</th>
                        <th class="px-4 py-3 text-center text-xs font-semibold text-tr-muted uppercase tracking-wider">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @foreach($cards as $card)
                        <tr class="hover:bg-tr-sunken transition">
                            <td class="px-4 py-3">
                                <div class="w-9 h-16 rounded-lg overflow-hidden shadow bg-tr-raised">
                                    @if($card->image_url)
                                        <img src="{{ $card->image_url }}" alt="{{ $card->name_th }}" class="w-full h-full object-contain">
                                    @else
                                        <div class="w-full h-full flex items-center justify-center text-tr-muted">
                                            <i class="fas fa-image"></i>
                                        </div>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-medium text-tr-ink">{{ $card->name_th }}</div>
                                <div class="text-sm text-tr-muted">{{ $card->name_en }}</div>
                            </td>
                            <td class="px-4 py-3">
                                @if($card->type == 'major_arcana')
                                    <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full text-tr-gold-ink bg-tr-raised">
                                        Major Arcana
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full text-tr-info bg-tr-info-soft">
                                        Minor Arcana
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sm text-tr-muted">
                                @if($card->suit)
                                    {{ ucfirst($card->suit) }}
                                @else
                                    <span class="text-tr-muted">-</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if($card->is_active)
                                    <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full text-tr-success bg-tr-success-soft">
                                        <i class="fas fa-check-circle mr-1"></i>Active
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 text-xs font-medium rounded-full text-tr-muted bg-tr-sunken">
                                        <i class="fas fa-pause-circle mr-1"></i>ปิด
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-center gap-2">
                                    <a href="{{ route('admin.tarot.cards.edit', $card->id) }}"
                                       class="inline-flex items-center px-3 py-2 hover:bg-tr-primary-hover text-sm rounded-lg transition bg-tr-primary text-tr-on-primary"
                                       title="แก้ไขไพ่">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="{{ route('admin.tarot.interpretations.edit', $card->id) }}"
                                       class="inline-flex items-center px-3 py-2 hover:bg-tr-primary-hover text-sm rounded-lg transition bg-tr-primary text-tr-on-primary"
                                       title="แก้ไขคำทำนาย">
                                        <i class="fas fa-book"></i>
                                    </a>
                                    <form action="{{ route('admin.tarot.cards.destroy', $card->id) }}" method="POST" class="inline"
                                          onsubmit="return confirm('ยืนยันการลบไพ่ {{ $card->name_th }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="inline-flex items-center px-3 py-2 hover:opacity-90 text-white text-sm rounded-lg transition bg-tr-danger-fill"
                                                title="ลบไพ่">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if($cards->hasPages())
            <div class="px-6 py-4 border-t border-tr-border">
                {{ $cards->links('components.royal.pagination') }}
            </div>
        @endif
    </div>

    {{-- Grid View Pagination --}}
    <div x-show="viewMode === 'grid'" class="mt-6">
        {{ $cards->links('components.royal.pagination') }}
    </div>

    {{-- Empty State --}}
    @if($cards->isEmpty())
        <div class="shadow p-12 text-center tr-card">
            <div class="w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-4 bg-tr-raised">
                <i class="fas fa-cards text-tr-gold-ink text-3xl"></i>
            </div>
            <h3 class="text-xl font-semibold text-tr-ink mb-2">ยังไม่มีไพ่</h3>
            <p class="text-tr-muted mb-6">เริ่มต้นเพิ่มไพ่ทาโร่ต์ใบแรกของคุณ</p>
            <a href="{{ route('admin.tarot.cards.create') }}"
               class="inline-flex items-center px-6 py-3 rounded-xl transition bg-tr-primary text-tr-on-primary">
                <i class="fas fa-plus mr-2"></i>
                เพิ่มไพ่ใบแรก
            </a>
        </div>
    @endif
</div>

@push('scripts')
<script>
function tarotCardManager() {
    return {
        viewMode: localStorage.getItem('tarotViewMode') || 'grid',
        filterType: new URLSearchParams(window.location.search).get('type') || '',
        filterSuit: new URLSearchParams(window.location.search).get('suit') || '',
        searchQuery: new URLSearchParams(window.location.search).get('search') || '',

        init() {
            this.$watch('viewMode', (value) => {
                localStorage.setItem('tarotViewMode', value);
            });
        },

        applyFilter() {
            const params = new URLSearchParams();
            if (this.filterType) params.set('type', this.filterType);
            if (this.filterSuit) params.set('suit', this.filterSuit);
            if (this.searchQuery) params.set('search', this.searchQuery);

            const url = window.location.pathname + (params.toString() ? '?' + params.toString() : '');
            window.location.href = url;
        }
    }
}
</script>
@endpush
@endsection
