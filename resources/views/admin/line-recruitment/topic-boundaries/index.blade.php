{{--
    หน้าจัดการ Topic Boundaries
    กำหนดขอบเขตหัวข้อที่ AI สามารถคุยได้
--}}
@extends('layouts.admin-v3')

@section('title', 'จัดการขอบเขตหัวข้อ - LINE Recruitment')

@section('content')
<div class="" x-data="topicBoundariesManager()">
    {{-- Header --}}
    <div class="border-b border-tr-border bg-tr-surface">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
            <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                <div>
                    <nav class="flex items-center gap-2 text-sm text-tr-muted mb-2">
                        <a href="{{ route('admin.line-recruitment.index') }}" class="hover:text-tr-success">LINE Recruitment</a>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                        <span>ขอบเขตหัวข้อ</span>
                    </nav>
                    <h1 class="text-2xl font-bold text-tr-ink">จัดการขอบเขตหัวข้อ</h1>
                    <p class="text-tr-muted mt-1">AI Setting: {{ $aiSetting->name }}</p>
                </div>
                <button @click="showAddModal = true; editMode = false; resetForm()"
                        class="inline-flex items-center px-4 py-2 hover:opacity-90 text-white rounded-lg transition bg-tr-success-fill">
                    <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    เพิ่มขอบเขตใหม่
                </button>
            </div>
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        {{-- Test Topic Filter --}}
        <div class="rounded-xl border border-tr-border p-6 mb-8 bg-tr-surface">
            <h3 class="text-lg font-semibold text-tr-ink mb-4">ทดสอบ Topic Filter</h3>
            <div class="flex gap-4">
                <input type="text" x-model="testMessage"
                       placeholder="พิมพ์ข้อความเพื่อทดสอบ..."
                       class="flex-1 px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                <button @click="testFilter()"
                        class="px-6 py-2 hover:bg-tr-primary-hover rounded-lg transition bg-tr-primary text-tr-on-primary">
                    ทดสอบ
                </button>
            </div>
            <div x-show="testResult" x-transition class="mt-4 p-4 rounded-lg" :class="testResult.allowed ? 'bg-tr-success-soft' : 'bg-tr-danger-soft'">
                <p class="font-medium" :class="testResult.allowed ? 'text-tr-success' : 'text-tr-danger'">
                    <span x-text="testResult.allowed ? 'อนุญาต' : 'ถูกกรอง'"></span>
                    <span x-show="testResult.topic_name" class="ml-2">(หัวข้อ: <span x-text="testResult.topic_name"></span>)</span>
                </p>
                <p x-show="testResult.response" class="text-sm mt-2 text-tr-muted" x-text="testResult.response"></p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
            {{-- Blocked Topics --}}
            <div>
                <div class="flex items-center gap-2 mb-4">
                    <div class="w-3 h-3 rounded-full bg-tr-danger-fill"></div>
                    <h2 class="text-lg font-semibold text-tr-ink">หัวข้อที่ห้ามคุย ({{ $blockedTopics->count() }})</h2>
                </div>
                <div class="space-y-4">
                    @forelse($blockedTopics as $topic)
                        <div class="rounded-xl border border-tr-danger p-4 transition bg-tr-surface">
                            <div class="flex items-start justify-between">
                                <div class="flex-1">
                                    <div class="flex items-center gap-2">
                                        <h3 class="font-medium text-tr-ink">{{ $topic->name }}</h3>
                                        @if($topic->is_active)
                                            <span class="px-2 py-0.5 text-xs text-tr-success rounded-full bg-tr-success-soft">Active</span>
                                        @else
                                            <span class="px-2 py-0.5 text-xs text-tr-ink rounded-full bg-tr-sunken">Inactive</span>
                                        @endif
                                    </div>
                                    @if($topic->description)
                                        <p class="text-sm text-tr-muted mt-1">{{ $topic->description }}</p>
                                    @endif
                                    @if($topic->keywords)
                                        <div class="flex flex-wrap gap-1 mt-2">
                                            @foreach($topic->keywords as $keyword)
                                                <span class="px-2 py-0.5 text-xs text-tr-danger rounded-full bg-tr-danger-soft">{{ $keyword }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                    <div class="flex items-center gap-4 mt-3 text-xs text-tr-muted">
                                        <span>Priority: {{ $topic->priority }}</span>
                                        <span>Hit: {{ $topic->hit_count }} ครั้ง</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 ml-4">
                                    <button @click="editTopic({{ $topic->toJson() }})"
                                            class="p-2 text-tr-info hover:bg-tr-info-soft rounded-lg transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </button>
                                    <form action="{{ route('admin.line-recruitment.topic-boundaries.delete', [$aiSetting->id, $topic->id]) }}"
                                          method="POST" class="inline" onsubmit="return confirm('ยืนยันการลบ?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-2 text-tr-danger hover:bg-tr-danger-soft rounded-lg transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                            </svg>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-8 text-tr-muted rounded-xl border border-tr-border bg-tr-surface">
                            <svg class="w-12 h-12 mx-auto mb-3 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/>
                            </svg>
                            <p>ยังไม่มีหัวข้อที่ห้ามคุย</p>
                        </div>
                    @endforelse
                </div>
            </div>

            {{-- Allowed Topics --}}
            <div>
                <div class="flex items-center gap-2 mb-4">
                    <div class="w-3 h-3 rounded-full bg-tr-success-fill"></div>
                    <h2 class="text-lg font-semibold text-tr-ink">หัวข้อที่อนุญาต ({{ $allowedTopics->count() }})</h2>
                </div>
                <div class="space-y-4">
                    @forelse($allowedTopics as $topic)
                        <div class="rounded-xl border border-tr-success p-4 transition bg-tr-surface">
                            <div class="flex items-start justify-between">
                                <div class="flex-1">
                                    <div class="flex items-center gap-2">
                                        <h3 class="font-medium text-tr-ink">{{ $topic->name }}</h3>
                                        @if($topic->is_active)
                                            <span class="px-2 py-0.5 text-xs text-tr-success rounded-full bg-tr-success-soft">Active</span>
                                        @else
                                            <span class="px-2 py-0.5 text-xs text-tr-ink rounded-full bg-tr-sunken">Inactive</span>
                                        @endif
                                    </div>
                                    @if($topic->description)
                                        <p class="text-sm text-tr-muted mt-1">{{ $topic->description }}</p>
                                    @endif
                                    @if($topic->keywords)
                                        <div class="flex flex-wrap gap-1 mt-2">
                                            @foreach($topic->keywords as $keyword)
                                                <span class="px-2 py-0.5 text-xs text-tr-success rounded-full bg-tr-success-soft">{{ $keyword }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                    <div class="flex items-center gap-4 mt-3 text-xs text-tr-muted">
                                        <span>Priority: {{ $topic->priority }}</span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 ml-4">
                                    <button @click="editTopic({{ $topic->toJson() }})"
                                            class="p-2 text-tr-info hover:bg-tr-info-soft rounded-lg transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                    </button>
                                    <form action="{{ route('admin.line-recruitment.topic-boundaries.delete', [$aiSetting->id, $topic->id]) }}"
                                          method="POST" class="inline" onsubmit="return confirm('ยืนยันการลบ?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="p-2 text-tr-danger hover:bg-tr-danger-soft rounded-lg transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                            </svg>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="text-center py-8 text-tr-muted rounded-xl border border-tr-border bg-tr-surface">
                            <svg class="w-12 h-12 mx-auto mb-3 text-tr-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <p>ยังไม่มีหัวข้อที่อนุญาต</p>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- Add/Edit Modal --}}
    <div x-show="showAddModal" x-transition
         class="fixed inset-0 z-50 overflow-y-auto" style="display: none;">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center">
            <div class="fixed inset-0 bg-opacity-75 dark:bg-opacity-90 transition-opacity bg-tr-surface" @click="showAddModal = false"></div>
            <div class="relative rounded-xl max-w-lg w-full p-6 bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4" x-text="editMode ? 'แก้ไขขอบเขตหัวข้อ' : 'เพิ่มขอบเขตหัวข้อใหม่'"></h3>
                <form :action="editMode ? '{{ route('admin.line-recruitment.topic-boundaries.update', [$aiSetting->id, '']) }}/' + form.id : '{{ route('admin.line-recruitment.topic-boundaries.store', $aiSetting->id) }}'" method="POST" class="space-y-4">
                    @csrf
                    <template x-if="editMode">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">ชื่อหัวข้อ *</label>
                        <input type="text" name="name" x-model="form.name" required
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">คำอธิบาย</label>
                        <textarea name="description" x-model="form.description" rows="2"
                                  class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"></textarea>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">ประเภท *</label>
                        <select name="type" x-model="form.type" required
                                class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <option value="blocked">ห้ามคุย (Blocked)</option>
                            <option value="allowed">อนุญาต (Allowed)</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">คำหลัก (คั่นด้วยเครื่องหมาย ,)</label>
                        <input type="text" name="keywords" x-model="form.keywords"
                               placeholder="คำหลัก1, คำหลัก2, คำหลัก3"
                               class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                    </div>

                    <div x-show="form.type === 'blocked'">
                        <label class="block text-sm font-medium text-tr-ink mb-1">ข้อความตอบกลับเมื่อพบหัวข้อนี้</label>
                        <textarea name="response_message" x-model="form.response_message" rows="2"
                                  class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"></textarea>
                    </div>

                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-tr-ink mb-1">Priority</label>
                            <input type="number" name="priority" x-model="form.priority" min="0"
                                   class="w-full px-4 py-2 border border-tr-field rounded-lg text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                        </div>
                        <div class="flex items-end">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="is_active" x-model="form.is_active" value="1"
                                       class="w-4 h-4 text-tr-success rounded focus:ring-tr-gold-line">
                                <span class="text-sm text-tr-ink">เปิดใช้งาน</span>
                            </label>
                        </div>
                    </div>

                    <div class="flex gap-3 pt-4">
                        <button type="button" @click="showAddModal = false"
                                class="flex-1 px-4 py-2 border border-tr-border text-tr-ink rounded-lg hover:bg-tr-sunken transition">
                            ยกเลิก
                        </button>
                        <button type="submit"
                                class="flex-1 px-4 py-2 hover:opacity-90 text-white rounded-lg transition bg-tr-success-fill">
                            <span x-text="editMode ? 'บันทึก' : 'เพิ่ม'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
    function topicBoundariesManager() {
        return {
            showAddModal: false,
            editMode: false,
            testMessage: '',
            testResult: null,
            form: {
                id: null,
                name: '',
                description: '',
                type: 'blocked',
                keywords: '',
                response_message: '',
                priority: 0,
                is_active: true
            },
            resetForm() {
                this.form = {
                    id: null,
                    name: '',
                    description: '',
                    type: 'blocked',
                    keywords: '',
                    response_message: '',
                    priority: 0,
                    is_active: true
                };
            },
            editTopic(topic) {
                this.editMode = true;
                this.form = {
                    id: topic.id,
                    name: topic.name,
                    description: topic.description || '',
                    type: topic.type,
                    keywords: topic.keywords ? topic.keywords.join(', ') : '',
                    response_message: topic.response_message || '',
                    priority: topic.priority,
                    is_active: topic.is_active
                };
                this.showAddModal = true;
            },
            async testFilter() {
                if (!this.testMessage) return;

                try {
                    const response = await fetch('{{ route('admin.line-recruitment.test-topic-filter', $aiSetting->id) }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ message: this.testMessage })
                    });

                    this.testResult = await response.json();
                } catch (error) {
                    console.error('Error:', error);
                }
            }
        }
    }
</script>
@endpush
@endsection
