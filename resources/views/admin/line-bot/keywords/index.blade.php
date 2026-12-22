@extends('layouts.admin-v3')

@section('title', 'จัดการ Hybrid Bot Keywords')

@section('content')
<div class="container-fluid">
    {{-- Header Section พร้อม animated background pattern --}}
    <div class="relative mb-8 overflow-hidden rounded-xl p-8 bg-tr-navy">
        {{-- Animated Background Pattern --}}
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGRlZnM+PHBhdHRlcm4gaWQ9ImdyaWQiIHdpZHRoPSI2MCIgaGVpZ2h0PSI2MCIgcGF0dGVyblVuaXRzPSJ1c2VyU3BhY2VPblVzZSI+PHBhdGggZD0iTSAxMCAwIEwgMCAwIDAgMTAiIGZpbGw9Im5vbmUiIHN0cm9rZT0id2hpdGUiIHN0cm9rZS1vcGFjaXR5PSIwLjA1IiBzdHJva2Utd2lkdGg9IjEiLz48L3BhdHRlcm4+PC9kZWZzPjxyZWN0IHdpZHRoPSIxMDAlIiBoZWlnaHQ9IjEwMCUiIGZpbGw9InVybCgjZ3JpZCkiLz48L3N2Zz4=')] opacity-40"></div>

        {{-- Floating Particles Effect --}}
        <div class="absolute inset-0">
            <div class="absolute top-10 left-10 w-2 h-2 rounded-full bg-white/15"></div>
            <div class="absolute top-20 right-20 w-3 h-3 rounded-full animate-pulse bg-tr-raised"></div>
            <div class="absolute bottom-10 left-1/3 w-2 h-2 rounded-full bg-tr-raised"></div>
        </div>

        <div class="relative flex items-center justify-between">
            <div class="flex-1">
                <div class="flex items-center gap-4 mb-3">
                    <div class="w-16 h-16 rounded-xl flex items-center justify-center border border-tr-border bg-tr-raised">
                        <i class="fas fa-key text-tr-ink text-3xl drop-shadow-lg"></i>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-2 drop-shadow-lg tracking-tight">🔑 Hybrid Bot Keywords</h1>
                        <p class="text-white/85 text-lg font-medium">จัดการ keywords สำหรับระบบตอบอัตโนมัติ</p>
                        <div class="flex items-center gap-4 mt-2">
                            <span class="text-xs px-3 py-1 rounded-full text-tr-ink font-semibold tr-card">
                                Auto-Response • Smart Matching
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <a href="{{ route('admin.line-bot.keywords.create') }}"
               class="px-8 py-3 text-tr-gold-ink rounded-xl transition-all duration-300 transform font-bold flex items-center gap-2 bg-tr-raised">
                <i class="fas fa-plus-circle"></i>
                <span>สร้าง Keyword ใหม่</span>
            </a>
        </div>
    </div>

    {{-- Alert Messages พร้อม animation --}}
    @if(session('success'))
        <div class="mb-6 border-2 border-tr-success p-6 animate-fade-in tr-card">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-full flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-check-circle text-tr-gold-ink text-xl"></i>
                </div>
                <div class="flex-1">
                    <h4 class="font-bold text-tr-success mb-1">สำเร็จ!</h4>
                    <p class="text-tr-success text-sm">{{ session('success') }}</p>
                </div>
            </div>
        </div>
    @endif

    {{-- Statistics Cards พร้อม 3D effects และ hover animations --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        {{-- Total Keywords --}}
        <div class="group p-6 transition-all duration-300 tr-card">
            <div class="flex items-center justify-between">
                <div class="flex-1">
                    <p class="text-sm font-semibold text-tr-muted mb-2 uppercase tracking-wider">Keywords ทั้งหมด</p>
                    <h3 class="text-4xl font-bold text-tr-ink">{{ $stats['total_keywords'] }}</h3>
                    <p class="text-xs text-tr-muted mt-1">รายการทั้งหมด</p>
                </div>
                <div class="w-16 h-16 rounded-xl flex items-center justify-center transition-transform duration-300 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-key text-tr-gold-ink text-2xl"></i>
                </div>
            </div>
        </div>

        {{-- Active Keywords --}}
        <div class="group p-6 transition-all duration-300 tr-card">
            <div class="flex items-center justify-between">
                <div class="flex-1">
                    <p class="text-sm font-semibold text-tr-muted mb-2 uppercase tracking-wider">Keywords ใช้งาน</p>
                    <h3 class="text-4xl font-bold text-tr-ink">{{ $stats['active_keywords'] }}</h3>
                    <p class="text-xs text-tr-muted mt-1">กำลังทำงาน</p>
                </div>
                <div class="w-16 h-16 rounded-xl flex items-center justify-center transition-transform duration-300 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-check-circle text-tr-gold-ink text-2xl"></i>
                </div>
            </div>
        </div>

        {{-- Inactive Keywords --}}
        <div class="group p-6 transition-all duration-300 tr-card">
            <div class="flex items-center justify-between">
                <div class="flex-1">
                    <p class="text-sm font-semibold text-tr-muted mb-2 uppercase tracking-wider">Keywords ปิดใช้งาน</p>
                    <h3 class="text-4xl font-bold text-tr-ink">{{ $stats['inactive_keywords'] }}</h3>
                    <p class="text-xs text-tr-muted mt-1">ไม่ใช้งาน</p>
                </div>
                <div class="w-16 h-16 rounded-xl flex items-center justify-center transition-transform duration-300 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-ban text-tr-gold-ink text-2xl"></i>
                </div>
            </div>
        </div>

        {{-- Categories --}}
        <div class="group p-6 transition-all duration-300 tr-card">
            <div class="flex items-center justify-between">
                <div class="flex-1">
                    <p class="text-sm font-semibold text-tr-muted mb-2 uppercase tracking-wider">หมวดหมู่</p>
                    <h3 class="text-4xl font-bold text-tr-ink">{{ $stats['by_category']->count() }}</h3>
                    <p class="text-xs text-tr-muted mt-1">จัดหมวดหมู่</p>
                </div>
                <div class="w-16 h-16 rounded-xl flex items-center justify-center transition-transform duration-300 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-th text-tr-gold-ink text-2xl"></i>
                </div>
            </div>
        </div>
    </div>

    {{-- Search and Filter พร้อม glassmorphism --}}
    <div class="p-6 mb-8 tr-card">
        <div class="flex items-center gap-3 mb-4">
            <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-search text-tr-gold-ink"></i>
            </div>
            <h3 class="text-lg font-bold text-tr-ink">ค้นหาและกรองข้อมูล</h3>
        </div>
        <form method="GET" class="flex gap-4 flex-wrap">
            <div class="flex-1 min-w-[200px]">
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 flex items-center pl-4 pointer-events-none">
                        <i class="fas fa-search text-tr-muted"></i>
                    </div>
                    <input type="text" name="search" placeholder="ค้นหา Keyword..."
                        value="{{ request('search') }}"
                        class="w-full pl-12 pr-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all duration-300 tr-card">
                </div>
            </div>
            <select name="category" class="px-4 py-3 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all duration-300 tr-card">
                <option value="">📂 ทั้งหมด</option>
                <option value="faq" @selected(request('category') === 'faq')>❓ FAQ</option>
                <option value="support" @selected(request('category') === 'support')>🎯 Support</option>
                <option value="product" @selected(request('category') === 'product')>🛍️ Product</option>
                <option value="custom" @selected(request('category') === 'custom')>⚙️ Custom</option>
            </select>
            <button type="submit" class="px-8 py-3 rounded-xl transition-all duration-300 transform font-bold bg-tr-primary text-tr-on-primary">
                <i class="fas fa-search mr-2"></i>ค้นหา
            </button>
            @if(request('search') || request('category'))
                <a href="{{ route('admin.line-bot.keywords.index') }}" class="px-6 py-3 border-2 text-tr-ink transition-all duration-300 font-semibold tr-card">
                    <i class="fas fa-times mr-2"></i>ล้างตัวกรอง
                </a>
            @endif
        </form>
    </div>

    {{-- Keywords Table --}}
    <div class="overflow-hidden tr-card">
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="border-b border-tr-border bg-tr-raised">
                    <tr>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">Keyword</th>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">Triggers</th>
                        <th class="px-6 py-4 text-left text-sm font-semibold text-tr-ink">หมวดหมู่</th>
                        <th class="px-6 py-4 text-center text-sm font-semibold text-tr-ink">Priority</th>
                        <th class="px-6 py-4 text-center text-sm font-semibold text-tr-ink">สถานะ</th>
                        <th class="px-6 py-4 text-right text-sm font-semibold text-tr-ink">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($keywords as $keyword)
                        <tr class="hover:bg-tr-sunken transition">
                            {{-- Keyword Name --}}
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-tr-raised">
                                        <i class="fas fa-key text-tr-gold-ink"></i>
                                    </div>
                                    <div>
                                        <p class="font-semibold text-tr-ink">{{ $keyword->keyword }}</p>
                                        @if($keyword->description)
                                            <p class="text-xs text-tr-muted">{{ Str::limit($keyword->description, 50) }}</p>
                                        @endif
                                    </div>
                                </div>
                            </td>

                            {{-- Trigger Words --}}
                            <td class="px-6 py-4">
                                <div class="flex flex-wrap gap-2">
                                    @foreach(array_slice($keyword->trigger_words ?? [], 0, 3) as $trigger)
                                        <span class="px-3 py-1 text-tr-info rounded-full text-xs font-medium bg-tr-info-soft">
                                            {{ $trigger }}
                                        </span>
                                    @endforeach
                                    @if(count($keyword->trigger_words ?? []) > 3)
                                        <span class="px-3 py-1 text-tr-ink rounded-full text-xs font-medium bg-tr-sunken">
                                            +{{ count($keyword->trigger_words) - 3 }}
                                        </span>
                                    @endif
                                </div>
                            </td>

                            {{-- Category --}}
                            <td class="px-6 py-4">
                                <span class="px-3 py-1 rounded-full text-xs font-semibold @if($keyword->category === 'faq') text-tr-info bg-tr-info-soft @elseif($keyword->category === 'support') text-tr-warning bg-tr-warning-soft @elseif($keyword->category === 'product') text-tr-success bg-tr-success-soft @else text-tr-ink bg-tr-sunken @endif">
                                    {{ ucfirst($keyword->category) }}
                                </span>
                            </td>

                            {{-- Priority --}}
                            <td class="px-6 py-4 text-center">
                                <div class="flex items-center justify-center gap-2">
                                    <i class="fas fa-arrow-up text-tr-muted"></i>
                                    <span class="font-bold text-tr-ink">{{ $keyword->priority }}</span>
                                </div>
                            </td>

                            {{-- Status --}}
                            <td class="px-6 py-4 text-center">
                                @if($keyword->is_active)
                                    <span class="px-3 py-1 rounded-full text-xs font-semibold text-tr-success bg-tr-success-soft">
                                        <i class="fas fa-check-circle mr-1"></i>ใช้งาน
                                    </span>
                                @else
                                    <span class="px-3 py-1 rounded-full text-xs font-semibold text-tr-danger bg-tr-danger-soft">
                                        <i class="fas fa-ban mr-1"></i>ปิด
                                    </span>
                                @endif
                            </td>

                            {{-- Actions --}}
                            <td class="px-6 py-4">
                                <div class="flex justify-end gap-2">
                                    <a href="{{ route('admin.line-bot.keywords.edit', $keyword) }}"
                                       class="px-4 py-2 text-tr-info rounded-lg hover:bg-tr-info-soft transition text-sm font-semibold bg-tr-info-soft">
                                        <i class="fas fa-edit mr-1"></i>แก้ไข
                                    </a>
                                    <form method="POST" action="{{ route('admin.line-bot.keywords.destroy', $keyword) }}" class="inline"
                                          onsubmit="return confirm('ยืนยันการลบ Keyword นี้?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-4 py-2 text-tr-danger rounded-lg hover:bg-tr-danger-soft transition text-sm font-semibold bg-tr-danger-soft">
                                            <i class="fas fa-trash mr-1"></i>ลบ
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center">
                                <div class="w-24 h-24 rounded-full flex items-center justify-center mx-auto mb-6 bg-tr-raised">
                                    <i class="fas fa-key text-tr-gold-ink text-4xl"></i>
                                </div>
                                <h3 class="text-2xl font-bold text-tr-ink mb-2">ไม่มี Keywords</h3>
                                <p class="text-tr-muted mb-6">เริ่มสร้าง Keyword แรกของคุณตอนนี้</p>
                                <a href="{{ route('admin.line-bot.keywords.create') }}"
                                   class="inline-block px-6 py-3 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                                    <i class="fas fa-plus mr-2"></i>สร้าง Keyword ใหม่
                                </a>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Pagination --}}
    <div class="mt-8">
        {{ $keywords->links('components.royal.pagination') }}
    </div>

    {{-- Test Keyword Section พร้อม Interactive UI --}}
    <div class="mt-8 p-8 tr-card">
        <div class="flex items-center gap-4 mb-6">
            <div class="w-14 h-14 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-flask text-tr-gold-ink text-2xl"></i>
            </div>
            <div>
                <h2 class="text-2xl font-bold text-tr-ink">🧪 ทดสอบ Keyword</h2>
                <p class="text-tr-muted text-sm mt-1">พิมพ์ข้อความเพื่อทดสอบว่า Keyword ไหนจะตรงกับข้อความนี้</p>
            </div>
        </div>

        <div class="space-y-6">
            <div class="relative">
                <div class="absolute top-3 left-3 text-tr-muted">
                    <i class="fas fa-comment-alt"></i>
                </div>
                <textarea id="testMessage" placeholder="พิมพ์ข้อความทดสอบ... เช่น 'คืนเงินได้ไหม?' หรือ 'shipping ขนาดไหน' 💬"
                          class="w-full pl-12 pr-4 py-4 border-2 border-tr-field text-tr-ink focus:ring-4 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all duration-300 font-medium tr-card"
                          rows="4"></textarea>
            </div>

            <button onclick="testKeyword()" class="w-full sm:w-auto px-8 py-4 rounded-xl transition-all duration-300 transform font-bold text-lg bg-tr-primary text-tr-on-primary">
                <i class="fas fa-play mr-2"></i>เริ่มทดสอบ
            </button>

            <div id="testResult" class="hidden mt-6 p-6 border-2 tr-card">
                <div id="testContent"></div>
            </div>
        </div>
    </div>
