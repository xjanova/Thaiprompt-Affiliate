{{-- แคมเปญคอนเทนต์อัตโนมัติ --}}
@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
<div x-data="contentCampaignPage()">
<x-royal.page-header title="แคมเปญคอนเทนต์อัตโนมัติ" icon="fa-newspaper" sub="หลายแคมเปญอิสระ — คนละแนว คนละเวลา · AI เขียนโพส + สร้างภาพ แล้วโพสขึ้น Page เดียวกัน">
    @if($stats['enabled_campaigns'] > 0)
        <form action="{{ route('admin.fortune.content-campaigns.disable-all') }}" method="POST" data-once
              data-confirm="หยุดโพสอัตโนมัติทุกแคมเปญทันที?" data-confirm-tone="danger" data-confirm-ok="หยุดทั้งหมด">
            @csrf
            <button type="submit" class="tr-btn tr-btn-danger-outline" title="Emergency: ปิดทุกแคมเปญทันที"><i class="fas fa-hand" aria-hidden="true"></i> หยุดทั้งหมด</button>
        </form>
    @endif
    <button type="button" class="tr-btn tr-btn-primary" @click="showCreate = !showCreate"><i class="fas fa-plus" aria-hidden="true"></i> สร้างแคมเปญใหม่</button>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'แคมเปญทั้งหมด', 'value' => number_format($stats['total_campaigns']), 'icon' => 'fa-layer-group', 'note' => 'เปิดใช้ '.$stats['enabled_campaigns'].' แคมเปญ'],
        ['label' => 'โพสสำเร็จวันนี้', 'value' => number_format($stats['posted_today']), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'ล้มเหลววันนี้', 'value' => number_format($stats['failed_today']), 'icon' => 'fa-triangle-exclamation', 'tone' => $stats['failed_today'] > 0 ? 'danger' : null, 'note' => $stats['failed_today'] > 0 ? 'ตรวจสอบ error ในโพสล่าสุด' : 'ไม่มีข้อผิดพลาด'],
    ]" />

    <section class="tr-card" x-show="showCreate" x-cloak>
        <div class="tr-card-h"><i class="fas fa-plus" aria-hidden="true"></i><h2>สร้างแคมเปญใหม่</h2></div>
        <form action="{{ route('admin.fortune.content-campaigns.store') }}" method="POST" class="tr-card-body space-y-4" data-once>
            @csrf
            {{-- marker ให้รู้ว่า validation error มาจากฟอร์มไหน (กันเด้งเปิดผิดฟอร์มแล้วสร้างซ้ำ) --}}
            <input type="hidden" name="_form" value="create">
            @include('admin.fortune.campaigns._form', ['campaign' => null])
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> สร้างแคมเปญ</button>
                <button type="button" class="tr-btn" @click="showCreate = false">ยกเลิก</button>
            </div>
        </form>
    </section>

    <x-royal.desk :ids="$campaigns->pluck('id')" title="จัดการแคมเปญ" icon="fa-newspaper">
        <section class="tr-card">
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>แคมเปญ</th><th>เวลาโพส</th><th class="num">โพสแล้ว</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        @forelse($campaigns as $campaign)
                            <tr data-row="{{ $campaign->id }}">
                                <td data-label="แคมเปญ"><span><button type="button" class="tr-rowlink text-left" data-open="{{ $campaign->id }}">{{ $campaign->emoji }} {{ $campaign->name_th }}</button>@if($campaign->description_th)<span class="sub">{{ \Illuminate\Support\Str::limit($campaign->description_th, 90) }}</span>@endif</span></td>
                                <td data-label="เวลาโพส">{{ collect($campaign->scheduleSlots())->pluck('key')->implode(', ') ?: 'ยังไม่ตั้งเวลา' }}</td>
                                <td data-label="โพสแล้ว" class="num">{{ number_format($campaign->post_count) }}</td>
                                <td data-label="สถานะ"><x-royal.status :value="$campaign->is_enabled ? 'active' : 'inactive'" :label="$campaign->is_enabled ? 'เปิดใช้งาน' : 'ปิดอยู่'" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="full"><x-royal.empty icon="fa-newspaper" title="ยังไม่มีแคมเปญ" text="กด “สร้างแคมเปญใหม่” หรือรัน seeder: php artisan db:seed --class=FortuneContentCampaignSeeder" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <x-slot:panel>
            @foreach($campaigns as $campaign)
                <div data-detail="{{ $campaign->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <b class="block break-words">{{ $campaign->emoji }} {{ $campaign->name_th }}</b>
                        @if($campaign->description_th)<p class="tr-hint">{{ $campaign->description_th }}</p>@endif
                        <dl class="tr-dl">
                            <div><dt>เวลาโพส</dt><dd>{{ collect($campaign->scheduleSlots())->pluck('key')->implode(', ') ?: 'ยังไม่ตั้งเวลา (จะไม่โพสอัตโนมัติ)' }}</dd></div>
                            <div><dt>โพสแล้ว</dt><dd>{{ number_format($campaign->post_count) }} ครั้ง</dd></div>
                            @if($campaign->last_posted_at)<div><dt>ล่าสุด</dt><dd>{{ $campaign->last_posted_at->diffForHumans() }}</dd></div>@endif
                            <div><dt>แหล่งหัวข้อ</dt><dd>{{ $campaign->topic_source === 'mystic_topics' ? 'คลังสายมูเดิม' : 'กำหนดเอง' }}</dd></div>
                            <div><dt>ภาพประกอบ</dt><dd>{{ ! ($campaign->generate_image ?? true) ? 'ไม่สร้างภาพ' : (\App\Services\ContentCampaignAutoPostService::currentImageChoice($campaign->image_provider_choice) ?: 'อัตโนมัติ') }}</dd></div>
                            <div><dt>โมเดลเขียน</dt><dd class="break-all">{{ $campaign->text_provider ? $campaign->text_provider.($campaign->text_model ? ' · '.$campaign->text_model : '') : 'อัตโนมัติ' }}</dd></div>
                        </dl>
                        <div class="space-y-2">
                            <form action="{{ route('admin.fortune.content-campaigns.toggle', $campaign) }}" method="POST" data-once>
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-block" title="เปิด/ปิดแคมเปญ"><i class="fas {{ $campaign->is_enabled ? 'fa-pause' : 'fa-play' }}" aria-hidden="true"></i> {{ $campaign->is_enabled ? 'ปิด' : 'เปิด' }}</button>
                            </form>
                            <form action="{{ route('admin.fortune.content-campaigns.destroy', $campaign) }}" method="POST" data-once
                                  data-confirm="ลบแคมเปญนี้ถาวร? (log โพสในระบบจะถูกลบด้วย แต่โพสบน FB ยังอยู่)" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="tr-btn tr-btn-block tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                            </form>
                        </div>
                    </div>
                    <div class="tr-desk-f">
                        <button type="button" class="tr-btn" @click="edit({{ $campaign->id }})"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</button>
                        <form action="{{ route('admin.fortune.content-campaigns.publish-now', $campaign) }}" method="POST" data-once
                              data-confirm="โพสแคมเปญนี้ขึ้น Facebook เดี๋ยวนี้เลย?" data-confirm-ok="โพสทันที">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> โพสทันที</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>

    @foreach($campaigns as $campaign)
        <section class="tr-card" id="edit-campaign-{{ $campaign->id }}" x-show="editId === {{ $campaign->id }}" x-cloak>
            <div class="tr-card-h"><i class="fas fa-pen" aria-hidden="true"></i><h2>แก้ไข: {{ $campaign->name_th }}</h2></div>
            <form action="{{ route('admin.fortune.content-campaigns.update', $campaign) }}" method="POST" class="tr-card-body space-y-4" data-once>
                @csrf
                @method('PUT')
                {{-- marker ให้รู้ว่า validation error มาจากฟอร์มไหน --}}
                <input type="hidden" name="_form" value="edit">
                <input type="hidden" name="_campaign_id" value="{{ $campaign->id }}">
                @include('admin.fortune.campaigns._form', ['campaign' => $campaign])
                <div class="flex gap-2">
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกแคมเปญ</button>
                    <button type="button" class="tr-btn" @click="editId = null">ยกเลิก</button>
                </div>
            </form>
        </section>
    @endforeach

    <x-royal.card title="โพสล่าสุด" icon="fa-clock-rotate-left" :flush="true">
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>วันที่/เวลา</th><th>แคมเปญ</th><th>หัวข้อ</th><th>สถานะ</th><th>ดู</th></tr></thead>
                <tbody>
                    @forelse($recentPosts as $p)
                        <tr>
                            <td data-label="วันที่/เวลา" class="whitespace-nowrap"><span>{{ $p->post_date->format('d/m/Y') }}<span class="sub">{{ $p->slot_time }} น.</span></span></td>
                            <td data-label="แคมเปญ">{{ $p->campaign?->emoji }} {{ $p->campaign?->name_th ?? '—' }}</td>
                            <td data-label="หัวข้อ">{{ \Illuminate\Support\Str::limit($p->sub_topic ?? '-', 60) }}</td>
                            <td data-label="สถานะ">
                                @if($p->status === 'posted')<x-royal.status tone="success" icon="fa-circle-check" label="โพสแล้ว" />
                                @elseif($p->status === 'failed')<x-royal.status tone="danger" icon="fa-circle-xmark" label="ล้มเหลว" />
                                @else<x-royal.status :value="$p->status" />@endif
                            </td>
                            <td data-label="ดู">
                                <span class="flex justify-end gap-2">
                                    @if($p->fb_post_url)
                                        <a href="{{ $p->fb_post_url }}" target="_blank" rel="noopener" class="tr-btn tr-btn-sm" title="เปิดโพสบน Facebook" aria-label="เปิดโพสบน Facebook"><i class="fab fa-facebook" aria-hidden="true"></i></a>
                                    @endif
                                    <button type="button" class="tr-btn tr-btn-sm" title="ดูรายละเอียดโพส" aria-label="ดูรายละเอียดโพส" @click="openPost({{ $p->id }})"><i class="fas fa-eye" aria-hidden="true"></i></button>
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="full"><x-royal.empty icon="fa-newspaper" title="ยังไม่มีโพส" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-royal.card>
</div>

