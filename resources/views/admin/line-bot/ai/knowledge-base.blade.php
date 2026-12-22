@extends('layouts.admin-v3')

@section('title', 'Knowledge Base Management')

@section('content')
<div class="container-fluid" x-data="{
    sourceType: 'text',
    showAddModal: false
}">
    <!-- Header -->
    <div class="mb-6">
        <div class="flex items-center gap-3 mb-2">
            <a href="{{ route('admin.line-bot.ai.index') }}" class="text-tr-muted hover:text-tr-ink">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div class="flex-1">
                <h1 class="text-2xl font-bold text-tr-ink">Knowledge Base Management</h1>
                <p class="text-sm text-tr-muted">
                    For: <span class="font-semibold text-tr-info">{{ $aiSetting->name }}</span>
                </p>
            </div>
            <button @click="showAddModal = true"
                    class="px-6 py-3 rounded-xl transition bg-tr-primary text-tr-on-primary">
                <i class="fas fa-plus mr-2"></i>Add Knowledge Base
            </button>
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

    <!-- Info Banner -->
    <div class="mb-6 p-6 border border-tr-info rounded-xl bg-tr-info-soft">
        <div class="flex items-start gap-4">
            <div class="w-12 h-12 rounded-xl flex items-center justify-center flex-shrink-0 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                <i class="fas fa-info-circle text-tr-gold-ink text-xl"></i>
            </div>
            <div>
                <h3 class="font-bold text-tr-info mb-2">What is Knowledge Base?</h3>
                <p class="text-sm text-tr-info">
                    Knowledge bases provide context and information to your AI. The AI will use this information to answer questions more accurately. You can add data from URLs, internal pages, uploaded files, or manual text input.
                </p>
            </div>
        </div>
    </div>

    <!-- Knowledge Base List -->
    <div class="grid grid-cols-1 gap-4">
        @forelse($knowledgeBases as $kb)
            <div class="overflow-hidden transition tr-card">
                <div class="p-6">
                    <div class="flex items-start gap-4">
                        <!-- Icon -->
                        <div class="w-12 h-12 rounded-xl flex items-center justify-center flex-shrink-0 @if($kb->type === 'url') bg-tr-info-soft @elseif($kb->type === 'internal') bg-tr-success-soft @elseif($kb->type === 'file') bg-tr-raised @else bg-tr-warning-soft @endif">
                            @if($kb->type === 'url')
                                <i class="fas fa-link text-tr-info text-xl"></i>
                            @elseif($kb->type === 'internal')
                                <i class="fas fa-home text-tr-success text-xl"></i>
                            @elseif($kb->type === 'file')
                                <i class="fas fa-file text-tr-gold-ink text-xl"></i>
                            @else
                                <i class="fas fa-keyboard text-tr-warning text-xl"></i>
                            @endif
                        </div>

                        <!-- Content -->
                        <div class="flex-1 min-w-0">
                            <div class="flex items-start justify-between mb-2">
                                <div class="flex-1">
                                    <div class="flex items-center gap-2 mb-1">
                                        <span class="px-3 py-1 rounded-full text-xs font-bold @if($kb->type === 'url') text-tr-info bg-tr-info-soft @elseif($kb->type === 'internal') text-tr-success bg-tr-success-soft @elseif($kb->type === 'file') text-tr-gold-ink bg-tr-raised @else text-tr-warning bg-tr-warning-soft @endif">
                                            {{ strtoupper($kb->type) }}
                                        </span>
                                        <span class="px-3 py-1 text-tr-ink rounded-full text-xs font-bold bg-tr-sunken">
                                            Priority: {{ $kb->priority }}
                                        </span>
                                        @if($kb->is_enabled)
                                            <span class="px-3 py-1 text-tr-success rounded-full text-xs font-bold bg-tr-success-soft">
                                                <i class="fas fa-check-circle mr-1"></i>Enabled
                                            </span>
                                        @else
                                            <span class="px-3 py-1 text-tr-muted rounded-full text-xs font-bold bg-tr-sunken">
                                                <i class="fas fa-pause-circle mr-1"></i>Disabled
                                            </span>
                                        @endif
                                    </div>

                                    @if($kb->type === 'url' || $kb->type === 'internal')
                                        <p class="text-sm text-tr-ink font-semibold mb-1">{{ $kb->source }}</p>
                                    @elseif($kb->type === 'file')
                                        <p class="text-sm text-tr-ink font-semibold mb-1">
                                            <i class="fas fa-file-alt mr-1"></i>{{ basename($kb->file_path) }}
                                        </p>
                                    @else
                                        <p class="text-sm text-tr-ink font-semibold mb-1">Manual Text Entry</p>
                                    @endif

                                    @if($kb->content)
                                        <p class="text-sm text-tr-muted line-clamp-2">{{ Str::limit($kb->content, 200) }}</p>
                                    @endif

                                    <div class="mt-2 flex items-center gap-4 text-xs text-tr-muted">
                                        <span><i class="fas fa-clock mr-1"></i>{{ $kb->created_at->diffForHumans() }}</span>
                                        @if($kb->last_synced_at)
                                            <span><i class="fas fa-sync-alt mr-1"></i>Synced {{ $kb->last_synced_at->diffForHumans() }}</span>
                                        @endif
                                    </div>
                                </div>

                                <!-- Actions -->
                                <div class="flex items-center gap-2 ml-4">
                                    @if($kb->type === 'url' || $kb->type === 'internal')
                                        <form method="POST" action="{{ route('admin.line-bot.ai.knowledge.sync', [$aiSetting->id, $kb->id]) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="px-3 py-2 text-tr-info rounded-xl hover:bg-tr-info-soft transition text-sm bg-tr-info-soft">
                                                <i class="fas fa-sync-alt"></i>
                                            </button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.line-bot.ai.knowledge.destroy', [$aiSetting->id, $kb->id]) }}"
                                          onsubmit="return confirm('Are you sure you want to delete this knowledge base?')" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-3 py-2 text-tr-danger rounded-xl hover:bg-tr-danger-soft transition text-sm bg-tr-danger-soft">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="p-12 text-center tr-card">
                <div class="w-24 h-24 rounded-full flex items-center justify-center mx-auto mb-6 bg-tr-info-soft">
                    <i class="fas fa-book text-tr-info text-4xl"></i>
                </div>
                <h3 class="text-2xl font-bold text-tr-ink mb-2">No Knowledge Bases Yet</h3>
                <p class="text-tr-muted mb-6">Add your first knowledge base to enhance AI responses</p>
                <button @click="showAddModal = true"
                        class="inline-block px-6 py-3 rounded-xl transition bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-plus mr-2"></i>Add Knowledge Base
                </button>
            </div>
        @endforelse
    </div>
