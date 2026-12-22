<div class="rounded-lg shadow p-6 bg-tr-surface">
    <div class="flex items-start justify-between">
        <div class="flex-1">
            <!-- Release Header -->
            <div class="flex items-center gap-3 mb-3">
                <h3 class="text-xl font-bold text-tr-ink">{{ $release['tag_name'] }}</h3>

                <!-- Status Badges -->
                @if($release['draft'])
                    <span class="px-3 py-1 rounded-full text-xs font-bold text-tr-warning bg-tr-warning-soft">
                        📝 DRAFT
                    </span>
                @endif

                @if($release['prerelease'])
                    <span class="px-3 py-1 rounded-full text-xs font-bold text-tr-info bg-tr-info-soft">
                        ⚠️ PRE-RELEASE
                    </span>
                @endif

                @if(!$release['draft'] && !$release['prerelease'])
                    <span class="px-3 py-1 rounded-full text-xs font-bold text-tr-success bg-tr-success-soft">
                        ✅ OFFICIAL
                    </span>
                @endif
            </div>

            <!-- Release Name -->
            @if($release['name'] && $release['name'] !== $release['tag_name'])
                <p class="text-lg font-medium text-tr-ink mb-2">{{ $release['name'] }}</p>
            @endif

            <!-- Release Body/Changelog -->
            @if($release['body'])
                <div class="prose prose-sm max-w-none mb-4 text-tr-muted">
                    {{ Str::limit($release['body'], 300) }}
                </div>
            @endif

            <!-- Release Info -->
            <div class="flex items-center gap-6 text-sm text-tr-muted mb-4">
                <span>📅 {{ \Carbon\Carbon::parse($release['published_at'])->format('d M Y H:i') }}</span>
                <span>👤 {{ $release['author'] }}</span>
                <a href="{{ $release['html_url'] }}" target="_blank" class="text-tr-info hover:text-tr-info">
                    🔗 GitHub
                </a>
            </div>

            <!-- File Changes Section -->
            @if(isset($release['file_changes']) && $release['file_changes']['total'] > 0)
                <div x-data="{ showFiles: false }" class="border-t pt-4">
                    <button
                        @click="showFiles = !showFiles"
                        class="flex items-center gap-2 text-sm font-semibold text-tr-ink hover:text-tr-ink transition"
                    >
                        <svg x-show="!showFiles" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                        </svg>
                        <svg x-show="showFiles" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                        <span>📁 ไฟล์ที่เปลี่ยนแปลง ({{ $release['file_changes']['total'] }} ไฟล์)</span>

                        @if($release['file_changes']['blocked_count'] > 0)
                            <span class="px-2 py-1 rounded-full text-xs font-bold text-tr-danger bg-tr-danger-soft">
                                🚫 {{ $release['file_changes']['blocked_count'] }} ไฟล์ถูก Block
                            </span>
                        @endif

                        @if($release['file_changes']['sensitive_count'] > 0)
                            <span class="px-2 py-1 rounded-full text-xs font-bold text-tr-warning bg-tr-warning-soft">
                                ⚠️ {{ $release['file_changes']['sensitive_count'] }} ไฟล์ละเอียดอ่อน
                            </span>
                        @endif
                    </button>

                    <!-- File List -->
                    <div x-show="showFiles" x-collapse class="mt-4">
                        <!-- Warning Alert -->
                        @if($release['file_changes']['blocked_count'] > 0)
                            <div class="border-l-4 border-tr-danger p-4 mb-4 bg-tr-danger-soft">
                                <div class="flex items-start">
                                    <div class="flex-shrink-0">
                                        <svg class="h-5 w-5 text-tr-danger" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"/>
                                        </svg>
                                    </div>
                                    <div class="ml-3">
                                        <h3 class="text-sm font-bold text-tr-danger">⚠️ มีไฟล์ที่ไม่ควรหลุดไปฝั่ง Production!</h3>
                                        <p class="text-sm text-tr-danger mt-1">
                                            ไฟล์เหล่านี้ถูก Block โดย .gitattributes และจะไม่ปรากฏใน ZIP ที่ผู้ใช้ดาวน์โหลด
                                            <br>ตรวจสอบให้แน่ใจว่าไม่มีข้อมูลสำคัญหลุดไป!
                                        </p>
                                    </div>
                                </div>
                            </div>
                        @endif

                        <!-- Info about previous version -->
                        <p class="text-xs text-tr-muted mb-3">
                            📊 เปรียบเทียบกับ: <code class="px-2 py-1 rounded bg-tr-sunken">{{ $release['file_changes']['previous_tag'] }}</code>
                        </p>

                        <!-- File List Table -->
                        <div class="max-h-96 overflow-y-auto rounded-lg border bg-tr-sunken">
                            <table class="min-w-full divide-y divide-tr-line">
                                <thead class="sticky top-0 bg-tr-sunken">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-xs font-semibold text-tr-muted uppercase">Status</th>
                                        <th class="px-4 py-2 text-left text-xs font-semibold text-tr-muted uppercase">File Path</th>
                                        <th class="px-4 py-2 text-left text-xs font-semibold text-tr-muted uppercase">Category</th>
                                        <th class="px-4 py-2 text-left text-xs font-semibold text-tr-muted uppercase">Security</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-tr-line bg-tr-surface">
                                    @foreach($release['file_changes']['files'] as $file)
                                        <tr class="hover:bg-tr-sunken transition {{ $file['is_blocked'] ? 'bg-tr-danger-soft' : ($file['is_sensitive'] ? 'bg-tr-warning-soft' : '') }}">
                                            <!-- Status -->
                                            <td class="px-4 py-2 whitespace-nowrap">
                                                <span class="px-2 py-1 rounded text-xs font-medium {{ $file['status_code'] === 'A' ? 'text-tr-success bg-tr-success-soft' : '' }}
                                                    {{ $file['status_code'] === 'M' ? 'text-tr-info bg-tr-info-soft' : '' }}
                                                    {{ $file['status_code'] === 'D' ? 'text-tr-danger bg-tr-danger-soft' : '' }}
                                                    {{ !in_array($file['status_code'], ['A', 'M', 'D']) ? 'text-tr-ink bg-tr-sunken' : '' }}
                                                ">
                                                    {{ $file['status'] }}
                                                </span>
                                            </td>

                                            <!-- File Path -->
                                            <td class="px-4 py-2">
                                                <code class="text-xs {{ $file['is_blocked'] ? 'text-tr-danger font-bold' : 'text-tr-ink' }}">
                                                    {{ $file['path'] }}
                                                </code>
                                            </td>

                                            <!-- Category -->
                                            <td class="px-4 py-2 whitespace-nowrap text-xs text-tr-muted">
                                                {{ $file['category'] }}
                                            </td>

                                            <!-- Security Status -->
                                            <td class="px-4 py-2 whitespace-nowrap">
                                                @if($file['is_blocked'])
                                                    <span class="px-2 py-1 rounded text-xs font-bold text-tr-danger bg-tr-danger-soft">
                                                        🚫 BLOCKED
                                                    </span>
                                                @elseif($file['is_sensitive'])
                                                    <span class="px-2 py-1 rounded text-xs font-bold text-tr-warning bg-tr-warning-soft">
                                                        ⚠️ Sensitive
                                                    </span>
                                                @else
                                                    <span class="px-2 py-1 rounded text-xs font-medium text-tr-success bg-tr-success-soft">
                                                        ✅ Safe
                                                    </span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <!-- Legend -->
                        <div class="mt-4 p-3 rounded-lg bg-tr-info-soft">
                            <p class="text-xs font-semibold text-tr-info mb-2">📌 คำอธิบาย:</p>
                            <div class="grid grid-cols-2 gap-2 text-xs text-tr-info">
                                <div><span class="font-bold">🚫 BLOCKED:</span> ไฟล์จะไม่ถูกรวมใน production release (ตาม .gitattributes)</div>
                                <div><span class="font-bold">⚠️ Sensitive:</span> ไฟล์ละเอียดอ่อน ให้ตรวจสอบความปลอดภัย</div>
                                <div><span class="font-bold">✅ Safe:</span> ไฟล์ปลอดภัย จะถูกรวมใน production</div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <!-- Actions -->
        <div class="ml-6 flex flex-col gap-2">
            @if($release['draft'])
                <!-- Draft Actions -->
                <button
                    @click="publishRelease('{{ $release['tag_name'] }}')"
                    class="px-4 py-2 text-white rounded-lg hover:opacity-90 transition text-sm font-medium bg-tr-success-fill"
                >
                    ✅ Publish
                </button>
                <button
                    @click="deleteRelease('{{ $release['tag_name'] }}')"
                    class="px-4 py-2 text-white rounded-lg hover:opacity-90 transition text-sm font-medium bg-tr-danger-fill"
                >
                    🗑️ Delete
                </button>
            @else
                <!-- Published Release Actions -->
                <a
                    href="{{ $release['html_url'] }}"
                    target="_blank"
                    class="px-4 py-2 rounded-lg hover:bg-tr-primary-hover transition text-sm font-medium text-center bg-tr-primary text-tr-on-primary"
                >
                    👁️ View
                </a>
                <a
                    href="{{ $release['zipball_url'] }}"
                    class="px-4 py-2 rounded-lg hover:bg-tr-primary-hover transition text-sm font-medium text-center bg-tr-primary text-tr-on-primary"
                >
                    📥 Download
                </a>
                @if($type !== 'official')
                <button
                    @click="deleteRelease('{{ $release['tag_name'] }}')"
                    class="px-4 py-2 text-white rounded-lg hover:opacity-90 transition text-sm font-medium bg-tr-danger-fill"
                >
                    🗑️ Delete
                </button>
                @endif
            @endif
        </div>
    </div>
</div>
