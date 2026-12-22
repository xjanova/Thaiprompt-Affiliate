@extends('layouts.admin-v3')

@section('title', 'Rich Menu Management')

@section('content')
<div class="container-fluid">
    <div class="relative mb-8 overflow-hidden rounded-xl p-8 bg-tr-navy">
        <div class="relative flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-white mb-1">Rich Menu Management</h1>
                <p class="text-white/85">Create interactive menus for LINE chat</p>
            </div>
            <a href="{{ route('admin.line-bot.rich-menu.create') }}"
               class="px-6 py-3 text-tr-ink hover:glass-fusion transition tr-card">
                <i class="fas fa-plus mr-2"></i>New Rich Menu
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-6 p-4 rounded-xl border border-tr-success bg-tr-success-soft">
            <p class="text-tr-success"><i class="fas fa-check-circle mr-2"></i>{{ session('success') }}</p>
        </div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @forelse($richMenus as $menu)
            <div class="overflow-hidden tr-card">
                @if($menu->menu_image_url)
                    <img src="{{ $menu->menu_image_url }}" alt="{{ $menu->name }}" class="w-full h-48 object-cover">
                @else
                    <div class="w-full h-48 flex items-center justify-center bg-tr-raised">
                        <i class="fas fa-image text-4xl text-tr-gold-ink"></i>
                    </div>
                @endif

                <div class="p-6">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="text-lg font-bold text-tr-ink">{{ $menu->name }}</h3>
                        @if($menu->is_default)
                            <span class="px-3 py-1 text-tr-success rounded-full text-xs font-bold bg-tr-success-soft">
                                <i class="fas fa-check-circle mr-1"></i>Default
                            </span>
                        @endif
                    </div>

                    <p class="text-sm text-tr-muted mb-4">{{ $menu->chat_bar_text }}</p>

                    <div class="flex gap-2">
                        @if(!$menu->is_default)
                            <form method="POST" action="{{ route('admin.line-bot.rich-menu.set-default', $menu->id) }}" class="flex-1">
                                @csrf
                                <button type="submit" class="w-full px-4 py-2 text-tr-success rounded-xl hover:bg-tr-success-soft transition text-sm font-semibold bg-tr-success-soft">
                                    <i class="fas fa-star mr-1"></i>Set Default
                                </button>
                            </form>
                        @endif
                        <a href="{{ route('admin.line-bot.rich-menu.edit', $menu->id) }}"
                           class="flex-1 px-4 py-2 text-tr-gold-ink rounded-xl hover:bg-tr-raised transition text-sm font-semibold text-center bg-tr-raised">
                            <i class="fas fa-edit mr-1"></i>Edit
                        </a>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-span-3 p-12 text-center tr-card">
                <div class="w-24 h-24 rounded-full flex items-center justify-center mx-auto mb-6 bg-tr-raised">
                    <i class="fas fa-th-large text-tr-gold-ink text-4xl"></i>
                </div>
                <h3 class="text-2xl font-bold text-tr-ink mb-2">No Rich Menus Yet</h3>
                <p class="text-tr-muted mb-6">Create your first rich menu</p>
                <a href="{{ route('admin.line-bot.rich-menu.create') }}"
                   class="inline-block px-6 py-3 rounded-xl bg-tr-primary text-tr-on-primary">
                    <i class="fas fa-plus mr-2"></i>Create First Menu
                </a>
            </div>
        @endforelse
    </div>
</div>
@endsection