</div>

<!-- Add Knowledge Base Modal -->
<div x-show="showAddModal"
     x-cloak
     @click.self="showAddModal = false"
     class="bg-black/50 fixed inset-0 backdrop-blur-sm z-50 flex items-center justify-center p-4">
    <div class="max-w-3xl w-full overflow-hidden transform transition-all tr-card">
        <div class="px-6 py-4 bg-tr-navy">
            <div class="flex items-center justify-between">
                <h3 class="text-xl font-bold text-white flex items-center">
                    <i class="fas fa-plus-circle mr-2"></i>Add Knowledge Base
                </h3>
                <button @click="showAddModal = false" class="text-white/80 hover:text-white transition">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.line-bot.ai.knowledge.store', $aiSetting->id) }}"
              enctype="multipart/form-data" class="p-6 space-y-4">
            @csrf

            <!-- Source Type Selection -->
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-3">
                    <i class="fas fa-layer-group text-tr-info mr-1"></i> Source Type
                </label>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
                    <button type="button" @click="sourceType = 'url'"
                            :class="sourceType === 'url' ? 'text-white bg-tr-info-fill' : 'text-tr-ink bg-tr-sunken'"
                            class="p-4 rounded-xl transition">
                        <i class="fas fa-link text-2xl mb-2"></i>
                        <p class="text-sm font-semibold">URL</p>
                    </button>
                    <button type="button" @click="sourceType = 'internal'"
                            :class="sourceType === 'internal' ? 'text-white bg-tr-success-fill' : 'text-tr-ink bg-tr-sunken'"
                            class="p-4 rounded-xl transition">
                        <i class="fas fa-home text-2xl mb-2"></i>
                        <p class="text-sm font-semibold">Internal</p>
                    </button>
                    <button type="button" @click="sourceType = 'file'"
                            :class="sourceType === 'file' ? 'text-white bg-tr-navy' : 'text-tr-ink bg-tr-sunken'"
                            class="p-4 rounded-xl transition">
                        <i class="fas fa-file text-2xl mb-2"></i>
                        <p class="text-sm font-semibold">File</p>
                    </button>
                    <button type="button" @click="sourceType = 'text'"
                            :class="sourceType === 'text' ? 'text-white bg-tr-warning-fill' : 'text-tr-ink bg-tr-sunken'"
                            class="p-4 rounded-xl transition">
                        <i class="fas fa-keyboard text-2xl mb-2"></i>
                        <p class="text-sm font-semibold">Text</p>
                    </button>
                </div>
                <input type="hidden" name="type" x-model="sourceType">
            </div>

            <!-- URL Source -->
            <div x-show="sourceType === 'url'" x-cloak>
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    <i class="fas fa-link text-tr-info mr-1"></i> URL
                </label>
                <input type="url" name="url"
                    class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all"
                    placeholder="https://example.com/documentation">
                <p class="text-xs text-tr-muted mt-1">The content will be fetched and indexed automatically</p>
            </div>

            <!-- Internal Source -->
            <div x-show="sourceType === 'internal'" x-cloak>
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    <i class="fas fa-home text-tr-success mr-1"></i> Internal Path
                </label>
                <input type="text" name="internal"
                    class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all"
                    placeholder="/about-us, /faq, /products">
                <p class="text-xs text-tr-muted mt-1">Relative path to page on your website</p>
            </div>

            <!-- File Upload -->
            <div x-show="sourceType === 'file'" x-cloak>
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    <i class="fas fa-upload text-tr-gold-ink mr-1"></i> Upload File
                </label>
                <input type="file" name="file" accept=".pdf,.txt,.docx,.csv"
                    class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all">
                <p class="text-xs text-tr-muted mt-1">Supported: PDF, TXT, DOCX, CSV (Max: 10MB)</p>
            </div>

            <!-- Text Input -->
            <div x-show="sourceType === 'text'" x-cloak>
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    <i class="fas fa-keyboard text-tr-warning mr-1"></i> Text Content
                </label>
                <textarea name="text" rows="8"
                    class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all"
                    placeholder="Enter your knowledge base content here..."></textarea>
                <p class="text-xs text-tr-muted mt-1">Manually enter the information you want the AI to know</p>
            </div>

            <!-- Priority -->
            <div>
                <label class="block text-sm font-semibold text-tr-ink mb-2">
                    <i class="fas fa-sort-amount-up text-tr-info mr-1"></i> Priority (1-10)
                </label>
                <input type="number" name="priority" value="5" min="1" max="10"
                    class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line focus:border-tr-gold-line transition-all">
                <p class="text-xs text-tr-muted mt-1">Higher priority sources are used first (1 = lowest, 10 = highest)</p>
            </div>

            <!-- Enable -->
            <div class="flex items-center gap-3">
                <input type="checkbox" name="is_enabled" value="1" checked id="kb-enabled"
                    class="w-5 h-5 text-tr-info border-tr-field rounded focus:ring-tr-gold-line">
                <label for="kb-enabled" class="text-sm font-semibold text-tr-ink">
                    Enable this knowledge base immediately
                </label>
            </div>

            <!-- Submit -->
            <div class="flex gap-3 pt-4">
                <button type="button" @click="showAddModal = false"
                        class="flex-1 px-4 py-3 text-tr-ink rounded-xl hover:bg-tr-sunken transition font-semibold bg-tr-sunken">
                    Cancel
                </button>
                <button type="submit"
                        class="flex-1 px-4 py-3 rounded-xl transition font-semibold bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-plus mr-2"></i>Add Knowledge Base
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

[x-cloak] {
    display: none !important;
}

.line-clamp-2 {
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
</style>

<script>
// Close modal on ESC
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        Alpine.store('showAddModal', false);
    }
});
</script>
@endsection
