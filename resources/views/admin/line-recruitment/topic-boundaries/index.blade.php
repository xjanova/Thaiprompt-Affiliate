{{--
    หน้าจัดการ Topic Boundaries
    กำหนดขอบเขตหัวข้อที่ AI สามารถคุยได้
--}}
@extends('layouts.admin-royal')

@section('title', 'จัดการขอบเขตหัวข้อ - LINE Recruitment')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="topicBoundariesManager()" @keydown.escape.window="showAddModal = false">
    <x-royal.page-header title="ขอบเขตหัวข้อ" icon="fa-filter" :sub="'AI: '.$aiSetting->name">
        <button type="button" class="tr-btn tr-btn-primary" @click="add()"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มขอบเขต</button>
    </x-royal.page-header>

    <section class="tr-card">
        @include('admin.line-recruitment._tabs', ['current' => 'topics', 'aiId' => $aiSetting->id])
    </section>

    <x-royal.card title="ทดสอบการกรองหัวข้อ" icon="fa-vial">
        <form @submit.prevent="testFilter()" class="flex flex-wrap gap-2">
            <input type="text" x-model="testMessage" required class="tr-input flex-1 min-w-[12rem]" placeholder="พิมพ์ข้อความเพื่อทดสอบ" aria-label="ข้อความทดสอบ">
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-vial" aria-hidden="true"></i> ทดสอบ</button>
        </form>
        <div class="tr-alert mt-3" x-show="testResult" x-cloak :class="testResult && testResult.allowed ? 'is-success' : 'is-danger'">
            <i class="fas" :class="testResult && testResult.allowed ? 'fa-circle-check' : 'fa-ban'" aria-hidden="true"></i>
            <div>
                <b x-text="testResult && testResult.allowed ? 'อนุญาต' : 'ถูกกรอง'"></b>
                <span x-show="testResult && testResult.topic_name" x-text="testResult ? '(หัวข้อ: ' + testResult.topic_name + ')' : ''"></span>
                <p class="m-0" x-show="testResult && testResult.response" x-text="testResult ? testResult.response : ''"></p>
            </div>
        </div>
    </x-royal.card>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5 items-start">
        @foreach([['หัวข้อที่ห้ามคุย', 'fa-ban', $blockedTopics, 'ยังไม่มีหัวข้อที่ห้ามคุย'], ['หัวข้อที่อนุญาต', 'fa-circle-check', $allowedTopics, 'ยังไม่มีหัวข้อที่อนุญาต']] as [$title, $icon, $topics, $emptyText])
            <x-royal.card :title="$title.' ('.$topics->count().')'" :icon="$icon">
                <div class="space-y-3">
                    @forelse($topics as $topic)
                        <div class="rounded-xl border border-tr-border p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <b class="break-all">{{ $topic->name }}</b>
                                @if($topic->is_active)<x-royal.status value="active" label="เปิดใช้" />@else<x-royal.status value="inactive" />@endif
                            </div>
                            @if($topic->description)<p class="tr-hint m-0 mt-1">{{ $topic->description }}</p>@endif
                            @if($topic->keywords)
                                <div class="flex flex-wrap gap-1 mt-2">@foreach($topic->keywords as $keyword)<span class="tr-pill">{{ $keyword }}</span>@endforeach</div>
                            @endif
                            <div class="flex flex-wrap items-center gap-2 mt-2">
                                <span class="tr-hint mr-auto">ลำดับ {{ $topic->priority }}@if($topic->type === 'blocked') · พบ {{ number_format($topic->hit_count) }} ครั้ง @endif</span>
                                <button type="button" class="tr-btn tr-btn-sm" @click="edit(@js($topic->only(['id', 'name', 'description', 'type', 'keywords', 'response_message', 'example_phrases', 'priority', 'is_active'])))"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</button>
                                <form action="{{ route('admin.line-recruitment.topic-boundaries.delete', [$aiSetting->id, $topic->id]) }}" method="POST"
                                      data-confirm="ลบหัวข้อ “{{ $topic->name }}” ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                </form>
                            </div>
                        </div>
                    @empty
                        <x-royal.empty :icon="$icon" :title="$emptyText" />
                    @endforelse
                </div>
            </x-royal.card>
        @endforeach
    </div>

    <div class="tr-modal" x-show="showAddModal" x-cloak x-transition.opacity @click.self="showAddModal = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="tb-title">
            <div class="tr-modal-h"><i class="fas" :class="editMode ? 'fa-pen' : 'fa-plus'" aria-hidden="true"></i><h2 id="tb-title" x-text="editMode ? 'แก้ไขขอบเขตหัวข้อ' : 'เพิ่มขอบเขตหัวข้อ'"></h2></div>
            <form :action="editMode ? updateUrl.replace(/0$/, form.id) : @js(route('admin.line-recruitment.topic-boundaries.store', $aiSetting->id))" method="POST" data-once>
                @csrf
                <input type="hidden" name="_method" value="PUT" :disabled="!editMode">
                <div class="tr-modal-b space-y-3" style="max-height:65vh; overflow-y:auto;">
                    <div><label class="tr-label" for="tb-name">ชื่อหัวข้อ <span class="req">*</span></label><input id="tb-name" type="text" name="name" x-model="form.name" required maxlength="255" class="tr-input"></div>
                    <div><label class="tr-label" for="tb-desc">คำอธิบาย</label><textarea id="tb-desc" name="description" x-model="form.description" rows="2" class="tr-textarea"></textarea></div>
                    <div>
                        <label class="tr-label" for="tb-type">ประเภท <span class="req">*</span></label>
                        <select id="tb-type" name="type" x-model="form.type" required class="tr-select">
                            <option value="blocked">ห้ามคุย</option>
                            <option value="allowed">อนุญาต</option>
                        </select>
                    </div>
                    <div><label class="tr-label" for="tb-kw">คำหลัก (คั่นด้วย ,)</label><input id="tb-kw" type="text" name="keywords" x-model="form.keywords" class="tr-input" placeholder="คำหลัก1, คำหลัก2"></div>
                    <div><label class="tr-label" for="tb-ex">ประโยคตัวอย่าง (บรรทัดละ 1 ประโยค)</label><textarea id="tb-ex" name="example_phrases" x-model="form.example_phrases" rows="2" class="tr-textarea"></textarea></div>
                    <div x-show="form.type === 'blocked'"><label class="tr-label" for="tb-res">ข้อความตอบเมื่อพบหัวข้อนี้</label><textarea id="tb-res" name="response_message" x-model="form.response_message" rows="2" class="tr-textarea"></textarea></div>
                    <div class="grid grid-cols-2 gap-3 items-end">
                        <div><label class="tr-label" for="tb-pr">ลำดับ</label><input id="tb-pr" type="number" name="priority" x-model="form.priority" min="0" class="tr-input"></div>
                        <label class="flex items-center gap-2 pb-2">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" class="tr-check" name="is_active" x-model="form.is_active" value="1"> เปิดใช้งาน
                        </label>
                    </div>
                </div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn" @click="showAddModal = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> <span x-text="editMode ? 'บันทึก' : 'เพิ่ม'"></span></button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function topicBoundariesManager() {
    const empty = () => ({ id: null, name: '', description: '', type: 'blocked', keywords: '', response_message: '', example_phrases: '', priority: 0, is_active: true });
    return {
        updateUrl: @js(route('admin.line-recruitment.topic-boundaries.update', [$aiSetting->id, 0])),
        showAddModal: false,
        editMode: false,
        testMessage: '',
        testResult: null,
        form: empty(),
        add() { this.form = empty(); this.editMode = false; this.showAddModal = true; },
        edit(t) {
            this.form = {
                ...empty(), ...t,
                description: t.description || '',
                response_message: t.response_message || '',
                keywords: (t.keywords || []).join(', '),
                // controller เขียนทับด้วย null ถ้าไม่ส่งมา จึงต้องมีช่องนี้ในฟอร์ม
                example_phrases: (t.example_phrases || []).join('\n'),
            };
            this.editMode = true;
            this.showAddModal = true;
        },
        async testFilter() {
            if (!this.testMessage) return;
            try {
                const response = await fetch(@js(route('admin.line-recruitment.test-topic-filter', $aiSetting->id)), {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                    body: JSON.stringify({ message: this.testMessage }),
                });
                if (!response.ok) throw new Error();
                this.testResult = await response.json();
            } catch (error) {
                window.dispatchEvent(new CustomEvent('notify', { detail: { message: 'ทดสอบไม่สำเร็จ', type: 'error' } }));
            }
        },
    };
}
</script>
@endpush
