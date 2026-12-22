@extends('layouts.admin-royal')

@section('title', 'ฐานความรู้ AI')

@section('content')
@php($kbType = ['url' => ['fa-link', 'ลิงก์ URL'], 'internal' => ['fa-database', 'ข้อมูลภายใน'], 'file' => ['fa-file', 'ไฟล์'], 'text' => ['fa-keyboard', 'ข้อความ']])
<div class="space-y-4 md:space-y-5" x-data="{ showAddModal: @js($errors->any()) }" @keydown.escape.window="showAddModal = false">
    <x-royal.page-header title="ฐานความรู้" icon="fa-book" :sub="'ของ AI: '.$aiSetting->name" :back="route('admin.line-bot.ai.index')">
        <button type="button" class="tr-btn tr-btn-primary" @click="showAddModal = true"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มฐานความรู้</button>
    </x-royal.page-header>

    <div class="tr-alert is-info"><i class="fas fa-circle-info" aria-hidden="true"></i><div>ฐานความรู้คือข้อมูลที่ AI ใช้ประกอบการตอบ เพิ่มได้จากลิงก์ หน้าในเว็บ ไฟล์ หรือพิมพ์ข้อความเอง</div></div>

    <section class="tr-card">
        @if($knowledgeBases->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>ชื่อ / แหล่งข้อมูล</th><th>ประเภท</th><th class="num">ลำดับ</th><th>สถานะ</th><th>เพิ่มเมื่อ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($knowledgeBases as $kb)
                            <tr>
                                <td data-label="ชื่อ">
                                    <span class="min-w-0"><b class="break-all">{{ $kb->name }}</b>
                                        <span class="sub break-all">{{ $kb->type === 'file' ? basename((string) $kb->file_path) : ($kb->source ?: Str::limit($kb->content, 120)) }}</span></span>
                                </td>
                                <td data-label="ประเภท"><x-royal.status tone="info" :icon="$kbType[$kb->type][0] ?? 'fa-file'" :label="$kbType[$kb->type][1] ?? $kb->type" /></td>
                                <td data-label="ลำดับ" class="num">{{ $kb->priority }}</td>
                                <td data-label="สถานะ">@if($kb->is_active)<x-royal.status value="active" label="เปิดใช้" />@else<x-royal.status value="inactive" />@endif</td>
                                <td data-label="เพิ่มเมื่อ"><span>{{ $kb->created_at->diffForHumans() }}@if($kb->last_synced_at)<span class="sub">ซิงค์ {{ $kb->last_synced_at->diffForHumans() }}</span>@endif</span></td>
                                <td class="act">
                                    @if($kb->type === 'url' || $kb->type === 'internal')
                                        <form method="POST" action="{{ route('admin.line-bot.ai.knowledge.sync', [$aiSetting->id, $kb->id]) }}" class="inline" data-once>
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-rotate" aria-hidden="true"></i> ซิงค์</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.line-bot.ai.knowledge.destroy', [$aiSetting->id, $kb->id]) }}" class="inline"
                                          data-confirm="ลบฐานความรู้ “{{ $kb->name }}” ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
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
            <x-royal.empty icon="fa-book" title="ยังไม่มีฐานความรู้" text="เพิ่มแหล่งข้อมูลแรกเพื่อให้ AI ตอบได้แม่นขึ้น">
                <button type="button" class="tr-btn tr-btn-primary" @click="showAddModal = true"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มฐานความรู้</button>
            </x-royal.empty>
        @endif
    </section>

    <div class="tr-modal" x-show="showAddModal" x-cloak x-transition.opacity @click.self="showAddModal = false">
        <div class="tr-modal-box" role="dialog" aria-modal="true" aria-labelledby="kb-title">
            <div class="tr-modal-h"><i class="fas fa-plus" aria-hidden="true"></i><h2 id="kb-title">เพิ่มฐานความรู้</h2></div>
            <form method="POST" action="{{ route('admin.line-bot.ai.knowledge.store', $aiSetting->id) }}" enctype="multipart/form-data" data-once>
                @csrf
                <div class="tr-modal-b" style="max-height:65vh; overflow-y:auto;">@include('admin.line-bot.ai.knowledge._form')</div>
                <div class="tr-modal-f">
                    <button type="button" class="tr-btn" @click="showAddModal = false">ยกเลิก</button>
                    <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่ม</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
