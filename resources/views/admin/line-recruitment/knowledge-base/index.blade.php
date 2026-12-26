{{--
    หน้าจัดการ Knowledge Base
    เพิ่มข้อมูลให้ AI จากหลายแหล่ง: ข้อความ, URL, ไฟล์
--}}
@extends('layouts.admin-royal')

@section('title', 'จัดการแหล่งข้อมูล - LINE Recruitment')

@section('content')
@php $kbType = ['url' => ['fa-link', 'URL'], 'file' => ['fa-file', 'ไฟล์'], 'text' => ['fa-keyboard', 'ข้อความ'], 'internal' => ['fa-database', 'ข้อมูลภายใน']]; @endphp
<div class="space-y-4 md:space-y-5" x-data="knowledgeBaseManager()" @keydown.escape.window="showAddModal = false">
    <x-royal.page-header title="แหล่งข้อมูลความรู้" icon="fa-book" :sub="'AI: '.$aiSetting->name">
        <button type="button" class="tr-btn tr-btn-primary" @click="add()"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มแหล่งข้อมูล</button>
    </x-royal.page-header>

    <section class="tr-card">
        @include('admin.line-recruitment._tabs', ['current' => 'knowledge', 'aiId' => $aiSetting->id])
    </section>

    <x-royal.stats :items="[
        ['label' => 'ทั้งหมด', 'value' => number_format($knowledgeBases->count()), 'icon' => 'fa-book'],
        ['label' => 'เปิดใช้งาน', 'value' => number_format($knowledgeBases->where('is_active', true)->count()), 'icon' => 'fa-circle-check', 'tone' => 'success'],
        ['label' => 'URL', 'value' => number_format($knowledgeBases->where('type', 'url')->count()), 'icon' => 'fa-link', 'tone' => 'info'],
        ['label' => 'ไฟล์', 'value' => number_format($knowledgeBases->where('type', 'file')->count()), 'icon' => 'fa-file', 'tone' => 'warning'],
    ]" />

    <section class="tr-card">
        @if($knowledgeBases->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ชื่อ</th><th>ประเภท</th><th>แหล่งที่มา</th><th class="num">ลำดับ</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($knowledgeBases as $kb)
                            <tr>
                                <td data-label="ชื่อ"><span class="min-w-0"><b class="break-all">{{ $kb->name }}</b>@if($kb->last_synced_at)<span class="sub">ซิงค์ {{ $kb->last_synced_at->diffForHumans() }}</span>@endif</span></td>
                                <td data-label="ประเภท"><x-royal.status tone="info" :icon="$kbType[$kb->type][0] ?? 'fa-file'" :label="$kbType[$kb->type][1] ?? $kb->type" /></td>
                                <td data-label="แหล่งที่มา">
                                    <span class="break-all">
                                        @if($kb->type === 'url' && Str::startsWith((string) $kb->source, ['http://', 'https://']))
                                            <a href="{{ $kb->source }}" target="_blank" rel="noopener" class="tr-link">{{ Str::limit($kb->source, 60) }}</a>
                                        @elseif($kb->type === 'file' && $kb->file_path)
                                            {{ basename($kb->file_path) }}
                                        @else
                                            {{ $kb->content ? Str::limit($kb->content, 80) : ($kb->source ?: '—') }}
                                        @endif
                                    </span>
                                </td>
                                <td data-label="ลำดับ" class="num">{{ $kb->priority }}</td>
                                <td data-label="สถานะ">@if($kb->is_active)<x-royal.status value="active" label="เปิดใช้" />@else<x-royal.status value="inactive" />@endif</td>
                                <td class="act">
                                    <button type="button" class="tr-btn tr-btn-sm" @click="edit(@js($kb->only(['id', 'name', 'type', 'source', 'content', 'priority', 'is_active'])))"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</button>
                                    <form action="{{ route('admin.line-recruitment.knowledge-base.delete', [$aiSetting->id, $kb->id]) }}" method="POST" class="inline"
                                          data-confirm="ลบแหล่งข้อมูล “{{ $kb->name }}” ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-book" title="ยังไม่มีแหล่งข้อมูล">
                <button type="button" class="tr-btn tr-btn-primary" @click="add()"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มแหล่งข้อมูลแรก</button>
            </x-royal.empty>
        @endif
    </section>

    <div class="tr-modal" x-show="showAddModal" x-cloak x-transition.opacity @click.self="showAddModal = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="kbm-title">
            <div class="tr-modal-h"><i class="fas" :class="editMode ? 'fa-pen' : 'fa-plus'" aria-hidden="true"></i><h2 id="kbm-title" x-text="editMode ? 'แก้ไขแหล่งข้อมูล' : 'เพิ่มแหล่งข้อมูล'"></h2></div>
            <form :action="editMode ? updateUrl.replace(/0$/, form.id) : @js(route('admin.line-recruitment.knowledge-base.store', $aiSetting->id))" method="POST" enctype="multipart/form-data" data-once>
                @csrf
                <input type="hidden" name="_method" value="PUT" :disabled="!editMode">
                <div class="tr-modal-b space-y-3" style="max-height:65vh; overflow-y:auto;">
                    <div><label class="tr-label" for="kbm-name">ชื่อแหล่งข้อมูล <span class="req">*</span></label><input id="kbm-name" type="text" name="name" x-model="form.name" required maxlength="255" class="tr-input"></div>
                    <div>
                        <label class="tr-label" for="kbm-type">ประเภท <span class="req">*</span></label>
                        <select id="kbm-type" name="type" x-model="form.type" required class="tr-select">
                            <option value="text">ข้อความ</option>
                            <option value="url">URL (ลิงก์เอกสาร)</option>
                            <option value="file">ไฟล์ (PDF, TXT, DOC)</option>
                            <option value="internal">ข้อมูลภายใน</option>
                        </select>
                    </div>
                    <div x-show="form.type === 'url'"><label class="tr-label" for="kbm-url">URL</label><input id="kbm-url" type="url" name="source" x-model="form.source" :disabled="form.type !== 'url'" class="tr-input" placeholder="https://example.com/document"></div>
                    <div x-show="form.type === 'file'">
                        <label class="tr-label" for="kbm-file">ไฟล์</label>
                        <input id="kbm-file" type="file" name="file" accept=".pdf,.txt,.doc,.docx,.csv,.json" :disabled="form.type !== 'file'" class="tr-input">
                        <p class="tr-help">PDF, TXT, DOC, DOCX, CSV, JSON ไม่เกิน 10MB</p>
                    </div>
                    <div x-show="form.type === 'text' || form.type === 'internal'"><label class="tr-label" for="kbm-content">เนื้อหา</label><textarea id="kbm-content" name="content" x-model="form.content" rows="5" class="tr-textarea" placeholder="ข้อมูลที่ต้องการให้ AI ใช้เป็นความรู้"></textarea></div>
                    <div class="grid grid-cols-2 gap-3 items-end">
                        <div><label class="tr-label" for="kbm-pr">ลำดับ</label><input id="kbm-pr" type="number" name="priority" x-model="form.priority" min="0" class="tr-input"><p class="tr-help">ค่ามากใช้ก่อน</p></div>
                        <label class="flex items-center gap-2 pb-7">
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
function knowledgeBaseManager() {
    const empty = () => ({ id: null, name: '', type: 'text', source: '', content: '', priority: 0, is_active: true });
    return {
        // route() ต้องมีค่าทุกพารามิเตอร์ จึงใช้ 0 แล้วแทนด้วยรหัสจริง
        updateUrl: @js(route('admin.line-recruitment.knowledge-base.update', [$aiSetting->id, 0])),
        showAddModal: false,
        editMode: false,
        form: empty(),
        add() { this.form = empty(); this.editMode = false; this.showAddModal = true; },
        edit(kb) {
            this.form = { ...empty(), ...kb, source: kb.source || '', content: kb.content || '' };
            this.editMode = true;
            this.showAddModal = true;
        },
    };
}
</script>
@endpush
