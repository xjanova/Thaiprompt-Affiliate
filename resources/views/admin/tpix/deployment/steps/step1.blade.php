@extends('admin.tpix.deployment._wizard-layout')

@section('step-content')
<div x-data="{
    checking: false,
    results: null,
    checkPrerequisites() {
        this.checking = true;
        fetch('{{ route('admin.tpix.deployment.api.check-prerequisites') }}')
            .then(res => res.json())
            .then(data => {
                this.results = data.data;
                this.checking = false;
            })
            .catch(err => {
                console.error(err);
                this.checking = false;
                window.dispatchEvent(new CustomEvent('notify', { detail: { type: 'error', message: 'เกิดข้อผิดพลาดในการตรวจสอบ' } }));
            });
    }
}" x-init="checkPrerequisites()">

    {{-- Header --}}
    <div class="mb-8">
        <h2 class="text-xl font-bold mb-2 text-tr-ink">
            Step 1: ตรวจสอบความพร้อม
        </h2>
        <p class="text-tr-muted">
            ระบบจะตรวจสอบความพร้อมของ RPC Node, Wallet, Services และ Environment อัตโนมัติ
        </p>
    </div>

    {{-- Loading State --}}
    <div x-show="checking" class="text-center py-12">
        <div class="inline-block animate-spin rounded-full h-16 w-16 border-t-4 border-b-4 border-tr-info mb-4"></div>
        <p class="text-tr-muted font-medium">กำลังตรวจสอบระบบ...</p>
    </div>

    {{-- Results --}}
    <div x-show="!checking && results" class="space-y-6">
        {{-- RPC Node --}}
        <div class="p-6 rounded-xl border-2 transition-colors duration-300"
             :class="results?.rpc_node?.passed ? 'border-tr-success bg-tr-success-soft' : 'border-tr-danger bg-tr-danger-soft'">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0">
                    <svg x-show="results?.rpc_node?.passed" class="w-8 h-8 text-tr-success" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <svg x-show="!results?.rpc_node?.passed" class="w-8 h-8 text-tr-danger" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <h3 class="text-lg font-semibold mb-2" :class="results?.rpc_node?.passed ? 'text-tr-success' : 'text-tr-danger'">
                        <i class="fas fa-globe text-tr-gold-ink mr-2" aria-hidden="true"></i>RPC Node Connection
                    </h3>
                    <p class="text-sm mb-2" :class="results?.rpc_node?.passed ? 'text-tr-success' : 'text-tr-danger'"
                       x-text="results?.rpc_node?.message"></p>
                    <template x-if="results?.rpc_node?.details">
                        <div class="text-xs space-y-1" :class="results?.rpc_node?.passed ? 'text-tr-success' : 'text-tr-danger'">
                            <div>Block Number: <strong x-text="results.rpc_node.details.block_number"></strong></div>
                            <div>Chain ID: <strong x-text="results.rpc_node.details.chain_id"></strong></div>
                            <div>RPC URL: <strong x-text="results.rpc_node.details.rpc_url"></strong></div>
                        </div>
                    </template>
                    <template x-if="!results?.rpc_node?.passed && results?.rpc_node?.solution">
                        <div class="mt-2 p-3 rounded-lg text-xs text-tr-warning bg-tr-warning-soft">
                            <i class="fas fa-lightbulb text-tr-gold-ink mr-2" aria-hidden="true"></i><strong>แนะนำ:</strong> <span x-text="results.rpc_node.solution"></span>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        {{-- Wallet --}}
        <div class="p-6 rounded-xl border-2 transition-colors duration-300"
             :class="results?.wallet?.passed ? 'border-tr-success bg-tr-success-soft' : 'border-tr-danger bg-tr-danger-soft'">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0">
                    <svg x-show="results?.wallet?.passed" class="w-8 h-8 text-tr-success" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <svg x-show="!results?.wallet?.passed" class="w-8 h-8 text-tr-danger" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <h3 class="text-lg font-semibold mb-2" :class="results?.wallet?.passed ? 'text-tr-success' : 'text-tr-danger'">
                        <i class="fas fa-wallet text-tr-gold-ink mr-2" aria-hidden="true"></i>Deployer Wallet
                    </h3>
                    <p class="text-sm mb-2" :class="results?.wallet?.passed ? 'text-tr-success' : 'text-tr-danger'"
                       x-text="results?.wallet?.message"></p>
                    <template x-if="results?.wallet?.details">
                        <div class="text-xs space-y-1" :class="results?.wallet?.passed ? 'text-tr-success' : 'text-tr-danger'">
                            <div>Address: <strong class="font-mono" x-text="results.wallet.details.address"></strong></div>
                            <div>Balance: <strong x-text="results.wallet.details.balance"></strong></div>
                        </div>
                    </template>
                    <template x-if="!results?.wallet?.passed && results?.wallet?.solution">
                        <div class="mt-2 p-3 rounded-lg text-xs text-tr-warning bg-tr-warning-soft">
                            <i class="fas fa-lightbulb text-tr-gold-ink mr-2" aria-hidden="true"></i><strong>แนะนำ:</strong> <span x-text="results.wallet.solution"></span>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        {{-- Services --}}
        <div class="p-6 rounded-xl border-2 transition-colors duration-300"
             :class="results?.services?.passed ? 'border-tr-success bg-tr-success-soft' : 'border-tr-danger bg-tr-danger-soft'">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0">
                    <svg x-show="results?.services?.passed" class="w-8 h-8 text-tr-success" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <svg x-show="!results?.services?.passed" class="w-8 h-8 text-tr-danger" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <h3 class="text-lg font-semibold mb-2" :class="results?.services?.passed ? 'text-tr-success' : 'text-tr-danger'">
                        <i class="fas fa-gear text-tr-gold-ink mr-2" aria-hidden="true"></i>Backend Services
                    </h3>
                    <p class="text-sm mb-3" :class="results?.services?.passed ? 'text-tr-success' : 'text-tr-danger'"
                       x-text="results?.services?.message"></p>
                    <template x-if="results?.services?.services">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-2">
                            <template x-for="(service, name) in results.services.services" :key="name">
                                <div class="p-2 rounded-lg text-xs"
                                     :class="service.running ? 'text-tr-success bg-tr-success-soft' : 'text-tr-danger bg-tr-danger-soft'">
                                    <div class="font-semibold capitalize" x-text="name"></div>
                                    <div x-text="service.message"></div>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        {{-- Environment --}}
        <div class="p-6 rounded-xl border-2 transition-colors duration-300"
             :class="results?.environment?.passed ? 'border-tr-success bg-tr-success-soft' : 'border-tr-danger bg-tr-danger-soft'">
            <div class="flex items-start gap-4">
                <div class="flex-shrink-0">
                    <svg x-show="results?.environment?.passed" class="w-8 h-8 text-tr-success" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                    </svg>
                    <svg x-show="!results?.environment?.passed" class="w-8 h-8 text-tr-danger" fill="currentColor" viewBox="0 0 20 20">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM8.707 7.293a1 1 0 00-1.414 1.414L8.586 10l-1.293 1.293a1 1 0 101.414 1.414L10 11.414l1.293 1.293a1 1 0 001.414-1.414L11.414 10l1.293-1.293a1 1 0 00-1.414-1.414L10 8.586 8.707 7.293z" clip-rule="evenodd"></path>
                    </svg>
                </div>
                <div class="flex-1">
                    <h3 class="text-lg font-semibold mb-2" :class="results?.environment?.passed ? 'text-tr-success' : 'text-tr-danger'">
                        <i class="fas fa-server text-tr-gold-ink mr-2" aria-hidden="true"></i>Environment
                    </h3>
                    <p class="text-sm mb-3" :class="results?.environment?.passed ? 'text-tr-success' : 'text-tr-danger'"
                       x-text="results?.environment?.message"></p>
                    <template x-if="results?.environment?.checks">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-2 text-xs">
                            <template x-for="(check, name) in results.environment.checks" :key="name">
                                <div class="p-2 rounded-lg"
                                     :class="check.passed ? 'text-tr-success bg-tr-success-soft' : 'text-tr-danger bg-tr-danger-soft'">
                                    <div class="font-semibold capitalize" x-text="name.replace('_', ' ')"></div>
                                    <div x-text="check.value || check.required || 'OK'"></div>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        {{-- Action Buttons --}}
        <form method="POST" action="{{ route('admin.tpix.deployment.step1.save', $config->slug) }}" class="flex gap-4 pt-6">
            @csrf

            <button type="button" @click="checkPrerequisites()"
                    class="px-6 py-3 text-tr-ink font-semibold rounded-xl hover:bg-tr-sunken transition flex items-center gap-2 bg-tr-sunken">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                </svg>
                ตรวจสอบอีกครั้ง
            </button>

            <button type="submit"
                    :disabled="!results?.all_passed"
                    class="flex-1 px-8 py-3 font-semibold rounded-xl transition-all duration-300 flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed bg-tr-primary text-tr-on-primary"
                    :class="results?.all_passed ? 'hover:shadow-xl hover:scale-105' : ''">
                ถัดไป: Token Configuration →
            </button>
        </form>

        {{-- Warning if not all passed --}}
        <div x-show="!results?.all_passed" class="p-4 border-l-4 border-tr-warning rounded-r-xl bg-tr-warning-soft">
            <p class="text-tr-warning text-sm">
                <i class="fas fa-triangle-exclamation text-tr-gold-ink mr-2" aria-hidden="true"></i><strong>กรุณาแก้ไขปัญหาก่อนดำเนินการต่อ</strong> - Prerequisites ต้องผ่านทั้งหมดก่อนจึงจะสามารถไปขั้นตอนถัดไปได้
            </p>
        </div>
    </div>

</div>
@endsection
