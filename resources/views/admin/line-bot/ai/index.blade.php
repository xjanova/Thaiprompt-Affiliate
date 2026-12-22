@extends('layouts.admin-v3')

@section('title', 'ตั้งค่าแชทบอท AI - LINE Official Account')

@section('content')
<div class="container-fluid">
    <!-- Premium Animated Header -->
    <div class="relative mb-8 overflow-hidden rounded-xl p-10 bg-tr-navy">
        <!-- Animated Background Pattern -->
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+PGRlZnM+PHBhdHRlcm4gaWQ9ImdyaWQiIHdpZHRoPSI2MCIgaGVpZ2h0PSI2MCIgcGF0dGVyblVuaXRzPSJ1c2VyU3BhY2VPblVzZSI+PHBhdGggZD0iTSAxMCAwIEwgMCAwIDAgMTAiIGZpbGw9Im5vbmUiIHN0cm9rZT0id2hpdGUiIHN0cm9rZS1vcGFjaXR5PSIwLjA1IiBzdHJva2Utd2lkdGg9IjEiLz48L3BhdHRlcm4+PC9kZWZzPjxyZWN0IHdpZHRoPSIxMDAlIiBoZWlnaHQ9IjEwMCUiIGZpbGw9InVybCgjZ3JpZCkiLz48L3N2Zz4=')] opacity-40"></div>

        <!-- Floating Particles Effect -->
        <div class="absolute inset-0">
            <div class="absolute top-10 left-10 w-2 h-2 rounded-full tr-card"></div>
            <div class="absolute top-20 right-20 w-3 h-3 rounded-full animate-pulse bg-tr-raised"></div>
            <div class="absolute bottom-10 left-1/3 w-2 h-2 rounded-full bg-tr-info-soft"></div>
        </div>

        <div class="relative flex items-center justify-between">
            <div class="flex-1">
                <div class="flex items-center gap-4 mb-3">
                    <div class="w-16 h-16 rounded-xl flex items-center justify-center border border-tr-border bg-tr-raised">
                        <svg class="w-10 h-10 text-tr-ink drop-shadow-lg" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z" />
                        </svg>
                    </div>
                    <div>
                        <h1 class="text-2xl font-bold text-white mb-2 drop-shadow-lg tracking-tight">🤖 ตั้งค่าแชทบอท AI</h1>
                        <p class="text-white/85 text-lg font-medium">ควบคุมและปรับแต่ง AI เพื่อตอบคำถามลูกค้าอัตโนมัติ</p>
                        <div class="flex items-center gap-4 mt-2">
                            <span class="text-xs px-3 py-1 rounded-full text-tr-ink font-semibold tr-card">
                                OpenAI • DeepSeek • Claude • Gemini
                            </span>
                        </div>
                    </div>
                </div>
            </div>
            <div class="flex gap-3">
                <a href="{{ route('admin.line-bot.ai.conversations') }}"
                   class="px-6 py-3 text-tr-ink hover:glass-fusion transition-all duration-300 transform flex items-center gap-2 tr-card">
                    <i class="fas fa-comments"></i>
                    <span class="font-semibold">บทสนทนา</span>
                </a>
                <a href="{{ route('admin.line-bot.ai.create') }}"
                   class="px-8 py-3 text-tr-gold-ink rounded-xl transition-all duration-300 transform font-bold flex items-center gap-2 bg-tr-raised">
                    <i class="fas fa-plus-circle"></i>
                    <span>เพิ่ม AI ใหม่</span>
                </a>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-6 p-4 rounded-xl border border-tr-success animate-fade-in bg-tr-success-soft">
            <div class="flex items-center">
                <div class="w-10 h-10 rounded-full flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-check text-tr-gold-ink"></i>
                </div>
                <div class="flex-1">
                    <p class="font-semibold text-tr-success">Success!</p>
                    <p class="text-sm text-tr-success">{{ session('success') }}</p>
                </div>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="mb-6 p-4 rounded-xl border border-tr-danger animate-fade-in bg-tr-danger-soft">
            <div class="flex items-center">
                <div class="w-10 h-10 rounded-full flex items-center justify-center mr-3 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                    <i class="fas fa-exclamation-circle text-tr-gold-ink"></i>
                </div>
                <div class="flex-1">
                    <p class="font-semibold text-tr-danger">Error!</p>
                    <p class="text-sm text-tr-danger">{{ session('error') }}</p>
                </div>
            </div>
        </div>
    @endif

    <!-- Statistics Cards -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
        <div style="background: var(--arrow-x-primary-gradient)" class="rounded-xl p-6 text-tr-ink transition-all transform">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium mb-1">การตั้งค่า AI ทั้งหมด</p>
                    <h3 class="text-3xl font-bold">{{ $aiSettings->count() }}</h3>
                </div>
                <div class="w-14 h-14 flex items-center justify-center tr-card">
                    <i class="fas fa-robot text-2xl"></i>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 text-white transition-all transform bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium mb-1">AI ที่เปิดใช้งาน</p>
                    <h3 class="text-3xl font-bold">{{ $aiSettings->where('is_active', true)->count() }}</h3>
                </div>
                <div class="w-14 h-14 flex items-center justify-center tr-card">
                    <i class="fas fa-check-circle text-2xl"></i>
                </div>
            </div>
        </div>

        <div style="background: var(--arrow-x-accent-gradient)" class="rounded-xl p-6 text-tr-ink transition-all transform">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium mb-1">ฐานความรู้</p>
                    <h3 class="text-3xl font-bold">{{ $aiSettings->sum(fn($s) => $s->knowledgeBases->count()) }}</h3>
                </div>
                <div class="w-14 h-14 flex items-center justify-center tr-card">
                    <i class="fas fa-book text-2xl"></i>
                </div>
            </div>
        </div>

        <div class="rounded-xl p-6 text-white transition-all transform bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium mb-1">บทสนทนาวันนี้</p>
                    <h3 class="text-3xl font-bold">0</h3>
                </div>
                <div class="w-14 h-14 flex items-center justify-center tr-card">
                    <i class="fas fa-comments text-2xl"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- AI Settings Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($aiSettings as $setting)
            <div class="group border-2 overflow-hidden hover:border-tr-gold-line transition-all duration-500 transform tr-card">
                <!-- Premium Header with Provider Badge -->
                <div class="relative @if($setting->provider === 'openai')  @elseif($setting->provider === 'deepseek')  @elseif($setting->provider === 'anthropic')  @elseif($setting->provider === 'gemini')  @else  @endif px-6 py-5 overflow-hidden">

                    <!-- Animated Background -->
                    <div class="absolute inset-0 tr-card"></div>
                    <div class="absolute top-0 right-0 w-32 h-32 rounded-full -mr-16 -mt-16 tr-card"></div>

                    <div class="relative flex items-center justify-between">
                        <div class="flex items-center gap-3 flex-1">
                            <div class="w-12 h-12 flex items-center justify-center transition-transform tr-card">
                                @if($setting->provider === 'openai')
                                    <i class="fas fa-brain text-tr-ink text-xl"></i>
                                @elseif($setting->provider === 'deepseek')
                                    <i class="fas fa-search text-tr-ink text-xl"></i>
                                @elseif($setting->provider === 'anthropic')
                                    <i class="fas fa-robot text-tr-ink text-xl"></i>
                                @elseif($setting->provider === 'gemini')
                                    <i class="fas fa-gem text-tr-ink text-xl"></i>
                                @else
                                    <i class="fas fa-cog text-tr-ink text-xl"></i>
                                @endif
                            </div>
                            <div class="flex-1 min-w-0">
                                <h3 class="text-lg font-bold text-white truncate">{{ $setting->name }}</h3>
                                <p class="text-xs text-white/90 font-semibold tracking-wide">{{ strtoupper($setting->provider) }}</p>
                            </div>
                        </div>
                        @if($setting->is_active)
                            <span class="px-3 py-1.5 rounded-full text-xs font-bold text-tr-ink flex items-center gap-1 tr-card">
                                <span class="w-2 h-2 rounded-full animate-pulse bg-tr-success-fill"></span>
                                Active
                            </span>
                        @else
                            <span class="px-3 py-1 rounded-full text-xs font-semibold text-tr-muted tr-card">
                                Inactive
                            </span>
                        @endif
                    </div>
                </div>

                <!-- Content -->
                <div class="p-6 space-y-5">
                    <!-- Model Info with Premium Design -->
                    <div class="space-y-3">
                        <div class="flex items-center justify-between p-3 rounded-xl border border-tr-border group-hover:border-tr-gold-line transition-colors bg-tr-raised">
                            <div class="flex items-center gap-2">
                                <div class="w-8 h-8 rounded-xl flex items-center justify-center bg-tr-raised">
                                    <i class="fas fa-microchip text-tr-gold-ink text-sm"></i>
                                </div>
                                <span class="text-xs font-medium text-tr-muted">Model</span>
                            </div>
                            <span class="font-bold text-sm text-tr-ink px-3 py-1 shadow-sm tr-card">{{ $setting->model }}</span>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="p-3 rounded-xl border border-tr-info bg-tr-info-soft">
                                <div class="flex items-center gap-2 mb-1">
                                    <i class="fas fa-thermometer-half text-tr-info text-xs"></i>
                                    <span class="text-[10px] font-medium text-tr-info uppercase tracking-wide">Temp</span>
                                </div>
                                <p class="text-xl font-bold text-tr-info">{{ $setting->temperature }}</p>
                            </div>

                            <div class="p-3 rounded-xl border border-tr-success bg-tr-success-soft">
                                <div class="flex items-center gap-2 mb-1">
                                    <i class="fas fa-coins text-tr-success text-xs"></i>
                                    <span class="text-[10px] font-medium text-tr-success uppercase tracking-wide">Tokens</span>
                                </div>
                                <p class="text-xl font-bold text-tr-success">{{ number_format($setting->max_tokens) }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Knowledge Base & Memory Status -->
                    <div class="flex gap-3">
                        <div class="flex-1 p-3 rounded-xl border border-tr-gold-line bg-tr-raised">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <i class="fas fa-book text-tr-gold-ink"></i>
                                    <span class="text-xs font-medium text-tr-gold-ink">Knowledge</span>
                                </div>
                                <span class="px-2.5 py-1 text-white rounded-xl text-xs font-bold bg-tr-navy">
                                    {{ $setting->knowledgeBases->count() }}
                                </span>
                            </div>
                        </div>

                        <div class="flex-1 p-3 rounded-xl border border-tr-warning bg-tr-warning-soft">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <i class="fas fa-history text-tr-warning"></i>
                                    <span class="text-xs font-medium text-tr-warning">Memory</span>
                                </div>
                                <span class="px-2.5 py-1 text-white rounded-xl text-xs font-bold bg-tr-warning-fill">
                                    {{ $setting->conversation_memory_limit ?? 10 }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- API Key Status -->
                    <div class="p-3 rounded-xl border border-tr-border bg-tr-raised">
                        <div class="flex items-center gap-2">
                            <i class="fas fa-key text-tr-muted text-sm"></i>
                            <span class="font-mono text-xs text-tr-ink">{{ $setting->getMaskedApiKey() }}</span>
                        </div>
                    </div>

                    <!-- Premium Action Buttons -->
                    <div class="pt-2 space-y-2">
                        <div class="grid grid-cols-2 gap-2">
                            <a href="{{ route('admin.line-bot.ai.knowledge.index', $setting->id) }}"
                               class="px-4 py-2.5 rounded-xl transition-all text-center text-sm font-bold transform flex items-center justify-center gap-2 bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-book"></i>
                                <span>Knowledge</span>
                            </a>
                            <button onclick="testAi({{ $setting->id }})"
                                    class="px-4 py-2.5 rounded-xl transition-all text-center text-sm font-bold transform flex items-center justify-center gap-2 bg-tr-primary text-tr-on-primary">
                                <i class="fas fa-vial"></i>
                                <span>Test</span>
                            </button>
                        </div>
                        <a href="{{ route('admin.line-recruitment.settings') }}"
                           class="block w-full px-4 py-2.5 text-white rounded-xl transition-all text-center text-sm font-bold transform flex items-center justify-center gap-2 bg-tr-success-fill">
                            <i class="fas fa-cog"></i>
                            <span>ตั้งค่าระบบรับสมัคร</span>
                        </a>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-span-3">
                <div class="p-12 text-center tr-card">
                    <div class="w-24 h-24 rounded-full flex items-center justify-center mx-auto mb-6 bg-tr-raised">
                        <i class="fas fa-robot text-tr-gold-ink text-4xl"></i>
                    </div>
                    <h3 class="text-2xl font-bold text-tr-ink mb-2">No AI Settings Yet</h3>
                    <p class="text-tr-muted mb-6">Get started by creating your first AI configuration</p>
                    <a href="{{ route('admin.line-bot.ai.create') }}"
                       class="inline-block px-6 py-3 rounded-xl transition bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-plus mr-2"></i>Create First AI Setting
                    </a>
                </div>
            </div>
        @endforelse
    </div>
</div>

<!-- Test AI Modal -->
<div id="testModal" class="bg-black/50 fixed inset-0 backdrop-blur-sm z-50 hidden items-center justify-center p-4">
    <div class="max-w-2xl w-full overflow-hidden transform transition-all tr-card" x-data="{ testing: false, result: '', error: '' }">
        <div class="px-6 py-4 bg-tr-navy">
            <div class="flex items-center justify-between">
                <h3 class="text-xl font-bold text-white flex items-center">
                    <i class="fas fa-vial mr-2"></i>Test AI Connection
                </h3>
                <button onclick="closeTestModal()" class="text-white/80 hover:text-white transition">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
        </div>

        <form onsubmit="return submitTest(event)" class="p-6 space-y-4">
            <input type="hidden" id="test-ai-id" name="ai_id">

            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    <i class="fas fa-comment text-tr-gold-ink mr-1"></i> Test Message
                </label>
                <textarea id="test-message" name="message" rows="3" required
                    class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all"
                    placeholder="Hello! Please introduce yourself.">Hello! Please introduce yourself.</textarea>
                <p class="text-xs text-tr-muted mt-1">The AI will respond to this message</p>
            </div>

            <!-- Result Area -->
            <div id="test-result-area" class="hidden">
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    <i class="fas fa-robot text-tr-success mr-1"></i> AI Response
                </label>
                <div class="p-4 border border-tr-success rounded-xl bg-tr-success-soft">
                    <p id="test-result" class="text-sm text-tr-ink whitespace-pre-wrap"></p>
                </div>
            </div>

            <!-- Error Area -->
            <div id="test-error-area" class="hidden">
                <div class="p-4 border border-tr-danger rounded-xl bg-tr-danger-soft">
                    <div class="flex items-start gap-2">
                        <i class="fas fa-exclamation-circle text-tr-danger mt-0.5"></i>
                        <p id="test-error" class="text-sm text-tr-danger"></p>
                    </div>
                </div>
            </div>

            <!-- Loading State -->
            <div id="test-loading" class="hidden text-center py-4">
                <div class="inline-block animate-spin rounded-full h-8 w-8 border-b-2 border-tr-gold-line mb-2"></div>
                <p class="text-sm text-tr-muted">Testing AI connection...</p>
            </div>

            <div class="flex gap-3 pt-4">
                <button type="button" onclick="closeTestModal()"
                        class="flex-1 px-4 py-3 text-tr-ink rounded-xl hover:bg-tr-sunken transition font-semibold bg-tr-sunken">
                    Close
                </button>
                <button type="submit" id="test-submit-btn"
                        class="flex-1 px-4 py-3 rounded-xl transition font-semibold bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-vial mr-2"></i>Run Test
                </button>
            </div>
        </form>
    </div>
</div>

<style>
@keyframes fade-in {
    from {
        opacity: 0;
        transform: translateY(-10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.animate-fade-in {
    animation: fade-in 0.3s ease-out;
}
</style>

<script>
let currentTestId = null;

function testAi(aiId) {
    currentTestId = aiId;
    document.getElementById('test-ai-id').value = aiId;
    document.getElementById('test-result-area').classList.add('hidden');
    document.getElementById('test-error-area').classList.add('hidden');
    document.getElementById('testModal').classList.remove('hidden');
    document.getElementById('testModal').classList.add('flex');
}

function closeTestModal() {
    document.getElementById('testModal').classList.add('hidden');
    document.getElementById('testModal').classList.remove('flex');
}

function submitTest(event) {
    event.preventDefault();

    const aiId = document.getElementById('test-ai-id').value;
    const message = document.getElementById('test-message').value;

    // Show loading
    document.getElementById('test-loading').classList.remove('hidden');
    document.getElementById('test-submit-btn').disabled = true;
    document.getElementById('test-result-area').classList.add('hidden');
    document.getElementById('test-error-area').classList.add('hidden');

    // Make request
    fetch(`/admin/line-bot/ai/${aiId}/test`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content')
        },
        body: JSON.stringify({ message })
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById('test-loading').classList.add('hidden');
        document.getElementById('test-submit-btn').disabled = false;

        if (data.success) {
            document.getElementById('test-result').textContent = data.response;
            document.getElementById('test-result-area').classList.remove('hidden');
        } else {
            document.getElementById('test-error').textContent = data.message || 'Test failed';
            document.getElementById('test-error-area').classList.remove('hidden');
        }
    })
    .catch(error => {
        document.getElementById('test-loading').classList.add('hidden');
        document.getElementById('test-submit-btn').disabled = false;
        document.getElementById('test-error').textContent = 'Network error: ' + error.message;
        document.getElementById('test-error-area').classList.remove('hidden');
    });

    return false;
}

// Close modal on ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeTestModal();
    }
});
</script>
@endsection
