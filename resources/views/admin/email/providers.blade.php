@extends('layouts.admin-royal')

@section('title', 'ผู้ให้บริการอีเมล')

@section('content')
<x-royal.page-header title="ผู้ให้บริการอีเมล" icon="fa-plug" sub="ตั้งค่าบริการส่งอีเมลและระบบสำรอง (Failover)" :back="route('admin.email.index')">
    @can('manage-login-security')
        <a href="{{ route('admin.email.providers.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มผู้ให้บริการ</a>
    @endcan
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @cannot('manage-login-security')
        @include('admin.settings._login-security-locked')
    @endcannot
    <div class="tr-alert is-info">
        <i class="fas fa-circle-info" aria-hidden="true"></i>
        <div><strong>ระบบสำรองอัตโนมัติ (Auto Failover)</strong><p>ระบบจะเลือกผู้ให้บริการตาม Priority (สูงสุดก่อน) และสลับอัตโนมัติเมื่อส่งล้มเหลวหรือถึง Limit</p></div>
    </div>

    @if($providers->isEmpty())
        <x-royal.card>
            <x-royal.empty title="ยังไม่มีผู้ให้บริการอีเมล">
                @can('manage-login-security')
                    <a href="{{ route('admin.email.providers.create') }}" class="tr-btn tr-btn-primary">เพิ่มผู้ให้บริการแรก</a>
                @endcan
            </x-royal.empty>
        </x-royal.card>
    @else
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 md:gap-5">
            @foreach($providers as $provider)
                <x-royal.card :title="$provider->display_name" icon="fa-server">
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-royal.status :value="$provider->is_active ? 'active' : 'inactive'" />
                            @if($provider->is_default)<span class="tr-pill is-info"><i class="fas fa-star" aria-hidden="true"></i>ค่าเริ่มต้น</span>@endif
                            <span class="text-sm text-tr-muted">{{ $provider->type === 'api' ? 'API' : 'SMTP' }} · Priority {{ $provider->priority }}</span>
                        </div>

                        @foreach([['วันนี้', $provider->sent_today, $provider->daily_limit], ['ชั่วโมงนี้', $provider->sent_this_hour, $provider->hourly_limit]] as [$label, $used, $limit])
                            @if($limit)
                                <div>
                                    <div class="flex justify-between text-sm mb-1"><span class="text-tr-muted">{{ $label }}</span><span class="tr-num text-tr-ink">{{ $used }} / {{ $limit }}</span></div>
                                    <div class="w-full h-2 rounded-full bg-tr-sunken overflow-hidden"><div class="h-2 bg-tr-info-fill" style="width: {{ min($used / $limit * 100, 100) }}%"></div></div>
                                </div>
                            @endif
                        @endforeach

                        @if(isset($provider->health_check['healthy']))
                            <div class="tr-alert {{ $provider->health_check['healthy'] ? 'is-success' : 'is-danger' }}">
                                <i class="fas {{ $provider->health_check['healthy'] ? 'fa-circle-check' : 'fa-circle-xmark' }}" aria-hidden="true"></i>
                                <div>
                                    <strong>{{ $provider->health_check['healthy'] ? 'สุขภาพดี' : 'มีปัญหา' }}</strong>
                                    @if(isset($provider->health_check['message']))<p class="text-sm break-all">{{ $provider->health_check['message'] }}</p>@endif
                                </div>
                            </div>
                        @endif

                        <div class="flex flex-wrap gap-2">
                            <form x-data="providerTest(@js(route('admin.email.providers.test', $provider)))" @submit.prevent="run()"
                                  data-confirm="ทดสอบการเชื่อมต่อ Provider นี้?">
                                <button type="submit" class="tr-btn tr-btn-sm" :disabled="busy">
                                    <i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-vial'" aria-hidden="true"></i> ทดสอบ
                                </button>
                            </form>
                            @can('manage-login-security')
                                <a href="{{ route('admin.email.providers.edit', $provider) }}" class="tr-btn tr-btn-sm tr-btn-primary">แก้ไข</a>
                            @endcan
                            @if(! $provider->is_default && Gate::allows('manage-login-security'))
                                <form action="{{ route('admin.email.providers.set-default', $provider) }}" method="POST" data-once>
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-star" aria-hidden="true"></i> ตั้งเป็นค่าเริ่มต้น</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </x-royal.card>
            @endforeach
        </div>
    @endif
</div>
@endsection

@push('scripts')
<script>
function providerTest(url) {
    return {
        busy: false,
        async run() {
            if (this.busy) return;
            this.busy = true;
            const say = (type, message) => window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
            try {
                const res = await fetch(url, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) } });
                const data = await res.json();
                if (data.healthy) say('success', 'เชื่อมต่อสำเร็จ ' + (data.message || ''));
                else say('error', 'เชื่อมต่อล้มเหลว: ' + (data.error || data.message || ''));
                setTimeout(() => location.reload(), 2500);
            } catch (e) {
                say('error', 'ทดสอบไม่สำเร็จ กรุณาลองใหม่');
                this.busy = false;
            }
        },
    };
}
</script>
@endpush
