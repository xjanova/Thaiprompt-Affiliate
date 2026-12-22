@extends('layouts.admin-v3')

@section('title', isset($richMenu) ? 'Edit Rich Menu' : 'Create Rich Menu')

@section('own-errors', '1')

@section('content')
<div class="container-fluid">
    <div class="mb-6">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.line-bot.rich-menu.index') }}" class="text-tr-muted hover:text-tr-ink">
                <i class="fas fa-arrow-left"></i>
            </a>
            <div>
                <h1 class="text-2xl font-bold text-tr-ink">
                    @isset($richMenu) Edit @else Create @endisset Rich Menu
                </h1>
                <p class="text-sm text-tr-muted">Design interactive menu for LINE chat</p>
            </div>
        </div>
    </div>

    @if($errors->any())
        <div class="mb-6 p-4 rounded-xl border border-tr-danger bg-tr-danger-soft">
            <ul class="list-disc list-inside text-sm text-tr-danger">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ isset($richMenu) ? route('admin.line-bot.rich-menu.update', $richMenu->id) : route('admin.line-bot.rich-menu.store') }}" enctype="multipart/form-data">
        @csrf
        @isset($richMenu) @method('PUT') @endisset

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 space-y-6">
                <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                    <h3 class="text-lg font-bold text-tr-ink mb-4">Menu Information</h3>

                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">Menu Name *</label>
                            <input type="text" name="name" value="{{ old('name', $richMenu->name ?? '') }}" required
                                class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">Chat Bar Text *</label>
                            <input type="text" name="chat_bar_text" value="{{ old('chat_bar_text', $richMenu->chat_bar_text ?? 'Menu') }}" required maxlength="14"
                                class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                            <p class="text-xs text-tr-muted mt-1">Text shown on chat bar (max 14 characters)</p>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">Menu Size</label>
                            <select name="size" class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line">
                                <option value="full" {{ old('size', $richMenu->size ?? 'full') === 'full' ? 'selected' : '' }}>Full (2500x1686px)</option>
                                <option value="half" {{ old('size', $richMenu->size ?? '') === 'half' ? 'selected' : '' }}>Half (2500x843px)</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-tr-ink mb-2">Menu Image *</label>
                            <input type="file" name="menu_image" accept="image/*"
                                class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line"
                                {{ isset($richMenu) ? '' : 'required' }}>
                            <p class="text-xs text-tr-muted mt-1">Upload menu template image (2500x1686px or 2500x843px)</p>
                            @isset($richMenu)
                                @if($richMenu->menu_image_url)
                                    <img src="{{ $richMenu->menu_image_url }}" alt="Current menu" class="mt-2 max-w-xs rounded-xl border">
                                @endif
                            @endisset
                        </div>
                    </div>
                </div>

                <div class="p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
                    <h3 class="text-lg font-bold text-tr-ink mb-4">Menu Structure (JSON)</h3>
                    <p class="text-sm text-tr-muted mb-4">
                        Define clickable areas and actions. Use
                        <a href="https://developers.line.biz/en/docs/messaging-api/using-rich-menus/" target="_blank" class="text-tr-gold-ink hover:underline">
                            LINE Rich Menu documentation
                        </a>
                        for reference.
                    </p>

                    <textarea name="menu_data" rows="15"
                        class="w-full px-4 py-3 border border-tr-field rounded-xl focus:ring-2 focus:ring-tr-gold-line font-mono text-sm"
                        placeholder='{"areas": [{"bounds": {...}, "action": {...}}]}'
                        required>{{ old('menu_data', isset($richMenu) ? json_encode($richMenu->menu_data, JSON_PRETTY_PRINT) : '') }}</textarea>
                </div>
            </div>

            <div class="lg:col-span-1">
                <div class="rounded-xl border border-tr-gold-line p-6 sticky top-6 bg-tr-raised">
                    <h3 class="font-bold text-tr-gold-ink mb-4">
                        <i class="fas fa-info-circle mr-2"></i>Rich Menu Guide
                    </h3>

                    <div class="space-y-3 text-sm text-tr-gold-ink">
                        <div class="p-3 tr-card">
                            <p class="font-semibold mb-1">Image Size:</p>
                            <p class="text-xs">Full: 2500×1686px</p>
                            <p class="text-xs">Half: 2500×843px</p>
                        </div>

                        <div class="p-3 tr-card">
                            <p class="font-semibold mb-1">Design Tools:</p>
                            <a href="https://www.figma.com/" target="_blank" class="text-xs text-tr-gold-ink hover:underline block">• Figma</a>
                            <a href="https://www.canva.com/" target="_blank" class="text-xs text-tr-gold-ink hover:underline block">• Canva</a>
                            <a href="https://www.photoshop.com/" target="_blank" class="text-xs text-tr-gold-ink hover:underline block">• Photoshop</a>
                        </div>

                        <div class="p-3 tr-card">
                            <p class="font-semibold mb-1">Action Types:</p>
                            <p class="text-xs">• postback</p>
                            <p class="text-xs">• message</p>
                            <p class="text-xs">• uri</p>
                            <p class="text-xs">• richmenuswitch</p>
                        </div>
                    </div>

                    <a href="https://developers.line.biz/en/docs/messaging-api/using-rich-menus/"
                       target="_blank"
                       class="mt-4 block w-full px-4 py-2 rounded-xl hover:bg-tr-primary-hover transition text-center text-sm bg-tr-primary text-tr-on-primary">
                        <i class="fas fa-book mr-2"></i>Full Documentation
                    </a>
                </div>
            </div>
        </div>

        <div class="mt-8 p-6 tr-card" hover:scale-105 transition-transform border border-white/20 dark:border-white/10>
            <div class="flex items-center justify-between">
                <a href="{{ route('admin.line-bot.rich-menu.index') }}" class="text-tr-muted hover:text-tr-ink text-sm">
                    <i class="fas fa-arrow-left mr-1"></i> Back to list
                </a>
                <button type="submit" class="px-8 py-3 rounded-xl transition font-bold bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-save mr-2"></i>
                    @isset($richMenu) Update @else Create @endisset Menu
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
