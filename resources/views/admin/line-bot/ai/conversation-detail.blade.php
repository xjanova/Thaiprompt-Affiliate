@extends('layouts.admin-v3')

@section('title', 'รายละเอียดการสนทนา - LINE AI Bot')

@section('content')
<div class="" x-data="{
    showUserInfo: false,
    showSettings: false
}">
    <!-- Beautiful LINE-Themed Header -->
    <div class="mb-8 relative overflow-hidden rounded-xl from-[#00B900] via-[#00E600] to-[#00C900] p-8">
        <!-- Animated Background -->
        <div class="absolute inset-0 opacity-10">
            <div class="absolute top-0 left-0 w-96 h-96 rounded-full -translate-x-48 -translate-y-48 tr-card"></div>
            <div class="absolute bottom-0 right-0 w-96 h-96 rounded-full translate-x-48 translate-y-48 tr-card"></div>
        </div>

        <!-- Floating Chat Bubbles -->
        <div class="absolute inset-0 pointer-events-none overflow-hidden">
            <div class="absolute top-10 right-10 w-16 h-16 rounded-full animate-pulse tr-card"></div>
            <div class="absolute bottom-10 left-10 w-12 h-12 rounded-full animate-pulse tr-card" style="animation-delay: 0.5s"></div>
            <div class="absolute top-1/2 right-1/4 w-8 h-8 rounded-full animate-pulse tr-card" style="animation-delay: 0.3s"></div>
        </div>

        <div class="relative">
            <div class="flex items-start justify-between gap-4 mb-4">
                <div class="flex items-center gap-4 flex-1">
                    <div class="w-16 h-16 flex items-center justify-center tr-card">
                        <i class="fas fa-comments text-tr-ink text-3xl drop-shadow-lg"></i>
                    </div>
                    <div class="flex-1">
                        <h1 class="text-2xl font-bold text-tr-ink mb-2 drop-shadow-lg">💬 รายละเอียดการสนทนา</h1>
                        <p class="text-tr-muted text-lg font-medium">ประวัติการสนทนาและข้อมูลผู้ใช้งาน</p>
                    </div>
                </div>
                <a href="{{ route('admin.line-bot.ai.conversations') }}"
                   class="px-6 py-3 border-2 text-tr-ink hover:glass-fusion transition-all duration-300 font-bold flex items-center gap-2 tr-card">
                    <i class="fas fa-arrow-left"></i>
                    <span>กลับ</span>
                </a>
            </div>

            <!-- Conversation Stats -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <div class="px-4 py-3 tr-card">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-hashtag text-tr-ink text-xl"></i>
                        <div>
                            <p class="text-tr-muted text-xs font-semibold">ID</p>
                            <p class="text-tr-ink text-lg font-bold">#{{ $conversation->id }}</p>
                        </div>
                    </div>
                </div>
                <div class="px-4 py-3 tr-card">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-message text-tr-ink text-xl"></i>
                        <div>
                            <p class="text-tr-muted text-xs font-semibold">ข้อความทั้งหมด</p>
                            <p class="text-tr-ink text-lg font-bold">{{ $conversation->messages->count() }}</p>
                        </div>
                    </div>
                </div>
                <div class="px-4 py-3 tr-card">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-clock text-tr-ink text-xl"></i>
                        <div>
                            <p class="text-tr-muted text-xs font-semibold">เริ่มเมื่อ</p>
                            <p class="text-tr-ink text-sm font-bold">{{ $conversation->created_at->diffForHumans() }}</p>
                        </div>
                    </div>
                </div>
                <div class="px-4 py-3 tr-card">
                    <div class="flex items-center gap-3">
                        <div class="w-3 h-3 rounded-full {{ $conversation->status === 'active' ? 'animate-pulse bg-tr-success-fill' : 'bg-tr-border' }}"></div>
                        <div>
                            <p class="text-tr-muted text-xs font-semibold">สถานะ</p>
                            <p class="text-tr-ink text-lg font-bold capitalize">{{ $conversation->status }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Chat Messages (Main Content) -->
        <div class="lg:col-span-2">
            <div class="overflow-hidden tr-card">
                <!-- Chat Header -->
                <div class="px-6 py-4 border-b-2 border-tr-border bg-tr-raised">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 rounded-full from-[#00B900] to-[#00E600] flex items-center justify-center">
                                @if($conversation->user && $conversation->user->line_profile_image)
                                    <img src="{{ $conversation->user->line_profile_image }}"
                                         alt="{{ $conversation->user->line_display_name }}"
                                         class="w-full h-full rounded-full object-cover">
                                @else
                                    <i class="fas fa-user text-tr-ink text-lg"></i>
                                @endif
                            </div>
                            <div>
                                <h3 class="font-bold text-tr-ink text-lg">
                                    {{ $conversation->user->line_display_name ?? 'Unknown User' }}
                                </h3>
                                <p class="text-xs text-tr-muted">
                                    <i class="fas fa-robot mr-1"></i>{{ $conversation->aiSetting->name ?? 'N/A' }}
                                </p>
                            </div>
                        </div>
                        <span class="px-4 py-2 from-[#00B900] to-[#00E600] text-tr-ink rounded-full text-xs font-bold">
                            <i class="fas fa-comments mr-1"></i>{{ $conversation->messages->count() }} ข้อความ
                        </span>
                    </div>
                </div>

                <!-- Chat Messages Container -->
                <div class="p-6 space-y-6 max-h-[800px] overflow-y-auto bg-tr-raised">
                    @forelse($conversation->messages->sortBy('created_at') as $message)
                        @if($message->role === 'user')
                            <!-- User Message (Right Side - LINE Style) -->
                            <div class="flex items-end justify-end gap-3 animate-fade-in">
                                <div class="flex flex-col items-end max-w-[75%]">
                                    <div class="from-[#00B900] to-[#00E600] rounded-xl rounded-br-md px-6 py-4 transform transition-all duration-300">
                                        <p class="text-tr-ink text-base leading-relaxed break-words">{{ $message->content }}</p>
                                    </div>
                                    <div class="flex items-center gap-2 mt-2 text-xs text-tr-muted">
                                        <i class="fas fa-clock"></i>
                                        <span>{{ $message->created_at->format('H:i') }}</span>
                                        @if($message->tokens_used)
                                            <span class="px-2 py-0.5 rounded-full bg-tr-sunken">
                                                <i class="fas fa-coins text-xs"></i> {{ $message->tokens_used }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                                <div class="w-10 h-10 rounded-full from-[#00B900] to-[#00E600] flex items-center justify-center flex-shrink-0">
                                    @if($conversation->user && $conversation->user->line_profile_image)
                                        <img src="{{ $conversation->user->line_profile_image }}"
                                             alt="User"
                                             class="w-full h-full rounded-full object-cover">
                                    @else
                                        <i class="fas fa-user text-tr-ink"></i>
                                    @endif
                                </div>
                            </div>
                        @else
                            <!-- AI Response (Left Side) -->
                            <div class="flex items-end gap-3 animate-fade-in">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center flex-shrink-0 bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                    <i class="fas fa-robot text-tr-gold-ink"></i>
                                </div>
                                <div class="flex flex-col max-w-[75%]">
                                    <div class="border-2 rounded-bl-md px-6 py-4 transform transition-all duration-300 tr-card">
                                        <p class="text-tr-ink text-base leading-relaxed break-words">{{ $message->content }}</p>
                                    </div>
                                    <div class="flex items-center gap-2 mt-2 text-xs text-tr-muted">
                                        <i class="fas fa-robot"></i>
                                        <span>AI Response</span>
                                        <span>•</span>
                                        <i class="fas fa-clock"></i>
                                        <span>{{ $message->created_at->format('H:i') }}</span>
                                        @if($message->tokens_used)
                                            <span class="px-2 py-0.5 text-tr-gold-ink rounded-full bg-tr-raised">
                                                <i class="fas fa-coins text-xs"></i> {{ $message->tokens_used }}
                                            </span>
                                        @endif
                                        @if($message->response_time)
                                            <span class="px-2 py-0.5 text-tr-info rounded-full bg-tr-info-soft">
                                                <i class="fas fa-tachometer-alt text-xs"></i> {{ number_format($message->response_time, 2) }}s
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @endif
                    @empty
                        <!-- Empty State -->
                        <div class="text-center py-16">
                            <div class="w-24 h-24 rounded-full flex items-center justify-center mx-auto mb-4 bg-tr-sunken">
                                <i class="fas fa-comment-slash text-tr-muted text-4xl"></i>
                            </div>
                            <h3 class="text-xl font-bold text-tr-ink mb-2">ยังไม่มีข้อความ</h3>
                            <p class="text-tr-muted">การสนทนายังไม่เริ่มต้น</p>
                        </div>
                    @endforelse
                </div>

                <!-- Chat Footer Stats -->
                <div class="px-6 py-4 border-t-2 border-tr-border bg-tr-raised">
                    <div class="grid grid-cols-3 gap-4">
                        <div class="text-center">
                            <p class="text-xs text-tr-muted mb-1">รวม Tokens</p>
                            <p class="text-lg font-bold text-tr-ink">
                                <i class="fas fa-coins text-tr-warning mr-1"></i>{{ number_format($conversation->messages->sum('tokens_used')) }}
                            </p>
                        </div>
                        <div class="text-center">
                            <p class="text-xs text-tr-muted mb-1">เวลาเฉลี่ย</p>
                            <p class="text-lg font-bold text-tr-ink">
                                <i class="fas fa-clock text-tr-info mr-1"></i>{{ number_format($conversation->messages->where('role', 'assistant')->avg('response_time'), 2) }}s
                            </p>
                        </div>
                        <div class="text-center">
                            <p class="text-xs text-tr-muted mb-1">ระยะเวลา</p>
                            <p class="text-lg font-bold text-tr-ink">
                                <i class="fas fa-hourglass-half text-tr-gold-ink mr-1"></i>{{ $conversation->created_at->diffForHumans($conversation->updated_at, true) }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sidebar: User Info & AI Settings -->
        <div class="lg:col-span-1 space-y-6">
            <!-- User Information Card -->
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 bg-tr-navy">
                    <h3 class="text-xl font-bold text-white flex items-center gap-2">
                        <i class="fas fa-user-circle"></i>
                        ข้อมูลผู้ใช้
                    </h3>
                </div>
                <div class="p-6 space-y-4">
                    @if($conversation->user)
                        <div class="flex items-center gap-4 pb-4 border-b border-tr-border">
                            <div class="w-16 h-16 rounded-full from-[#00B900] to-[#00E600] flex items-center justify-center">
                                @if($conversation->user->line_profile_image)
                                    <img src="{{ $conversation->user->line_profile_image }}"
                                         alt="{{ $conversation->user->line_display_name }}"
                                         class="w-full h-full rounded-full object-cover">
                                @else
                                    <i class="fas fa-user text-tr-ink text-2xl"></i>
                                @endif
                            </div>
                            <div class="flex-1">
                                <h4 class="font-bold text-tr-ink text-lg">{{ $conversation->user->line_display_name }}</h4>
                                <p class="text-sm text-tr-muted">LINE User</p>
                            </div>
                        </div>

                        <div class="space-y-3">
                            <div class="flex items-center gap-3 p-3 rounded-xl bg-tr-sunken">
                                <i class="fas fa-id-badge text-tr-info"></i>
                                <div class="flex-1">
                                    <p class="text-xs text-tr-muted">LINE ID</p>
                                    <p class="font-mono text-sm text-tr-ink truncate">{{ $conversation->user->line_user_id }}</p>
                                </div>
                            </div>

                            @if($conversation->user->email)
                                <div class="flex items-center gap-3 p-3 rounded-xl bg-tr-sunken">
                                    <i class="fas fa-envelope text-tr-success"></i>
                                    <div class="flex-1">
                                        <p class="text-xs text-tr-muted">Email</p>
                                        <p class="text-sm text-tr-ink truncate">{{ $conversation->user->email }}</p>
                                    </div>
                                </div>
                            @endif

                            <div class="flex items-center gap-3 p-3 rounded-xl bg-tr-sunken">
                                <i class="fas fa-calendar text-tr-gold-ink"></i>
                                <div class="flex-1">
                                    <p class="text-xs text-tr-muted">สมาชิกเมื่อ</p>
                                    <p class="text-sm text-tr-ink">{{ $conversation->user->created_at->format('d/m/Y') }}</p>
                                </div>
                            </div>
                        </div>
                    @else
                        <div class="text-center py-8">
                            <i class="fas fa-user-slash text-tr-muted text-4xl mb-3"></i>
                            <p class="text-tr-muted">ไม่พบข้อมูลผู้ใช้</p>
                        </div>
                    @endif
                </div>
            </div>

            <!-- AI Settings Card -->
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 bg-tr-navy">
                    <h3 class="text-xl font-bold text-white flex items-center gap-2">
                        <i class="fas fa-robot"></i>
                        การตั้งค่า AI
                    </h3>
                </div>
                <div class="p-6 space-y-4">
                    @if($conversation->aiSetting)
                        <div class="space-y-3">
                            <div class="p-4 rounded-xl border-2 border-tr-gold-line bg-tr-raised">
                                <div class="flex items-center gap-3 mb-3">
                                    <div class="w-12 h-12 rounded-xl flex items-center justify-center bg-tr-raised border border-tr-gold-line text-tr-gold-ink">
                                        <i class="fas fa-brain text-tr-gold-ink text-xl"></i>
                                    </div>
                                    <div class="flex-1">
                                        <h4 class="font-bold text-tr-ink">{{ $conversation->aiSetting->name }}</h4>
                                        <p class="text-xs text-tr-muted font-semibold uppercase">{{ $conversation->aiSetting->provider }}</p>
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div class="p-3 rounded-xl border border-tr-info bg-tr-info-soft">
                                    <p class="text-xs text-tr-info mb-1"><i class="fas fa-microchip mr-1"></i>Model</p>
                                    <p class="text-sm font-bold text-tr-ink truncate">{{ $conversation->aiSetting->model }}</p>
                                </div>
                                <div class="p-3 rounded-xl border border-tr-success bg-tr-success-soft">
                                    <p class="text-xs text-tr-success mb-1"><i class="fas fa-thermometer-half mr-1"></i>Temp</p>
                                    <p class="text-sm font-bold text-tr-ink">{{ $conversation->aiSetting->temperature }}</p>
                                </div>
                            </div>

                            <div class="p-3 rounded-xl border border-tr-warning bg-tr-warning-soft">
                                <p class="text-xs text-tr-warning mb-1"><i class="fas fa-coins mr-1"></i>Max Tokens</p>
                                <p class="text-sm font-bold text-tr-ink">{{ number_format($conversation->aiSetting->max_tokens) }}</p>
                            </div>

                            @if($conversation->aiSetting->enable_conversation_history)
                                <div class="p-3 rounded-xl border border-tr-gold-line bg-tr-raised">
                                    <p class="text-xs text-tr-gold-ink mb-1"><i class="fas fa-history mr-1"></i>Memory Limit</p>
                                    <p class="text-sm font-bold text-tr-ink">{{ $conversation->aiSetting->conversation_memory_limit ?? 10 }} ข้อความ</p>
                                </div>
                            @endif
                        </div>
                    @else
                        <div class="text-center py-8">
                            <i class="fas fa-robot text-tr-muted text-4xl mb-3"></i>
                            <p class="text-tr-muted">ไม่พบการตั้งค่า AI</p>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Conversation Metadata -->
            <div class="overflow-hidden tr-card">
                <div class="px-6 py-4 bg-tr-navy">
                    <h3 class="text-xl font-bold text-white flex items-center gap-2">
                        <i class="fas fa-info-circle"></i>
                        ข้อมูลเพิ่มเติม
                    </h3>
                </div>
                <div class="p-6 space-y-3">
                    <div class="flex items-center justify-between p-3 rounded-xl bg-tr-sunken">
                        <span class="text-sm text-tr-muted">
                            <i class="fas fa-calendar-plus mr-2"></i>สร้างเมื่อ
                        </span>
                        <span class="text-sm font-bold text-tr-ink">
                            {{ $conversation->created_at->format('d/m/Y H:i') }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between p-3 rounded-xl bg-tr-sunken">
                        <span class="text-sm text-tr-muted">
                            <i class="fas fa-calendar-check mr-2"></i>อัพเดทล่าสุด
                        </span>
                        <span class="text-sm font-bold text-tr-ink">
                            {{ $conversation->updated_at->format('d/m/Y H:i') }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between p-3 rounded-xl bg-tr-sunken">
                        <span class="text-sm text-tr-muted">
                            <i class="fas fa-circle mr-2"></i>สถานะ
                        </span>
                        <span class="px-3 py-1 rounded-full text-xs font-bold {{ $conversation->status === 'active' ? 'text-tr-success bg-tr-success-soft' : 'text-tr-ink bg-tr-sunken' }}">
                            {{ ucfirst($conversation->status) }}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
@keyframes fade-in {
    from {
        opacity: 0;
        transform: translateY(10px);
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
@endsection