{{-- Modal รายละเอียดโพส --}}
<div class="tr-modal" x-show="modalPost" x-cloak @click.self="modalPost = null" @keydown.escape.window="modalPost = null">
    <div class="tr-modal-box" role="dialog" aria-modal="true" aria-label="รายละเอียดโพส">
        <div class="tr-modal-h">
            <h3 x-text="modalPost ? (modalPost.campaign + ' — ' + modalPost.post_date + ' ' + modalPost.slot_time) : ''"></h3>
            <button type="button" class="tr-btn tr-btn-sm ml-auto" aria-label="ปิด" title="ปิด" @click="modalPost = null"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="tr-modal-b">
            <template x-if="modalPost">
                <div class="space-y-3">
                    <div><span class="tr-hint">หัวข้อ:</span> <span x-text="modalPost.sub_topic || '-'"></span></div>
                    <template x-if="modalPost.image_url">
                        <img :src="modalPost.image_url" alt="ภาพประกอบโพส" class="w-full rounded-lg">
                    </template>
                    <div>
                        <div class="tr-hint">Caption:</div>
                        <div class="break-words whitespace-pre-wrap" x-text="modalPost.caption || '-'"></div>
                    </div>
                    <template x-if="modalPost.image_prompt">
                        <div>
                            <div class="tr-hint">Image prompt (AI สร้างจากเนื้อหา · <span x-text="modalPost.image_provider || '-'"></span>):</div>
                            <div class="break-words" x-text="modalPost.image_prompt"></div>
                        </div>
                    </template>
                    <template x-if="modalPost.error_message">
                        <div class="text-tr-danger">
                            <b>Error:</b>
                            <div class="break-words" x-text="modalPost.error_message"></div>
                        </div>
                    </template>
                    <template x-if="modalPost.fb_post_url">
                        <a :href="modalPost.fb_post_url" target="_blank" rel="noopener" class="tr-btn tr-btn-primary"><i class="fab fa-facebook" aria-hidden="true"></i> เปิดโพสบน Facebook</a>
                    </template>
                </div>
            </template>
        </div>
    </div>
