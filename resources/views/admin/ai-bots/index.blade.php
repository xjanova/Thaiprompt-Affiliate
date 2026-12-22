@extends('layouts.admin-royal')
@section('title', 'จัดการ AI Bots')

@section('content')
<div x-data="aiBotsManager()">
    <x-royal.page-header title="AI Bots" icon="fa-robot" sub="จัดการ AI Bot ทั้งหมดของคุณ">
        <a href="{{ route('admin.ai-bots.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้าง Bot ใหม่</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4 mb-4">
        <x-royal.kpi label="บอทของฉัน" :value="number_format($stats['total_bots'])" icon="fa-robot" />
        <x-royal.kpi label="เปิดใช้งาน" :value="number_format($stats['active_bots'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="บทสนทนา" :value="number_format($stats['total_conversations'])" icon="fa-comments" />
        <x-royal.kpi label="ข้อความทั้งหมด" :value="number_format($stats['total_messages'])" icon="fa-paper-plane" />
    </div>

    @if($bots->isEmpty())
        <x-royal.card>
            <x-royal.empty title="ยังไม่มี Bot" text="เริ่มสร้าง AI Bot แรกของคุณ" icon="fa-robot">
                <a href="{{ route('admin.ai-bots.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้าง Bot ใหม่</a>
            </x-royal.empty>
        </x-royal.card>
    @else
        <div class="grid 2xl:grid-cols-2 gap-4">
            @foreach($bots as $bot)
            <article class="tr-card tr-card-body min-w-0">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex items-start gap-3 min-w-0">
                        <span class="tr-page-ic" aria-hidden="true"><i class="fas fa-robot"></i></span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="m-0 text-lg font-semibold break-words">{{ $bot->display_name ?: $bot->name }}</h2>
                                <x-royal.status :value="$bot->is_active ? 'active' : 'inactive'" :label="$bot->is_active ? 'เปิดใช้งาน' : 'ปิดใช้งาน'" />
                                @if($bot->is_public)<x-royal.status tone="info" icon="fa-globe" label="Public" />@endif
                            </div>
                            <p class="tr-code text-tr-muted m-0">{{ $bot->name }}</p>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        @if($bot->owner_id === Auth::id())
                        <button type="button" class="tr-btn" @click="toggleBot({{ $bot->id }})" title="{{ $bot->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}" aria-label="{{ $bot->is_active ? 'ปิดใช้งาน' : 'เปิดใช้งาน' }}">
                            <i class="fas {{ $bot->is_active ? 'fa-toggle-on text-tr-success' : 'fa-toggle-off' }}" aria-hidden="true"></i>
                        </button>
                        @endif
                        <a href="{{ route('admin.ai-bots.show', $bot->id) }}" class="tr-btn" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a>
                        @if($bot->owner_id === Auth::id())
                        <a href="{{ route('admin.ai-bots.edit', $bot->id) }}" class="tr-btn" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></a>
                        <button type="button" class="tr-btn" @click="duplicateBot({{ $bot->id }})" title="คัดลอก" aria-label="คัดลอก"><i class="fas fa-copy" aria-hidden="true"></i></button>
                        <button type="button" class="tr-btn tr-btn-danger-outline" @click="askDelete({{ $bot->id }}, @js($bot->display_name ?: $bot->name))" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                        @endif
                    </div>
                </div>

                @if($bot->description)<p class="text-tr-muted mt-3 mb-0">{{ $bot->description }}</p>@endif
                <div class="flex flex-wrap gap-x-4 gap-y-1 mt-3 tr-hint">
                    <span><i class="fas fa-server" aria-hidden="true"></i> {{ $bot->provider?->display_name ?? '-' }}</span>
                    <span><i class="fas fa-brain" aria-hidden="true"></i> {{ $bot->model?->display_name ?? '-' }}</span>
                    <span><i class="fas fa-user" aria-hidden="true"></i> {{ $bot->owner?->name ?? '-' }}</span>
                    <span><i class="fas fa-clock" aria-hidden="true"></i> {{ $bot->created_at->diffForHumans() }}</span>
                </div>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mt-4 pt-4 border-t border-tr-line">
                    <div><div class="tr-hint">บทสนทนา</div><b class="tr-num text-lg">{{ number_format($bot->conversations_count) }}</b></div>
                    <div><div class="tr-hint">ข้อความ</div><b class="tr-num text-lg">{{ number_format($bot->conversations_sum_total_messages ?? 0) }}</b></div>
                    <div><div class="tr-hint">โทเคน</div><b class="tr-num text-lg">{{ number_format($bot->usage_logs_sum_total_tokens ?? 0) }}</b></div>
                    <div><div class="tr-hint">ค่าใช้จ่าย</div><b class="tr-num text-lg">${{ number_format($bot->usage_logs_sum_cost ?? 0, 4) }}</b></div>
                </div>
            </article>
            @endforeach
        </div>
    @endif

    @if($bots->hasPages())
        <div class="mt-4">{{ $bots->links('components.royal.pagination') }}</div>
    @endif

    @include('admin.ai-bots._delete-dialog')
</div>
@endsection

@push('scripts')
<script>
function aiBotsManager() {
    return {
        deleting: null,
        notify(message, type = 'success') { window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } })); },
        async send(url, method, fallback) {
            try {
                const res = await fetch(url, { method, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) } });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.success === false) { this.notify(data.error || data.message || 'เกิดข้อผิดพลาด', 'error'); return; }
                this.notify(data.message || fallback);
                setTimeout(() => location.reload(), 900);
            } catch (e) {
                this.notify('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
        },
        toggleBot(id) { this.send(`/admin/ai-bots/${id}/toggle`, 'POST', 'บันทึกแล้ว'); },
        duplicateBot(id) { this.send(`/admin/ai-bots/${id}/duplicate`, 'POST', 'คัดลอก Bot สำเร็จ'); },
        askDelete(id, name) { this.deleting = { id, name }; },
        confirmDelete() {
            const bot = this.deleting; this.deleting = null;
            if (bot) this.send(`/admin/ai-bots/${bot.id}`, 'DELETE', 'ลบ Bot สำเร็จ');
        },
    };
}
</script>
@endpush
