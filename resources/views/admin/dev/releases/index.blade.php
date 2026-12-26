@extends('layouts.admin-royal')

@section('title', 'Developer Release Manager')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="devReleaseManager()">
    <x-royal.page-header title="Developer Release Manager" icon="fa-code-branch" sub="จัดการ Release และอนุมัติการปล่อยแพท (Developer Only)">
        <span class="px-3 py-2 rounded-lg text-sm font-semibold text-tr-danger bg-tr-danger-soft"><i class="fas fa-lock mr-1" aria-hidden="true"></i>Dev Mode: {{ $currentIp }}</span>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="เวอร์ชันปัจจุบัน" icon="fa-box" :value="$currentVersion ?: '-'" />
        @if($gitStatus)
        <x-royal.kpi label="Git Branch" icon="fa-code-branch" :value="$gitStatus['branch'] ?: '-'" :note="$gitStatus['has_changes'] ? 'มีไฟล์ที่ยังไม่ commit' : 'ไม่มีไฟล์ค้าง'" />
        @endif
        <x-royal.kpi label="Official" icon="fa-circle-check" tone="success" :value="number_format($officialReleases->count())" />
        <x-royal.kpi label="Draft / Pre-release" icon="fa-pen" tone="warning" :value="$draftReleases->count().' / '.$preReleases->count()" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 items-start">
        <x-royal.card title="สร้าง Release ใหม่" icon="fa-rocket">
            <form @submit.prevent="createRelease" class="space-y-3">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="tr-label">Version</label>
                        <input type="text" x-model="newRelease.version" placeholder="v1.2.0" class="tr-input" required>
                    </div>
                    <div>
                        <label class="tr-label">Type</label>
                        <select x-model="newRelease.type" class="tr-select" required>
                            <option value="patch">Patch (แก้บัค/ปรับปรุง)</option>
                            <option value="minor">Minor (ฟีเจอร์ใหม่)</option>
                            <option value="major">Major (เปลี่ยนแปลงใหญ่)</option>
                        </select>
                    </div>
                </div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" x-model="newRelease.is_draft" class="tr-check">
                    <span class="text-sm text-tr-ink">Create as Draft</span>
                </label>
                <div>
                    <label class="tr-label">Changelog (ภาษาไทยเท่านั้น)</label>
                    <textarea x-model="newRelease.changelog" rows="3" class="tr-textarea" placeholder="เช่น: เพิ่มระบบติดตามผลแบบเรียลไทม์ พร้อมกราฟสถิติแบบโต้ตอบและรองรับหลายสกุลเงิน" required></textarea>
                    <p class="text-xs mt-1 text-tr-muted">เน้นประโยชน์ที่ผู้ใช้ได้รับ ไม่ต้องระบุรายละเอียดเทคนิคหรือการแก้บัค</p>
                </div>
                <button type="submit" :disabled="creating" class="tr-btn tr-btn-primary"><span x-text="creating ? 'กำลังสร้าง...' : 'Create Release'">Create Release</span></button>
            </form>
            <div x-show="createMessage" x-cloak class="mt-3 p-3 rounded-lg text-sm" :class="createSuccess ? 'bg-tr-success-soft text-tr-success' : 'bg-tr-danger-soft text-tr-danger'" x-text="createMessage"></div>
        </x-royal.card>

        @if(!empty($recentCommits))
        <x-royal.card title="Commit ล่าสุด" icon="fa-clock-rotate-left">
            <button type="button" @click="refreshInfo" class="tr-btn mb-2" :disabled="refreshing"><i class="fas fa-rotate" aria-hidden="true"></i>Refresh</button>
            <div class="divide-y divide-tr-line max-h-96 overflow-y-auto">
                @foreach($recentCommits as $commit)
                <div class="py-2 flex items-start gap-3">
                    <code class="px-2 py-1 rounded text-xs font-mono bg-tr-sunken">{{ $commit['hash'] }}</code>
                    <div class="flex-1 min-w-0">
                        <p class="text-tr-ink break-words">{{ $commit['message'] }}</p>
                        <p class="text-xs text-tr-muted">{{ $commit['author'] }} • {{ $commit['time'] }}</p>
                    </div>
                </div>
                @endforeach
            </div>
        </x-royal.card>
        @endif
    </div>

    <div class="tr-tabs" role="tablist">
        <template x-for="tab in [['official', 'Official', {{ $officialReleases->count() }}], ['draft', 'Drafts', {{ $draftReleases->count() }}], ['prerelease', 'Pre-releases', {{ $preReleases->count() }}], ['all', 'All', {{ $allReleases->count() }}]]" :key="tab[0]">
            <button type="button" role="tab" class="tr-tab" :class="{ 'is-active': activeTab === tab[0] }" :aria-selected="activeTab === tab[0]" @click="activeTab = tab[0]" x-text="tab[1] + ' (' + tab[2] + ')'"></button>
        </template>
    </div>

    <div x-show="activeTab === 'official'" class="space-y-3">
        <p class="rounded-lg p-3 text-sm text-tr-success bg-tr-success-soft">Official Releases: เวอร์ชันที่ผู้ใช้เห็นในระบบอัพเดท</p>
        @forelse($officialReleases as $release)
            @include('admin.dev.releases.partials.release-card', ['release' => $release, 'type' => 'official'])
        @empty
            <div class="tr-card"><x-royal.empty icon="fa-box-open" title="ยังไม่มี Official Release" /></div>
        @endforelse
    </div>

    <div x-show="activeTab === 'draft'" class="space-y-3">
        <p class="rounded-lg p-3 text-sm text-tr-warning bg-tr-warning-soft">Draft Releases: ยังไม่เผยแพร่ ผู้ใช้ไม่เห็น ใช้สำหรับทดสอบก่อนปล่อย</p>
        @forelse($draftReleases as $release)
            @include('admin.dev.releases.partials.release-card', ['release' => $release, 'type' => 'draft'])
        @empty
            <div class="tr-card"><x-royal.empty icon="fa-box-open" title="ไม่มี Draft Release" /></div>
        @endforelse
    </div>

    <div x-show="activeTab === 'prerelease'" class="space-y-3">
        <p class="rounded-lg p-3 text-sm text-tr-info bg-tr-info-soft">Pre-releases: เวอร์ชันทดสอบ (beta, alpha) ผู้ใช้ไม่เห็น</p>
        @forelse($preReleases as $release)
            @include('admin.dev.releases.partials.release-card', ['release' => $release, 'type' => 'prerelease'])
        @empty
            <div class="tr-card"><x-royal.empty icon="fa-box-open" title="ไม่มี Pre-release" /></div>
        @endforelse
    </div>

    <div x-show="activeTab === 'all'" class="space-y-3">
        @forelse($allReleases as $release)
            @include('admin.dev.releases.partials.release-card', ['release' => $release, 'type' => 'all'])
        @empty
            <div class="tr-card"><x-royal.empty icon="fa-box-open" title="ไม่มี Release" /></div>
        @endforelse
    </div>