</div>
</div>
@endsection

@push('scripts')
<script>
    /**
     * Alpine component หน้าแคมเปญคอนเทนต์
     * - showCreate: เปิด/ปิดฟอร์มสร้างแคมเปญ
     * - editId: แคมเปญที่กำลังแก้ไข (null = ไม่มี)
     * - modalPost: รายละเอียดโพสใน modal (fetch จาก AJAX endpoint)
     */
    function contentCampaignPage() {
        return {
            // validation พลาด → เปิดฟอร์มเดิมที่ user กรอกอยู่กลับมา (create หรือ edit ตาม marker)
            showCreate: {{ old('_form') === 'create' ? 'true' : 'false' }},
            editId: {{ old('_form') === 'edit' ? (int) old('_campaign_id') : 'null' }},
            modalPost: null,

            edit(id) {
                this.editId = this.editId === id ? null : id;
                if (this.editId) this.$nextTick(() => document.getElementById('edit-campaign-' + id)?.scrollIntoView({ behavior: 'smooth' }));
            },

            async openPost(id) {
                try {
                    const res = await fetch(`{{ url('/admin/fortune/content-campaigns/posts') }}/${id}`, {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    });
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    this.modalPost = await res.json();
                } catch (e) {
                    // ไม่โชว์ raw error ให้ user — log ไว้ให้ dev ดูใน console พอ
                    console.error('openPost failed:', e);
                    window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'โหลดรายละเอียดโพสไม่สำเร็จ กรุณาลองใหม่อีกครั้ง' } }));
                }
            },
        };
    }
</script>
@endpush
