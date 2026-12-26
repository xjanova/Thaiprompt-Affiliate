@extends('layouts.admin-royal')

@section('title', 'TPIX Deployment Wizard - รายการ Configurations')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="TPIX Deployment Wizard" icon="fa-rocket" sub="จัดการการ Deploy TPIX Native Coin แบบ Step-by-Step">
        <a href="{{ route('admin.tpix.deployment.tutorial') }}" class="tr-btn"><i class="fas fa-book-open" aria-hidden="true"></i>คู่มือ Deploy</a>
        <a href="{{ route('admin.tpix.deployment.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i>สร้าง Configuration ใหม่</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ทั้งหมด" :value="$stats['total']" icon="fa-file-lines" />
        <x-royal.kpi label="ฉบับร่าง" :value="$stats['draft']" icon="fa-pen" tone="info" />
        <x-royal.kpi label="Deploy แล้ว" :value="$stats['deployed']" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="List แล้ว" :value="$stats['listed']" icon="fa-list-check" tone="warning" />
    </div>

    <section class="tr-card">
        <form method="GET" class="tr-filter grid-cols-1 sm:grid-cols-2 xl:grid-cols-4">
            <div>
                <label class="tr-label" for="f-search">ค้นหา</label>
                <input id="f-search" type="search" name="search" value="{{ request('search') }}" placeholder="ชื่อ, Symbol, Contract..." class="tr-input">
            </div>
            <div>
                <label class="tr-label" for="f-status">สถานะ</label>
                <select id="f-status" name="status" class="tr-select">
                    <option value="">-- ทุกสถานะ --</option>
                    <option value="draft" @selected(request('status') === 'draft')>ฉบับร่าง</option>
                    <option value="deployed" @selected(request('status') === 'deployed')>Deploy แล้ว</option>
                    <option value="listed" @selected(request('status') === 'listed')>List แล้ว</option>
                </select>
            </div>
            <div>
                <label class="tr-label" for="f-step">ขั้นตอน</label>
                <select id="f-step" name="step" class="tr-select">
                    <option value="">-- ทุก Step --</option>
                    @for($i = 1; $i <= 7; $i++)
                        <option value="{{ $i }}" @selected(request('step') == $i)>Step {{ $i }}</option>
                    @endfor
                </select>
            </div>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i>ค้นหา</button>
        </form>
    </section>

    @if($configurations->isEmpty())
        <section class="tr-card">
            <x-royal.empty title="ยังไม่มี Configuration" text="เริ่มต้นสร้าง TPIX Native Coin ของคุณเลย!" icon="fa-file-lines">
                <a href="{{ route('admin.tpix.deployment.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i>สร้าง Configuration แรก</a>
            </x-royal.empty>
        </section>
    @else
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            @foreach($configurations as $config)
                @php($trBadge = ['green' => 'success', 'red' => 'danger', 'yellow' => 'warning', 'orange' => 'warning', 'blue' => 'info', 'purple' => 'info'][$config->getStatusBadgeColor()] ?? 'neutral')
                <x-royal.card :title="$config->name" icon="fa-cubes">
                    <x-slot:actions><x-royal.status :tone="$trBadge" icon="fa-circle-dot" :label="$config->getStatusLabel()" /></x-slot:actions>
                    <dl class="tr-dl text-sm">
                        @if($config->token_name)<div><dt>Token</dt><dd>{{ $config->token_name }} ({{ $config->token_symbol }})</dd></div>@endif
                        @if($config->contract_address)<div><dt>Contract</dt><dd class="tr-code">{{ \Illuminate\Support\Str::limit($config->contract_address, 20) }}</dd></div>@endif
                        <div><dt>สร้างโดย</dt><dd>{{ $config->user->name ?? 'N/A' }}</dd></div>
                    </dl>
                    <div class="mt-3">
                        <div class="flex justify-between text-xs mb-1"><span class="text-tr-muted">ความคืบหน้า: Step {{ $config->current_step }}/7</span><b class="tr-num">{{ number_format($config->getProgressPercentage(), 0) }}%</b></div>
                        <div class="h-2 rounded-full overflow-hidden bg-tr-sunken"><div class="h-full bg-tr-success-fill" style="width: {{ $config->getProgressPercentage() }}%"></div></div>
                    </div>
                    <div class="flex flex-wrap justify-end gap-2 mt-4">
                        @if(!$config->isDeployed())
                            <form method="POST" action="{{ route('admin.tpix.deployment.destroy', $config->slug) }}" data-confirm="คุณแน่ใจหรือไม่?" data-confirm-title="ลบ Configuration" data-confirm-ok="ลบ" data-confirm-tone="danger">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i>ลบ</button>
                            </form>
                        @endif
                        <a href="{{ route('admin.tpix.deployment.wizard', $config->slug) }}" class="tr-btn tr-btn-primary">
                            <i class="fas {{ $config->current_step < 8 ? 'fa-arrow-right' : 'fa-eye' }}" aria-hidden="true"></i>{{ $config->current_step < 8 ? 'ดำเนินการต่อ' : 'ดูรายละเอียด' }}
                        </a>
                    </div>
                </x-royal.card>
            @endforeach
        </div>
    @endif

    {{ $configurations->withQueryString()->links('components.royal.pagination') }}
</div>
@endsection
