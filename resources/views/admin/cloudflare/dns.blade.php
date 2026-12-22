@extends('layouts.admin-v3')

@section('title', 'Cloudflare DNS Management')

@section('content')
<div class="container-fluid" x-data="dnsManager()">
    <!-- Header -->
    <div class="relative mb-8 overflow-hidden rounded-xl p-8 bg-tr-navy">
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGRlZnM+PHBhdHRlcm4gaWQ9ImdyaWQiIHdpZHRoPSI2MCIgaGVpZ2h0PSI2MCIgcGF0dGVyblVuaXRzPSJ1c2VyU3BhY2VPblVzZSI+PHBhdGggZD0iTSAxMCAwIEwgMCAwIDAgMTAiIGZpbGw9Im5vbmUiIHN0cm9rZT0id2hpdGUiIHN0cm9rZS1vcGFjaXR5PSIwLjEiIHN0cm9rZS13aWR0aD0iMSIvPjwvcGF0dGVybj48L2RlZnM+PHJlY3Qgd2lkdGg9IjEwMCUiIGhlaWdodD0iMTAwJSIgZmlsbD0idXJsKCNncmlkKSIvPjwvc3ZnPg==')] opacity-30"></div>
        <div class="relative flex items-center justify-between">
            <div>
                <div class="flex items-center gap-3 mb-2">
                    <a href="{{ route('admin.cloudflare.index') }}" class="w-10 h-10 rounded-lg flex items-center justify-center hover:bg-white/20 transition-colors bg-white/15">
                        <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                        </svg>
                    </a>
                    <div class="w-14 h-14 rounded-xl flex items-center justify-center bg-white/15">
                        <svg class="w-8 h-8 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"/>
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-1">DNS Management</h1>
                        <p class="text-white/85">จัดการ DNS Records ของ Cloudflare</p>
                    </div>
                </div>
            </div>
            <button @click="showAddModal = true"
                    :disabled="!{{ $isConfigured ? 'true' : 'false' }}"
                    class="hidden md:flex items-center px-4 py-2 hover:bg-white/20 text-white rounded-lg font-medium transition-all disabled:opacity-50 disabled:cursor-not-allowed bg-white/15">
                <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                </svg>
                เพิ่ม DNS Record
            </button>
        </div>
    </div>

    @if(!$isConfigured)
    <div class="mb-6 border-l-4 border-tr-warning p-4 rounded-xl bg-tr-warning-soft">
        <div class="flex items-start">
            <svg class="h-6 w-6 text-tr-warning mr-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
            </svg>
            <p class="text-tr-warning">ยังไม่ได้ตั้งค่า Cloudflare API</p>
        </div>
    </div>
    @endif

    <!-- DNS Records Table -->
    <div class="rounded-xl border border-tr-border overflow-hidden bg-tr-surface">
        <div class="p-4 border-b border-tr-border flex items-center justify-between">
            <h3 class="text-lg font-semibold text-tr-ink">DNS Records</h3>
            <span class="text-sm text-tr-muted">{{ count($dnsRecords) }} รายการ</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-tr-sunken">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Type</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Name</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Content</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">Proxy</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-tr-muted uppercase tracking-wider">TTL</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-tr-muted uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-tr-line">
                    @forelse($dnsRecords as $record)
                    <tr class="hover:bg-tr-sunken transition-colors">
                        <td class="px-4 py-3 whitespace-nowrap">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium @if($record['type'] === 'A') text-tr-success bg-tr-success-soft @elseif($record['type'] === 'AAAA') text-tr-info bg-tr-info-soft @elseif($record['type'] === 'CNAME') text-tr-gold-ink bg-tr-raised @elseif($record['type'] === 'MX') text-tr-warning bg-tr-warning-soft @elseif($record['type'] === 'TXT') text-tr-ink bg-tr-sunken @else text-tr-ink bg-tr-sunken @endif">
                                {{ $record['type'] }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-sm text-tr-ink max-w-xs truncate">
                            {{ $record['name'] }}
                        </td>
                        <td class="px-4 py-3 text-sm text-tr-muted max-w-xs truncate font-mono">
                            {{ $record['content'] }}
                        </td>
                        <td class="px-4 py-3 whitespace-nowrap">
                            @if($record['proxied'] ?? false)
                                <span class="inline-flex items-center text-tr-warning">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/>
                                    </svg>
                                </span>
                            @else
                                <span class="text-tr-muted">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.42 0-8-3.58-8-8s3.58-8 8-8 8 3.58 8 8-3.58 8-8 8z"/>
                                    </svg>
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-sm text-tr-muted">
                            {{ $record['ttl'] == 1 ? 'Auto' : $record['ttl'] . 's' }}
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button @click="editRecord({{ json_encode($record) }})"
                                    class="text-tr-info hover:text-tr-info mr-2">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                </svg>
                            </button>
                            <button @click="deleteRecord('{{ $record['id'] }}', '{{ $record['name'] }}')"
                                    class="text-tr-danger hover:text-tr-danger">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-4 py-12 text-center">
                            <svg class="w-12 h-12 mx-auto text-tr-muted mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12h14M5 12a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v4a2 2 0 01-2 2M5 12a2 2 0 00-2 2v4a2 2 0 002 2h14a2 2 0 002-2v-4a2 2 0 00-2-2m-2-4h.01M17 16h.01"/>
                            </svg>
                            <p class="text-tr-muted">ไม่พบ DNS Records</p>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Add/Edit Modal -->
    <div x-show="showAddModal || showEditModal"
         x-cloak
         class="fixed inset-0 z-50 overflow-y-auto"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0">
        <div class="flex items-center justify-center min-h-screen px-4 pt-4 pb-20 text-center sm:p-0">
            <div class="fixed inset-0 bg-tr-surface" @click="closeModal()"></div>

            <div class="relative rounded-xl max-w-lg w-full mx-auto p-6 bg-tr-surface"
                 x-transition:enter="transition ease-out duration-300"
                 x-transition:enter-start="opacity-0 transform scale-95"
                 x-transition:enter-end="opacity-100 transform scale-100">
                <h3 class="text-xl font-semibold text-tr-ink mb-6" x-text="showEditModal ? 'แก้ไข DNS Record' : 'เพิ่ม DNS Record'"></h3>

                <div class="space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">Type</label>
                        <select x-model="form.type" class="w-full rounded-lg border border-tr-field px-4 py-2 text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <option value="A">A</option>
                            <option value="AAAA">AAAA</option>
                            <option value="CNAME">CNAME</option>
                            <option value="TXT">TXT</option>
                            <option value="MX">MX</option>
                            <option value="NS">NS</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">Name</label>
                        <input type="text" x-model="form.name"
                               class="w-full rounded-lg border border-tr-field px-4 py-2 text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                               placeholder="subdomain หรือ @ สำหรับ root">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">Content</label>
                        <input type="text" x-model="form.content"
                               class="w-full rounded-lg border border-tr-field px-4 py-2 text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                               placeholder="IP address หรือ hostname">
                    </div>

                    <div x-show="form.type === 'MX'">
                        <label class="block text-sm font-medium text-tr-ink mb-1">Priority</label>
                        <input type="number" x-model="form.priority"
                               class="w-full rounded-lg border border-tr-field px-4 py-2 text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface"
                               placeholder="10">
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-tr-ink mb-1">TTL</label>
                        <select x-model="form.ttl" class="w-full rounded-lg border border-tr-field px-4 py-2 text-tr-ink focus:ring-2 focus:ring-tr-gold-line bg-tr-surface">
                            <option value="1">Auto</option>
                            <option value="60">1 minute</option>
                            <option value="300">5 minutes</option>
                            <option value="3600">1 hour</option>
                            <option value="86400">1 day</option>
                        </select>
                    </div>

                    <div class="flex items-center" x-show="['A', 'AAAA', 'CNAME'].includes(form.type)">
                        <input type="checkbox" x-model="form.proxied" id="proxied"
                               class="w-4 h-4 text-tr-warning border-tr-field rounded focus:ring-tr-gold-line focus:ring-2 bg-tr-sunken">
                        <label for="proxied" class="ml-2 text-sm font-medium text-tr-ink">
                            Proxied through Cloudflare
                        </label>
                    </div>
                </div>

                <div class="mt-6 flex justify-end space-x-3">
                    <button @click="closeModal()" class="px-4 py-2 text-tr-ink rounded-lg hover:bg-tr-sunken transition-colors bg-tr-sunken">
                        ยกเลิก
                    </button>
                    <button @click="saveRecord()"
                            :disabled="loading"
                            class="px-4 py-2 hover:bg-tr-primary-hover rounded-lg transition-colors disabled:opacity-50 bg-tr-primary text-tr-on-primary">
                        <span x-show="!loading" x-text="showEditModal ? 'บันทึก' : 'เพิ่ม'"></span>
                        <span x-show="loading">กำลังบันทึก...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Result Message -->
    <div x-show="message"
         x-transition
         :class="messageType === 'success' ? 'border-tr-success bg-tr-success-soft' : 'border-tr-danger bg-tr-danger-soft'"
         class="fixed bottom-4 right-4 max-w-sm border-l-4 p-4 rounded-xl z-50">
        <div class="flex items-center">
            <template x-if="messageType === 'success'">
                <svg class="w-5 h-5 text-tr-success mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                </svg>
            </template>
            <template x-if="messageType === 'error'">
                <svg class="w-5 h-5 text-tr-danger mr-2" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                </svg>
            </template>
            <span :class="messageType === 'success' ? 'text-tr-success' : 'text-tr-danger'" x-text="message"></span>
        </div>
    </div>
</div>

@push('scripts')
<script>
function dnsManager() {
    return {
        loading: false,
        showAddModal: false,
        showEditModal: false,
        editingId: null,
        message: '',
        messageType: 'success',
        form: {
            type: 'A',
            name: '',
            content: '',
            ttl: 1,
            proxied: false,
            priority: 10
        },

        showMessage(msg, type = 'success') {
            this.message = msg;
            this.messageType = type;
            setTimeout(() => {
                this.message = '';
            }, 5000);
        },

        closeModal() {
            this.showAddModal = false;
            this.showEditModal = false;
            this.editingId = null;
            this.form = { type: 'A', name: '', content: '', ttl: 1, proxied: false, priority: 10 };
        },

        editRecord(record) {
            this.form = {
                type: record.type,
                name: record.name,
                content: record.content,
                ttl: record.ttl,
                proxied: record.proxied || false,
                priority: record.priority || 10
            };
            this.editingId = record.id;
            this.showEditModal = true;
        },

        async saveRecord() {
            this.loading = true;
            const url = this.showEditModal
                ? '{{ route("admin.cloudflare.dns.update", ["recordId" => ":id"]) }}'.replace(':id', this.editingId)
                : '{{ route("admin.cloudflare.dns.create") }}';
            const method = this.showEditModal ? 'PUT' : 'POST';

            try {
                const response = await fetch(url, {
                    method: method,
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(this.form)
                });
                const data = await response.json();

                if (data.success) {
                    this.showMessage(data.message || 'สำเร็จ', 'success');
                    this.closeModal();
                    setTimeout(() => location.reload(), 1500);
                } else {
                    this.showMessage(data.message || 'เกิดข้อผิดพลาด', 'error');
                }
            } catch (error) {
                this.showMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.loading = false;
        },

        async deleteRecord(id, name) {
            if (!confirm(`คุณต้องการลบ DNS Record "${name}" ใช่หรือไม่?`)) return;

            this.loading = true;
            try {
                const response = await fetch('{{ route("admin.cloudflare.dns.delete", ["recordId" => ":id"]) }}'.replace(':id', id), {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });
                const data = await response.json();

                if (data.success) {
                    this.showMessage(data.message || 'ลบสำเร็จ', 'success');
                    setTimeout(() => location.reload(), 1500);
                } else {
                    this.showMessage(data.message || 'เกิดข้อผิดพลาด', 'error');
                }
            } catch (error) {
                this.showMessage('เกิดข้อผิดพลาดในการเชื่อมต่อ', 'error');
            }
            this.loading = false;
        }
    }
}
</script>
@endpush
@endsection
