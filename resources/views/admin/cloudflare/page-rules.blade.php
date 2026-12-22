@extends('layouts.admin-royal')

@section('title', 'Cloudflare Page Rules')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="Page Rules" icon="fa-file-lines" sub="กฎการทำงานเฉพาะ URL (ดูอย่างเดียว)" :back="route('admin.cloudflare.index')" />

    @if(!$isConfigured)
    <div class="tr-alert is-warning">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <div>ยังไม่ได้ตั้งค่า Cloudflare API — <a href="{{ route('admin.cloudflare.settings') }}" class="underline font-medium">ไปหน้าตั้งค่า</a></div>
    </div>
    @endif

    <section class="tr-card">
        <div class="tr-card-h">
            <i class="fas fa-file-lines" aria-hidden="true"></i>
            <h2>Page Rules ({{ count($pageRules) }})</h2>
        </div>
        <div class="p-3 md:p-4">
        @if(count($pageRules) > 0)
        <div class="divide-y divide-tr-line">
            @foreach($pageRules as $rule)
            <div class="p-4 hover:bg-tr-sunken transition-colors">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-sm font-medium text-tr-ink">{{ $rule['targets'][0]['constraint']['value'] ?? '-' }}</span>
                    <span class="px-2 py-1 text-xs font-medium rounded-full {{ ($rule['status'] ?? '') === 'active' ? 'text-tr-success bg-tr-success-soft' : 'text-tr-ink bg-tr-sunken' }}">
                        {{ $rule['status'] ?? 'unknown' }}
                    </span>
                </div>
                <div class="flex flex-wrap gap-2">
                    @foreach($rule['actions'] ?? [] as $action)
                    <span class="px-2 py-1 text-xs text-tr-info rounded bg-tr-info-soft">
                        {{ $action['id'] }}: {{ is_array($action['value'] ?? '') ? json_encode($action['value']) : ($action['value'] ?? 'on') }}
                    </span>
                    @endforeach
                </div>
            </div>
            @endforeach
        </div>
        @else
        <x-royal.empty icon="fa-file-lines" title="ไม่มี Page Rules" />
        @endif
        </div>
    </section>
</div>
@endsection