</div>

<script>
function testKeyword() {
    const message = document.getElementById('testMessage').value;

    if (!message.trim()) {
        alert('กรุณาพิมพ์ข้อความทดสอบ');
        return;
    }

    const resultDiv = document.getElementById('testResult');
    const contentDiv = document.getElementById('testContent');

    // Show loading
    resultDiv.classList.remove('hidden');
    contentDiv.innerHTML = '<p class="text-tr-muted"><i class="fas fa-spinner fa-spin mr-2"></i>กำลังทดสอบ...</p>';

    fetch('{{ route("admin.line-bot.keywords.test") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({ message: message })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            if (data.matched) {
                contentDiv.innerHTML = `
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-lg flex items-center justify-center flex-shrink-0 bg-tr-success-soft">
                            <i class="fas fa-check-circle text-tr-success text-xl"></i>
                        </div>
                        <div class="flex-1">
                            <h3 class="font-bold text-lg text-tr-success mb-3">พบ Keyword ✓</h3>
                            <div class="space-y-2 text-sm">
                                <div><strong class="text-tr-ink">Keyword:</strong> <span class="text-tr-muted">${data.keyword}</span></div>
                                <div><strong class="text-tr-ink">หมวดหมู่:</strong> <span class="text-tr-muted">${data.category}</span></div>
                                <div><strong class="text-tr-ink">Priority:</strong> <span class="text-tr-muted">${data.priority}</span></div>
                                <div><strong class="text-tr-ink">ประเภท:</strong> <span class="text-tr-muted">${data.response_type}</span></div>
                                <div><strong class="text-tr-ink">Trigger Words:</strong> <span class="text-tr-muted">${data.trigger_words.join(', ')}</span></div>
                                <div><strong class="text-tr-ink">ข้อความตอบ:</strong> <span class="text-tr-muted">${data.response_text || '(ไม่มี)'}</span></div>
                            </div>
                        </div>
                    </div>
                `;
            } else {
                contentDiv.innerHTML = `
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-lg flex items-center justify-center flex-shrink-0 bg-tr-info-soft">
                            <i class="fas fa-info-circle text-tr-info text-xl"></i>
                        </div>
                        <div class="flex-1">
                            <h3 class="font-bold text-lg text-tr-info mb-2">ไม่พบ Keyword</h3>
                            <p class="text-tr-muted">ข้อความนี้จะถูกส่งให้ AI provider เพื่อประมวลผล</p>
                        </div>
                    </div>
                `;
            }
        } else {
            contentDiv.innerHTML = `<div class="text-tr-danger"><i class="fas fa-exclamation-circle mr-2"></i>${data.error}</div>`;
        }
    })
    .catch(error => {
        contentDiv.innerHTML = `<div class="text-tr-danger"><i class="fas fa-exclamation-circle mr-2"></i>เกิดข้อผิดพลาด: ${error.message}</div>`;
    });
}
</script>
@endsection