</div>

@push('scripts')
<script>
function devReleaseManager() {
    return {
        activeTab: 'official',
        creating: false,
        createSuccess: false,
        createMessage: '',
        refreshing: false,

        newRelease: {
            version: '',
            type: 'patch',
            changelog: '',
            is_draft: false
        },

        notify(type, message) {
            window.dispatchEvent(new CustomEvent('notify', { detail: { type, message } }));
        },

        async createRelease() {
            this.creating = true;
            this.createMessage = '';

            try {
                const response = await fetch('{{ route('admin.dev.releases.create') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify(this.newRelease)
                });

                const data = await response.json();

                this.createSuccess = data.success;
                this.createMessage = data.message;

                if (data.success) {
                    // Reset form
                    this.newRelease = {
                        version: '',
                        type: 'patch',
                        changelog: '',
                        is_draft: false
                    };

                    // Reload page after 2 seconds
                    setTimeout(() => window.location.reload(), 2000);
                }
            } catch (error) {
                this.createSuccess = false;
                this.createMessage = 'เกิดข้อผิดพลาด: ' + error.message;
            }

            this.creating = false;
        },

        async publishRelease(tag) {
            try {
                const response = await fetch(`/admin/dev/releases/${tag}/publish`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });

                const data = await response.json();

                if (data.success) {
                    this.notify('success', data.message);
                    window.location.reload();
                } else {
                    this.notify('error', 'เกิดข้อผิดพลาด: ' + data.message);
                }
            } catch (error) {
                this.notify('error', 'เกิดข้อผิดพลาด: ' + error.message);
            }
        },

        async deleteRelease(tag) {
            try {
                const response = await fetch(`/admin/dev/releases/${tag}/delete`, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    }
                });

                const data = await response.json();

                if (data.success) {
                    this.notify('success', data.message);
                    window.location.reload();
                } else {
                    this.notify('error', 'เกิดข้อผิดพลาด: ' + data.message);
                }
            } catch (error) {
                this.notify('error', 'เกิดข้อผิดพลาด: ' + error.message);
            }
        },

        async refreshInfo() {
            this.refreshing = true;

            try {
                const response = await fetch('{{ route('admin.dev.releases.realtime') }}');
                const data = await response.json();

                // Reload to show fresh data
                window.location.reload();
            } catch (error) {
                this.notify('error', 'เกิดข้อผิดพลาด: ' + error.message);
            }

            this.refreshing = false;
        }
    }
}
</script>
@endpush
@endsection
