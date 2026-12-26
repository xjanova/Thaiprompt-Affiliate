@extends('layouts.admin-royal')

@section('title', 'Cloudflare DNS Management')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="dnsManager()">
    <x-royal.page-header title="จัดการ DNS" icon="fa-server" sub="DNS Records ของ Cloudflare" :back="route('admin.cloudflare.index')">
        <button type="button" @click="showAddModal = true" :disabled="!{{ $isConfigured ? 'true' : 'false' }}" class="tr-btn tr-btn-primary">
            <i class="fas fa-plus" aria-hidden="true"></i>เพิ่ม DNS Record
        </button>
    </x-royal.page-header>

    @if(!$isConfigured)
    <div class="tr-alert is-warning">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <div>ยังไม่ได้ตั้งค่า Cloudflare API — <a href="{{ route('admin.cloudflare.settings') }}" class="underline font-medium">ไปหน้าตั้งค่า</a></div>
    </div>
    @endif

    <section class="tr-card">
        <div class="tr-card-h">
            <i class="fas fa-server" aria-hidden="true"></i>
            <h2>DNS Records</h2>
            <span class="tr-card-act text-sm text-tr-muted">{{ count($dnsRecords) }} รายการ</span>
        </div>
        <div class="p-3 md:p-4">
            <div class="tr-table-wrap">
                <div class="tr-table-wrap"><table class="tr-table">
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Name</th>
                        <th>Content</th>
                        <th>Proxy</th>
                        <th>TTL</th>
                        <th class="act">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($dnsRecords as $record)
                    <tr>
                        <td data-label="Type">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium @if($record['type'] === 'A') text-tr-success bg-tr-success-soft @elseif($record['type'] === 'AAAA') text-tr-info bg-tr-info-soft @elseif($record['type'] === 'CNAME') text-tr-gold-ink bg-tr-raised @elseif($record['type'] === 'MX') text-tr-warning bg-tr-warning-soft @elseif($record['type'] === 'TXT') text-tr-ink bg-tr-sunken @else text-tr-ink bg-tr-sunken @endif">
                                {{ $record['type'] }}
                            </span>
                        </td>
                        <td data-label="Name">
                            {{ $record['name'] }}
                        </td>
                        <td data-label="Content">
                            {{ $record['content'] }}
                        </td>
                        <td data-label="Proxy">
                            @if($record['proxied'] ?? false)
                                <span class="inline-flex items-center gap-1 text-tr-warning" title="ผ่าน Cloudflare"><i class="fas fa-cloud" aria-hidden="true"></i> Proxied
                                </span>
                            @else
                                <span class="text-tr-muted">DNS only</span>
                            @endif
                        </td>
                        <td data-label="TTL">
                            {{ $record['ttl'] == 1 ? 'Auto' : $record['ttl'] . 's' }}
                        </td>
                        <td class="act">
                            <div class="inline-flex gap-1">
                                <button type="button" @click="editRecord(@js($record))" class="tr-btn tr-btn-sm" title="แก้ไข" aria-label="แก้ไข"><i class="fas fa-pen" aria-hidden="true"></i></button>
                                <form @submit.prevent="deleteRecord(@js($record['id']), @js($record['name']))" data-confirm="{{ 'คุณต้องการลบ DNS Record «'.$record['name'].'» ใช่หรือไม่?' }}" data-confirm-title="ลบ DNS Record" data-confirm-ok="ลบ" data-confirm-tone="danger">
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ" aria-label="ลบ"><i class="fas fa-trash" aria-hidden="true"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="full">
                            <x-royal.empty icon="fa-server" title="ไม่พบ DNS Records" />
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
            </div>
        </div>
    </section>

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
            <div class="fixed inset-0 bg-black/50" @click="closeModal()"></div>

            <div class="tr-card relative max-w-lg w-full mx-auto p-5 md:p-6 text-left"
                 x-transition:enter="transition ease-out duration-300"
                 x-transition:enter-start="opacity-0 transform scale-95"
                 x-transition:enter-end="opacity-100 transform scale-100">
                <h3 class="text-xl font-semibold text-tr-ink mb-6" x-text="showEditModal ? 'แก้ไข DNS Record' : 'เพิ่ม DNS Record'"></h3>

                <div class="space-y-4">
                    <div>
                        <label class="tr-label">Type</label>
                        <select class="tr-select" x-model="form.type">
                            <option value="A">A</option>
                            <option value="AAAA">AAAA</option>
                            <option value="CNAME">CNAME</option>
                            <option value="TXT">TXT</option>
                            <option value="MX">MX</option>
                            <option value="NS">NS</option>
                            <option value="SRV">SRV</option>
                            <option value="CAA">CAA</option>
                        </select>
                    </div>

                    <div>
                        <label class="tr-label">Name</label>
                        <input class="tr-input" type="text" x-model="form.name"
                              
                               placeholder="subdomain หรือ @ สำหรับ root">
                    </div>

                    <div>
                        <label class="tr-label">Content</label>
                        <input class="tr-input" type="text" x-model="form.content"
                              
                               placeholder="IP address หรือ hostname">
                    </div>

                    <div x-show="form.type === 'MX'">
                        <label class="tr-label">Priority</label>
                        <input class="tr-input" type="number" x-model="form.priority"
                              
                               placeholder="10">
                    </div>

                    <div>
                        <label class="tr-label">TTL</label>
                        <select class="tr-select" x-model="form.ttl">
                            <option value="1">Auto</option>
                            <option value="60">1 minute</option>
                            <option value="300">5 minutes</option>
                            <option value="3600">1 hour</option>
                            <option value="86400">1 day</option>
                        </select>
                    </div>

                    <div class="flex items-center" x-show="['A', 'AAAA', 'CNAME'].includes(form.type)">
                        <input class="tr-check" type="checkbox" x-model="form.proxied" id="proxied"
                              >
                        <label for="proxied" class="ml-2 text-sm font-medium text-tr-ink">
                            Proxied through Cloudflare
                        </label>
                    </div>
                </div>

                <div class="mt-6 flex justify-end space-x-3">
                    <button type="button" @click="closeModal()" class="tr-btn">
                        ยกเลิก
                    </button>
                    <button type="button" @click="saveRecord()" :disabled="loading" class="tr-btn tr-btn-primary">
                        <span x-show="!loading" x-text="showEditModal ? 'บันทึก' : 'เพิ่ม'"></span>
                        <span x-show="loading">กำลังบันทึก...</span>
                    </button>
                </div>
            </div>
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
            window.dispatchEvent(new CustomEvent('notify', { detail: { type, message: msg } }));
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
