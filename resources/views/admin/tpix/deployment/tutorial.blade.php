@extends('layouts.admin-royal')

@section('title', 'TPIX Blockchain Deployment Tutorial')

@push('styles')
<style>
    /* โค้ด Syntax Highlighting */
    .code-block {
        background: #1e1e2e;
        border-radius: 12px;
        overflow: hidden;
        position: relative;
    }
    .code-block::before {
        content: '';
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        height: 40px;
        background: rgba(255,255,255,0.05);
        border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    .code-header {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 10px 16px;
        position: relative;
        z-index: 1;
    }
    .code-dot {
        width: 12px;
        height: 12px;
        border-radius: 50%;
    }
    .code-content {
        padding: 16px;
        overflow-x: auto;
        font-family: 'JetBrains Mono', 'Fira Code', monospace;
        font-size: 13px;
        line-height: 1.6;
    }
    .code-content pre {
        margin: 0;
        color: #e4e4e7;
    }
    /* Syntax colors */
    .keyword { color: #c678dd; }
    .string { color: #98c379; }
    .number { color: #d19a66; }
    .comment { color: #5c6370; font-style: italic; }
    .function { color: #61afef; }
    .variable { color: #e5c07b; }
    .type { color: #56b6c2; }

    /* Timeline */
    .timeline-step {
        position: relative;
        padding-left: 3rem;
    }
    .timeline-step::before {
        content: '';
        position: absolute;
        left: 15px;
        top: 40px;
        bottom: -20px;
        width: 2px;
        background: var(--tr-line);
    }
    .timeline-step:last-child::before {
        display: none;
    }
    .timeline-dot {
        position: absolute;
        left: 0;
        top: 0;
        width: 32px;
        height: 32px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: bold;
        color: white;
        z-index: 1;
    }
</style>
@endpush

@section('content')
<div x-data="{
    activeSection: 'overview',
    copiedCode: null,
    copyCode(code, id) {
        navigator.clipboard.writeText(code);
        this.copiedCode = id;
        setTimeout(() => this.copiedCode = null, 2000);
    }
}" class="">

    <x-royal.page-header title="คู่มือ TPIX Blockchain Deployment" icon="fa-book-open" sub="คู่มือการ Deploy TPIX สู่ Blockchain จริง พร้อม Source Code และคำอธิบายภาษาไทยทุกขั้นตอน" :back="route('admin.tpix.deployment.index')">
        <a href="#step1" class="tr-btn"><i class="fas fa-book-open" aria-hidden="true"></i>อ่าน Tutorial</a>
        <a href="{{ route('admin.tpix.deployment.index') }}" class="tr-btn tr-btn-primary"><i class="fas fa-screwdriver-wrench" aria-hidden="true"></i>เริ่ม Deploy จริง</a>
    </x-royal.page-header>

    <div class="pt-5">
        {{-- Navigation Tabs --}}
        <div class="mb-6">
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-2 p-2 rounded-xl bg-tr-surface border border-tr-border">
                <button @click="activeSection = 'overview'"
                        :class="activeSection === 'overview' ? 'bg-tr-primary text-tr-on-primary' : 'text-tr-muted hover:bg-tr-sunken'"
                        class="flex-1 px-6 py-3 rounded-xl font-semibold transition-all">
                    <i class="fas fa-clipboard-list mr-2" aria-hidden="true"></i>ภาพรวม
                </button>
                <button @click="activeSection = 'contracts'"
                        :class="activeSection === 'contracts' ? 'bg-tr-primary text-tr-on-primary' : 'text-tr-muted hover:bg-tr-sunken'"
                        class="flex-1 px-6 py-3 rounded-xl font-semibold transition-all">
                    <i class="fas fa-file-lines mr-2" aria-hidden="true"></i>Smart Contracts
                </button>
                <button @click="activeSection = 'deployment'"
                        :class="activeSection === 'deployment' ? 'bg-tr-primary text-tr-on-primary' : 'text-tr-muted hover:bg-tr-sunken'"
                        class="flex-1 px-6 py-3 rounded-xl font-semibold transition-all">
                    <i class="fas fa-rocket mr-2" aria-hidden="true"></i>การ Deploy
                </button>
                <button @click="activeSection = 'integration'"
                        :class="activeSection === 'integration' ? 'bg-tr-primary text-tr-on-primary' : 'text-tr-muted hover:bg-tr-sunken'"
                        class="flex-1 px-6 py-3 rounded-xl font-semibold transition-all">
                    <i class="fas fa-link mr-2" aria-hidden="true"></i>Laravel Integration
                </button>
            </div>
        </div>

        {{-- Section: Overview --}}
        <div x-show="activeSection === 'overview'" x-transition class="space-y-8">
            {{-- Architecture Diagram --}}
            <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl flex items-center justify-center text-tr-gold-ink bg-tr-raised border border-tr-gold-line"><i class="fas fa-cubes" aria-hidden="true"></i></span>
                    สถาปัตยกรรมระบบ TPIX Blockchain
                </h2>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    {{-- Layer 1: Blockchain --}}
                    <div class="p-6 rounded-xl border-2 border-tr-gold-line bg-tr-raised">
                        <div class="text-center mb-4">
                            <div class="inline-flex w-16 h-16 rounded-xl items-center justify-center text-3xl text-tr-gold-ink mb-3 bg-tr-raised border border-tr-gold-line">
                                <i class="fas fa-cubes text-tr-gold-ink" aria-hidden="true"></i>
                            </div>
                            <h3 class="text-lg font-bold text-tr-gold-ink">Layer 1: Blockchain</h3>
                            <p class="text-sm text-tr-gold-ink">Polygon Edge Network</p>
                        </div>
                        <ul class="space-y-2 text-sm">
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-navy"></span>
                                4 Validator Nodes (IBFT Consensus)
                            </li>
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-navy"></span>
                                Chain ID: 7000
                            </li>
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-navy"></span>
                                Block Time: 2 วินาที
                            </li>
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-navy"></span>
                                Total Supply: 7B TPIX (Fixed)
                            </li>
                        </ul>
                    </div>

                    {{-- Layer 2: Smart Contracts --}}
                    <div class="p-6 rounded-xl border-2 border-tr-info bg-tr-info-soft">
                        <div class="text-center mb-4">
                            <div class="inline-flex w-16 h-16 rounded-xl items-center justify-center text-3xl text-tr-gold-ink mb-3 bg-tr-raised border border-tr-gold-line">
                                <i class="fas fa-file-lines text-tr-gold-ink" aria-hidden="true"></i>
                            </div>
                            <h3 class="text-lg font-bold text-tr-info">Layer 2: Smart Contracts</h3>
                            <p class="text-sm text-tr-info">Solidity Contracts</p>
                        </div>
                        <ul class="space-y-2 text-sm">
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-info-fill"></span>
                                TPIXERC20.sol (Native Token)
                            </li>
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-info-fill"></span>
                                TPIXDEXFactory.sol (DEX Factory)
                            </li>
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-info-fill"></span>
                                TPIXDEXRouter02.sol (Swap Router)
                            </li>
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-info-fill"></span>
                                TPIXDEXPair.sol (Liquidity Pair)
                            </li>
                        </ul>
                    </div>

                    {{-- Layer 3: Laravel Backend --}}
                    <div class="p-6 rounded-xl border-2 border-tr-danger bg-tr-danger-soft">
                        <div class="text-center mb-4">
                            <div class="inline-flex w-16 h-16 rounded-xl items-center justify-center text-3xl text-tr-gold-ink mb-3 bg-tr-raised border border-tr-gold-line">
                                <i class="fas fa-wrench text-tr-gold-ink" aria-hidden="true"></i>
                            </div>
                            <h3 class="text-lg font-bold text-tr-danger">Layer 3: Laravel Backend</h3>
                            <p class="text-sm text-tr-danger">Application Layer</p>
                        </div>
                        <ul class="space-y-2 text-sm">
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-danger-fill"></span>
                                Web3Service (RPC Connection)
                            </li>
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-danger-fill"></span>
                                DEXService (Swap/Liquidity)
                            </li>
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-danger-fill"></span>
                                TokenFactoryService (Token Creation)
                            </li>
                            <li class="flex items-center gap-2 text-tr-ink">
                                <span class="w-2 h-2 rounded-full bg-tr-danger-fill"></span>
                                Admin Dashboard (7-Step Wizard)
                            </li>
                        </ul>
                    </div>
                </div>

                {{-- Connection Flow --}}
                <div class="mt-8 p-6 rounded-xl bg-tr-sunken">
                    <h4 class="font-semibold text-tr-ink mb-4"><i class="fas fa-rotate text-tr-gold-ink mr-2" aria-hidden="true"></i>Data Flow</h4>
                    <div class="flex items-center justify-center gap-4 flex-wrap text-sm">
                        <span class="px-4 py-2 text-tr-gold-ink rounded-lg font-medium bg-tr-raised">User</span>
                        <span class="text-tr-muted">→</span>
                        <span class="px-4 py-2 text-tr-danger rounded-lg font-medium bg-tr-danger-soft">Laravel</span>
                        <span class="text-tr-muted">→</span>
                        <span class="px-4 py-2 text-tr-info rounded-lg font-medium bg-tr-info-soft">Web3/RPC</span>
                        <span class="text-tr-muted">→</span>
                        <span class="px-4 py-2 text-tr-success rounded-lg font-medium bg-tr-success-soft">Blockchain</span>
                    </div>
                </div>
            </div>

            {{-- Deployment Steps Overview --}}
            <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                <h2 class="text-2xl font-bold text-tr-ink mb-6 flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl flex items-center justify-center text-tr-gold-ink bg-tr-raised border border-tr-gold-line"><i class="fas fa-clipboard-list text-tr-gold-ink" aria-hidden="true"></i></span>
                    ขั้นตอนการ Deploy (7 Steps)
                </h2>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                    @foreach([
                        ['step' => 1, 'title' => 'ติดตั้ง Polygon Edge', 'desc' => 'ติดตั้ง Node และสร้าง Validators', 'icon' => 'fa-bolt', 'color' => 'blue'],
                        ['step' => 2, 'title' => 'เตรียม Environment', 'desc' => 'ตั้งค่า .env และ Dependencies', 'icon' => 'fa-gear', 'color' => 'purple'],
                        ['step' => 3, 'title' => 'Compile Contracts', 'desc' => 'Compile Smart Contracts ด้วย Hardhat', 'icon' => 'fa-hammer', 'color' => 'pink'],
                        ['step' => 4, 'title' => 'Deploy Contracts', 'desc' => 'Deploy ลง Blockchain จริง', 'icon' => 'fa-rocket', 'color' => 'red'],
                        ['step' => 5, 'title' => 'Verify Contracts', 'desc' => 'ยืนยันบน Block Explorer', 'icon' => 'fa-circle-check', 'color' => 'green'],
                        ['step' => 6, 'title' => 'Setup Liquidity', 'desc' => 'สร้าง Liquidity Pools เริ่มต้น', 'icon' => 'fa-droplet', 'color' => 'cyan'],
                        ['step' => 7, 'title' => 'Laravel Integration', 'desc' => 'เชื่อมต่อกับ Laravel Backend', 'icon' => 'fa-link', 'color' => 'orange'],
                        ['step' => 8, 'title' => 'Testing & Launch', 'desc' => 'ทดสอบและเปิดใช้งานจริง', 'icon' => 'fa-champagne-glasses', 'color' => 'yellow'],
                    ] as $step)
                    <div class="p-4 rounded-xl border border-tr-border bg-tr-raised">
                        <div class="flex items-center gap-3 mb-2">
                            <i class="fas {{ $step['icon'] }} text-xl text-tr-gold-ink" aria-hidden="true"></i>
                            <span class="tr-pill">Step {{ $step['step'] }}</span>
                        </div>
                        <h4 class="font-semibold text-tr-ink mb-1">{{ $step['title'] }}</h4>
                        <p class="text-xs text-tr-muted">{{ $step['desc'] }}</p>
                    </div>
                    @endforeach
                </div>
            </div>

            {{-- Requirements --}}
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                {{-- Software Requirements --}}
                <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                    <h3 class="text-xl font-bold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-laptop-code text-tr-gold-ink mr-2" aria-hidden="true"></i>Software Requirements
                    </h3>
                    <ul class="space-y-3">
                        <li class="flex items-center gap-3 text-tr-ink">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center text-tr-success bg-tr-success-soft"><i class="fas fa-check text-tr-gold-ink" aria-hidden="true"></i></span>
                            <span><strong>Node.js</strong> >= 18.0.0</span>
                        </li>
                        <li class="flex items-center gap-3 text-tr-ink">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center text-tr-success bg-tr-success-soft"><i class="fas fa-check text-tr-gold-ink" aria-hidden="true"></i></span>
                            <span><strong>npm</strong> >= 9.0.0</span>
                        </li>
                        <li class="flex items-center gap-3 text-tr-ink">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center text-tr-success bg-tr-success-soft"><i class="fas fa-check text-tr-gold-ink" aria-hidden="true"></i></span>
                            <span><strong>Polygon Edge</strong> >= 1.0.0</span>
                        </li>
                        <li class="flex items-center gap-3 text-tr-ink">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center text-tr-success bg-tr-success-soft"><i class="fas fa-check text-tr-gold-ink" aria-hidden="true"></i></span>
                            <span><strong>PHP</strong> >= 8.1 (Laravel 11)</span>
                        </li>
                        <li class="flex items-center gap-3 text-tr-ink">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center text-tr-success bg-tr-success-soft"><i class="fas fa-check text-tr-gold-ink" aria-hidden="true"></i></span>
                            <span><strong>Linux/MacOS</strong> (แนะนำ Ubuntu 22.04)</span>
                        </li>
                    </ul>
                </div>

                {{-- Hardware Requirements --}}
                <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                    <h3 class="text-xl font-bold text-tr-ink mb-4 flex items-center gap-2">
                        <i class="fas fa-server text-tr-gold-ink mr-2" aria-hidden="true"></i>Hardware Requirements (Validator Node)
                    </h3>
                    <ul class="space-y-3">
                        <li class="flex items-center gap-3 text-tr-ink">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center text-tr-info bg-tr-info-soft"><i class="fas fa-bolt text-tr-gold-ink" aria-hidden="true"></i></span>
                            <span><strong>CPU:</strong> 4 cores (8 cores แนะนำ)</span>
                        </li>
                        <li class="flex items-center gap-3 text-tr-ink">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center text-tr-info bg-tr-info-soft"><i class="fas fa-memory text-tr-gold-ink" aria-hidden="true"></i></span>
                            <span><strong>RAM:</strong> 8GB minimum (16GB แนะนำ)</span>
                        </li>
                        <li class="flex items-center gap-3 text-tr-ink">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center text-tr-info bg-tr-info-soft"><i class="fas fa-hard-drive text-tr-gold-ink" aria-hidden="true"></i></span>
                            <span><strong>Storage:</strong> 100GB SSD</span>
                        </li>
                        <li class="flex items-center gap-3 text-tr-ink">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center text-tr-info bg-tr-info-soft"><i class="fas fa-globe text-tr-gold-ink" aria-hidden="true"></i></span>
                            <span><strong>Network:</strong> 100 Mbps</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>

        {{-- Section: Smart Contracts --}}
        <div x-show="activeSection === 'contracts'" x-transition class="space-y-8">
            {{-- TPIXERC20.sol --}}
            <div id="contract-erc20" class="rounded-xl overflow-hidden border border-tr-border bg-tr-surface">
                <div class="p-6 border-b border-tr-border bg-tr-info-soft">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-tr-gold-ink text-xl bg-tr-raised border border-tr-gold-line">
                                <i class="fas fa-coins text-tr-gold-ink" aria-hidden="true"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-tr-ink">TPIXERC20.sol</h3>
                                <p class="text-sm text-tr-muted">Native Token Contract (ERC-20 Standard)</p>
                            </div>
                        </div>
                        <span class="px-3 py-1 text-tr-success text-sm rounded-full font-medium bg-tr-success-soft">
                            218 lines
                        </span>
                    </div>
                </div>

                <div class="p-6">
                    <div class="mb-6">
                        <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-pen-to-square text-tr-gold-ink mr-2" aria-hidden="true"></i>คำอธิบาย</h4>
                        <p class="text-tr-muted leading-relaxed">
                            TPIXERC20 เป็น Smart Contract หลักสำหรับเหรียญ TPIX ที่ใช้มาตรฐาน ERC-20
                            รองรับฟังก์ชันพื้นฐานทั้งหมด เช่น transfer, approve, transferFrom รวมถึง mint และ burn tokens
                        </p>
                    </div>

                    <div class="mb-6">
                        <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-wrench text-tr-gold-ink mr-2" aria-hidden="true"></i>ฟังก์ชันหลัก</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="p-3 rounded-lg bg-tr-sunken">
                                <code class="text-tr-info font-mono text-sm">totalSupply()</code>
                                <p class="text-xs text-tr-muted mt-1">ดึงจำนวน token ทั้งหมด (7B TPIX)</p>
                            </div>
                            <div class="p-3 rounded-lg bg-tr-sunken">
                                <code class="text-tr-info font-mono text-sm">balanceOf(address)</code>
                                <p class="text-xs text-tr-muted mt-1">ตรวจสอบยอดคงเหลือของ address</p>
                            </div>
                            <div class="p-3 rounded-lg bg-tr-sunken">
                                <code class="text-tr-info font-mono text-sm">transfer(to, amount)</code>
                                <p class="text-xs text-tr-muted mt-1">โอน token ไปยัง address ปลายทาง</p>
                            </div>
                            <div class="p-3 rounded-lg bg-tr-sunken">
                                <code class="text-tr-info font-mono text-sm">approve(spender, amount)</code>
                                <p class="text-xs text-tr-muted mt-1">อนุญาตให้ spender ใช้จ่าย token</p>
                            </div>
                            <div class="p-3 rounded-lg bg-tr-sunken">
                                <code class="text-tr-success font-mono text-sm">_mint(account, amount)</code>
                                <p class="text-xs text-tr-muted mt-1">สร้าง token ใหม่ (internal)</p>
                            </div>
                            <div class="p-3 rounded-lg bg-tr-sunken">
                                <code class="text-tr-danger font-mono text-sm">_burn(account, amount)</code>
                                <p class="text-xs text-tr-muted mt-1">ทำลาย token (internal)</p>
                            </div>
                        </div>
                    </div>

                    {{-- Code Block --}}
                    <div class="code-block">
                        <div class="code-header">
                            <div class="code-dot bg-tr-danger-fill"></div>
                            <div class="code-dot bg-tr-warning-fill"></div>
                            <div class="code-dot bg-tr-success-fill"></div>
                            <span class="text-xs ml-3" style="color:#a1a1aa">TPIXERC20.sol</span>
                            <button type="button" @click="copyCode($el.closest('.code-block').querySelector('pre').innerText, 'erc20')"
                                    class="ml-auto tr-btn tr-btn-sm">
                                <i class="fas" :class="copiedCode === 'erc20' ? 'fa-check' : 'fa-copy'" aria-hidden="true"></i>
                                <span x-text="copiedCode === 'erc20' ? 'Copied!' : 'Copy'"></span>
                            </button>
                        </div>
                        <div class="code-content">
<pre><span class="comment">// SPDX-License-Identifier: MIT</span>
<span class="keyword">pragma</span> <span class="type">solidity</span> ^0.8.20;

<span class="keyword">contract</span> <span class="type">TPIXERC20</span> <span class="keyword">is</span> <span class="type">IERC20</span> {
    <span class="comment">// การเก็บยอดคงเหลือของแต่ละ address</span>
    <span class="keyword">mapping</span>(<span class="type">address</span> => <span class="type">uint256</span>) <span class="keyword">private</span> <span class="variable">_balances</span>;

    <span class="comment">// การอนุญาตให้ใช้จ่าย (owner => spender => amount)</span>
    <span class="keyword">mapping</span>(<span class="type">address</span> => <span class="keyword">mapping</span>(<span class="type">address</span> => <span class="type">uint256</span>)) <span class="keyword">private</span> <span class="variable">_allowances</span>;

    <span class="type">uint256</span> <span class="keyword">private</span> <span class="variable">_totalSupply</span>;
    <span class="type">string</span> <span class="keyword">private</span> <span class="variable">_name</span>;
    <span class="type">string</span> <span class="keyword">private</span> <span class="variable">_symbol</span>;
    <span class="type">uint8</span> <span class="keyword">private</span> <span class="variable">_decimals</span>;

    <span class="comment">/**
     * @dev สร้าง token พร้อมตั้งค่าชื่อ, symbol และ decimals
     */</span>
    <span class="keyword">constructor</span>(<span class="type">string</span> <span class="keyword">memory</span> name_, <span class="type">string</span> <span class="keyword">memory</span> symbol_, <span class="type">uint8</span> decimals_) {
        <span class="variable">_name</span> = name_;
        <span class="variable">_symbol</span> = symbol_;
        <span class="variable">_decimals</span> = decimals_;
    }

    <span class="comment">/**
     * @dev โอน token ไปยัง address ปลายทาง
     */</span>
    <span class="keyword">function</span> <span class="function">transfer</span>(<span class="type">address</span> to, <span class="type">uint256</span> amount) <span class="keyword">public virtual override returns</span> (<span class="type">bool</span>) {
        <span class="type">address</span> owner = <span class="variable">msg.sender</span>;
        <span class="function">_transfer</span>(owner, to, amount);
        <span class="keyword">return</span> <span class="keyword">true</span>;
    }

    <span class="comment">/**
     * @dev สร้าง token ใหม่และเพิ่มให้ account
     */</span>
    <span class="keyword">function</span> <span class="function">_mint</span>(<span class="type">address</span> account, <span class="type">uint256</span> amount) <span class="keyword">internal virtual</span> {
        <span class="keyword">require</span>(account != <span class="function">address</span>(<span class="number">0</span>), <span class="string">"ERC20: mint to the zero address"</span>);
        <span class="variable">_totalSupply</span> += amount;
        <span class="keyword">unchecked</span> {
            <span class="variable">_balances</span>[account] += amount;
        }
        <span class="keyword">emit</span> <span class="function">Transfer</span>(<span class="function">address</span>(<span class="number">0</span>), account, amount);
    }
}</pre>
                        </div>
                    </div>
                </div>
            </div>

            {{-- TPIXDEXFactory.sol --}}
            <div id="contract-factory" class="rounded-xl overflow-hidden border border-tr-border bg-tr-surface">
                <div class="p-6 border-b border-tr-border bg-tr-success-soft">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-xl flex items-center justify-center text-tr-gold-ink text-xl bg-tr-raised border border-tr-gold-line">
                                <i class="fas fa-industry text-tr-gold-ink" aria-hidden="true"></i>
                            </div>
                            <div>
                                <h3 class="text-xl font-bold text-tr-ink">TPIXDEXFactory.sol</h3>
                                <p class="text-sm text-tr-muted">DEX Factory - สร้าง Liquidity Pairs</p>
                            </div>
                        </div>
                        <span class="px-3 py-1 text-tr-success text-sm rounded-full font-medium bg-tr-success-soft">
                            107 lines
                        </span>
                    </div>
                </div>

                <div class="p-6">
                    <div class="mb-6">
                        <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-pen-to-square text-tr-gold-ink mr-2" aria-hidden="true"></i>คำอธิบาย</h4>
                        <p class="text-tr-muted leading-relaxed">
                            TPIXDEXFactory ใช้สำหรับสร้าง Trading Pairs (คู่เหรียญสำหรับ Swap)
                            โดยใช้ CREATE2 opcode เพื่อให้ได้ address ของ pair ที่คาดเดาได้ล่วงหน้า
                        </p>
                    </div>

                    <div class="mb-6">
                        <h4 class="font-semibold text-tr-ink mb-3"><i class="fas fa-wrench text-tr-gold-ink mr-2" aria-hidden="true"></i>ฟังก์ชันหลัก</h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div class="p-3 rounded-lg bg-tr-sunken">
                                <code class="text-tr-info font-mono text-sm">createPair(tokenA, tokenB)</code>
                                <p class="text-xs text-tr-muted mt-1">สร้าง Liquidity Pair ใหม่</p>
                            </div>
                            <div class="p-3 rounded-lg bg-tr-sunken">
                                <code class="text-tr-info font-mono text-sm">getPair(tokenA, tokenB)</code>
                                <p class="text-xs text-tr-muted mt-1">ดึง address ของ pair ที่มีอยู่</p>
                            </div>
                            <div class="p-3 rounded-lg bg-tr-sunken">
                                <code class="text-tr-info font-mono text-sm">allPairsLength()</code>
                                <p class="text-xs text-tr-muted mt-1">จำนวน pairs ทั้งหมด</p>
                            </div>
                            <div class="p-3 rounded-lg bg-tr-sunken">
                                <code class="text-tr-info font-mono text-sm">setFeeTo(address)</code>
                                <p class="text-xs text-tr-muted mt-1">ตั้งค่า address รับค่าธรรมเนียม</p>
                            </div>
                        </div>
                    </div>

                    {{-- Code Block --}}
                    <div class="code-block">
                        <div class="code-header">
                            <div class="code-dot bg-tr-danger-fill"></div>
                            <div class="code-dot bg-tr-warning-fill"></div>
                            <div class="code-dot bg-tr-success-fill"></div>
                            <span class="text-xs ml-3" style="color:#a1a1aa">TPIXDEXFactory.sol</span>
                        </div>
                        <div class="code-content">
<pre><span class="comment">// SPDX-License-Identifier: MIT</span>
<span class="keyword">pragma</span> <span class="type">solidity</span> ^0.8.20;

<span class="keyword">import</span> <span class="string">'./TPIXDEXPair.sol'</span>;

<span class="comment">/**
 * @title TPIX DEX Factory
 * @notice Factory สำหรับสร้างและจัดการ Liquidity Pairs
 * @dev Based on Uniswap V2 Factory
 */</span>
<span class="keyword">contract</span> <span class="type">TPIXDEXFactory</span> {
    <span class="type">address</span> <span class="keyword">public</span> <span class="variable">feeTo</span>;           <span class="comment">// address รับค่าธรรมเนียม</span>
    <span class="type">address</span> <span class="keyword">public</span> <span class="variable">feeToSetter</span>;     <span class="comment">// address ที่มีสิทธิ์เปลี่ยน feeTo</span>

    <span class="comment">// Mapping: token0 => token1 => pair address</span>
    <span class="keyword">mapping</span>(<span class="type">address</span> => <span class="keyword">mapping</span>(<span class="type">address</span> => <span class="type">address</span>)) <span class="keyword">public</span> <span class="variable">getPair</span>;
    <span class="type">address</span>[] <span class="keyword">public</span> <span class="variable">allPairs</span>;

    <span class="keyword">event</span> <span class="function">PairCreated</span>(<span class="type">address</span> <span class="keyword">indexed</span> token0, <span class="type">address</span> <span class="keyword">indexed</span> token1, <span class="type">address</span> pair, <span class="type">uint256</span>);

    <span class="comment">/**
     * @notice สร้าง Liquidity Pair ใหม่
     * @param tokenA Address ของ token แรก
     * @param tokenB Address ของ token ที่สอง
     * @return pair Address ของ pair ที่สร้าง
     */</span>
    <span class="keyword">function</span> <span class="function">createPair</span>(<span class="type">address</span> tokenA, <span class="type">address</span> tokenB) <span class="keyword">external returns</span> (<span class="type">address</span> pair) {
        <span class="keyword">require</span>(tokenA != tokenB, <span class="string">'TPIX: IDENTICAL_ADDRESSES'</span>);

        <span class="comment">// เรียงลำดับ token (token0 < token1)</span>
        (<span class="type">address</span> token0, <span class="type">address</span> token1) = tokenA < tokenB
            ? (tokenA, tokenB)
            : (tokenB, tokenA);

        <span class="keyword">require</span>(token0 != <span class="function">address</span>(<span class="number">0</span>), <span class="string">'TPIX: ZERO_ADDRESS'</span>);
        <span class="keyword">require</span>(<span class="variable">getPair</span>[token0][token1] == <span class="function">address</span>(<span class="number">0</span>), <span class="string">'TPIX: PAIR_EXISTS'</span>);

        <span class="comment">// ใช้ CREATE2 เพื่อให้ได้ deterministic address</span>
        <span class="type">bytes</span> <span class="keyword">memory</span> bytecode = <span class="keyword">type</span>(TPIXDEXPair).<span class="variable">creationCode</span>;
        <span class="type">bytes32</span> salt = <span class="function">keccak256</span>(<span class="function">abi.encodePacked</span>(token0, token1));
        <span class="keyword">assembly</span> {
            pair := <span class="function">create2</span>(<span class="number">0</span>, <span class="function">add</span>(bytecode, <span class="number">32</span>), <span class="function">mload</span>(bytecode), salt)
        }

        <span class="comment">// Initialize pair ด้วย token addresses</span>
        <span class="type">TPIXDEXPair</span>(pair).<span class="function">initialize</span>(token0, token1);

        <span class="comment">// บันทึก mapping ทั้งสองทิศทาง</span>
        <span class="variable">getPair</span>[token0][token1] = pair;
        <span class="variable">getPair</span>[token1][token0] = pair;
        <span class="variable">allPairs</span>.<span class="function">push</span>(pair);

        <span class="keyword">emit</span> <span class="function">PairCreated</span>(token0, token1, pair, <span class="variable">allPairs</span>.<span class="variable">length</span>);
    }
}</pre>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Contract Files Summary --}}
            <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                <h3 class="text-xl font-bold text-tr-ink mb-6 flex items-center gap-2">
                    <i class="fas fa-folder-open text-tr-gold-ink mr-2" aria-hidden="true"></i>รายการ Smart Contract ทั้งหมด
                </h3>

                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-tr-border">
                                <th class="text-left py-3 px-4 font-semibold text-tr-ink">ไฟล์</th>
                                <th class="text-left py-3 px-4 font-semibold text-tr-ink">หน้าที่</th>
                                <th class="text-center py-3 px-4 font-semibold text-tr-ink">บรรทัด</th>
                                <th class="text-left py-3 px-4 font-semibold text-tr-ink">สถานะ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line">
                            <tr class="hover:bg-tr-sunken">
                                <td class="py-3 px-4 font-mono text-tr-info">TPIXERC20.sol</td>
                                <td class="py-3 px-4 text-tr-muted">Native Token (ERC-20)</td>
                                <td class="py-3 px-4 text-center">218</td>
                                <td class="py-3 px-4"><span class="px-2 py-1 text-tr-success rounded text-xs bg-tr-success-soft"><i class="fas fa-circle-check text-tr-gold-ink mr-2" aria-hidden="true"></i>พร้อม</span></td>
                            </tr>
                            <tr class="hover:bg-tr-sunken">
                                <td class="py-3 px-4 font-mono text-tr-info">TPIXDEXFactory.sol</td>
                                <td class="py-3 px-4 text-tr-muted">DEX Factory (สร้าง Pairs)</td>
                                <td class="py-3 px-4 text-center">107</td>
                                <td class="py-3 px-4"><span class="px-2 py-1 text-tr-success rounded text-xs bg-tr-success-soft"><i class="fas fa-circle-check text-tr-gold-ink mr-2" aria-hidden="true"></i>พร้อม</span></td>
                            </tr>
                            <tr class="hover:bg-tr-sunken">
                                <td class="py-3 px-4 font-mono text-tr-info">TPIXDEXPair.sol</td>
                                <td class="py-3 px-4 text-tr-muted">Liquidity Pair (AMM)</td>
                                <td class="py-3 px-4 text-center">246</td>
                                <td class="py-3 px-4"><span class="px-2 py-1 text-tr-success rounded text-xs bg-tr-success-soft"><i class="fas fa-circle-check text-tr-gold-ink mr-2" aria-hidden="true"></i>พร้อม</span></td>
                            </tr>
                            <tr class="hover:bg-tr-sunken">
                                <td class="py-3 px-4 font-mono text-tr-info">TPIXDEXRouter02.sol</td>
                                <td class="py-3 px-4 text-tr-muted">DEX Router (Swap Interface)</td>
                                <td class="py-3 px-4 text-center">298</td>
                                <td class="py-3 px-4"><span class="px-2 py-1 text-tr-success rounded text-xs bg-tr-success-soft"><i class="fas fa-circle-check text-tr-gold-ink mr-2" aria-hidden="true"></i>พร้อม</span></td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr class="bg-tr-sunken">
                                <td class="py-3 px-4 font-bold" colspan="2">รวม</td>
                                <td class="py-3 px-4 text-center font-bold">869</td>
                                <td class="py-3 px-4"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        {{-- Section: Deployment --}}
        <div x-show="activeSection === 'deployment'" x-transition class="space-y-8">
            {{-- Step 1: Install Polygon Edge --}}
            <div id="step1" class="timeline-step">
                <div class="timeline-dot bg-tr-navy">1</div>
                <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                    <h3 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-3">
                        <i class="fas fa-bolt text-tr-gold-ink mr-2" aria-hidden="true"></i>Step 1: ติดตั้ง Polygon Edge
                    </h3>
                    <p class="text-tr-muted mb-6">
                        Polygon Edge คือ Blockchain framework สำหรับสร้าง Private/Permissioned blockchain
                    </p>

                    <div class="code-block mb-6">
                        <div class="code-header">
                            <div class="code-dot bg-tr-danger-fill"></div>
                            <div class="code-dot bg-tr-warning-fill"></div>
                            <div class="code-dot bg-tr-success-fill"></div>
                            <span class="text-xs ml-3" style="color:#a1a1aa">Terminal</span>
                        </div>
                        <div class="code-content">
<pre><span class="comment"># ดาวน์โหลด Polygon Edge Binary</span>
wget https://github.com/0xPolygon/polygon-edge/releases/download/v1.0.0/polygon-edge-linux-amd64.tar.gz

<span class="comment"># แตกไฟล์</span>
tar -xzf polygon-edge-linux-amd64.tar.gz

<span class="comment"># ย้ายไปยัง PATH</span>
sudo mv polygon-edge /usr/local/bin/

<span class="comment"># ตรวจสอบการติดตั้ง</span>
polygon-edge version
<span class="comment"># Output: Polygon Edge version 1.0.0</span></pre>
                        </div>
                    </div>

                    <div class="p-4 rounded-xl border-l-4 border-tr-info bg-tr-info-soft">
                        <p class="text-tr-info text-sm">
                            <i class="fas fa-lightbulb text-tr-gold-ink mr-2" aria-hidden="true"></i><strong>Tip:</strong> สำหรับ Production แนะนำใช้ Docker หรือ Kubernetes เพื่อจัดการ Nodes
                        </p>
                    </div>
                </div>
            </div>

            {{-- Step 2: Create Validator Nodes --}}
            <div class="timeline-step">
                <div class="timeline-dot bg-tr-navy">2</div>
                <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                    <h3 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-3">
                        <i class="fas fa-key text-tr-gold-ink mr-2" aria-hidden="true"></i>Step 2: สร้าง Validator Nodes (4 Nodes)
                    </h3>
                    <p class="text-tr-muted mb-6">
                        IBFT Consensus ต้องการ 4 Validators เป็นอย่างน้อยเพื่อ Byzantine Fault Tolerance
                    </p>

                    <div class="code-block mb-6">
                        <div class="code-header">
                            <div class="code-dot bg-tr-danger-fill"></div>
                            <div class="code-dot bg-tr-warning-fill"></div>
                            <div class="code-dot bg-tr-success-fill"></div>
                            <span class="text-xs ml-3" style="color:#a1a1aa">Terminal</span>
                        </div>
                        <div class="code-content">
<pre><span class="comment"># สร้าง directory สำหรับ nodes</span>
mkdir -p ~/tpix-blockchain/nodes
cd ~/tpix-blockchain/nodes

<span class="comment"># สร้าง 4 validator nodes</span>
<span class="keyword">for</span> i <span class="keyword">in</span> {1..4}; <span class="keyword">do</span>
  polygon-edge secrets init --data-dir node-$i
<span class="keyword">done</span>

<span class="comment"># ดู validator addresses (เก็บไว้สำหรับ genesis)</span>
polygon-edge secrets output --data-dir node-1
polygon-edge secrets output --data-dir node-2
polygon-edge secrets output --data-dir node-3
polygon-edge secrets output --data-dir node-4</pre>
                        </div>
                    </div>

                    <div class="p-4 rounded-xl border-l-4 border-tr-danger bg-tr-danger-soft">
                        <p class="text-tr-danger text-sm">
                            <i class="fas fa-triangle-exclamation text-tr-gold-ink mr-2" aria-hidden="true"></i><strong>สำคัญ:</strong> เก็บ Private Keys ไว้ในที่ปลอดภัย! ห้าม commit เข้า Git
                        </p>
                    </div>
                </div>
            </div>

            {{-- Step 3: Create Genesis --}}
            <div class="timeline-step">
                <div class="timeline-dot bg-tr-navy">3</div>
                <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                    <h3 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-3">
                        <i class="fas fa-scroll text-tr-gold-ink mr-2" aria-hidden="true"></i>Step 3: สร้าง Genesis File
                    </h3>
                    <p class="text-tr-muted mb-6">
                        Genesis กำหนดค่าเริ่มต้นของ blockchain รวมถึง Chain ID, Premine และ Consensus
                    </p>

                    <div class="code-block mb-6">
                        <div class="code-header">
                            <div class="code-dot bg-tr-danger-fill"></div>
                            <div class="code-dot bg-tr-warning-fill"></div>
                            <div class="code-dot bg-tr-success-fill"></div>
                            <span class="text-xs ml-3" style="color:#a1a1aa">Terminal</span>
                        </div>
                        <div class="code-content">
<pre><span class="comment"># สร้าง genesis.json</span>
polygon-edge genesis \
  --consensus ibft \
  --ibft-validators-prefix-path node- \
  --bootnode /ip4/127.0.0.1/tcp/10001/p2p/&lt;NODE1_LIBP2P_ADDRESS&gt; \
  --bootnode /ip4/127.0.0.1/tcp/20001/p2p/&lt;NODE2_LIBP2P_ADDRESS&gt; \
  --chain-id <span class="number">7000</span> \
  --name <span class="string">"TPIX Blockchain"</span> \
  --premine=<span class="variable">0xYOUR_ADMIN_ADDRESS</span>:<span class="number">7000000000000000000000000000</span> \
  --block-gas-limit <span class="number">8000000</span> \
  --epoch-size <span class="number">100000</span></pre>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <h4 class="font-semibold text-tr-ink mb-2"><i class="fas fa-wrench text-tr-gold-ink mr-2" aria-hidden="true"></i>Genesis Configuration</h4>
                            <ul class="text-sm text-tr-muted space-y-1">
                                <li>• <strong>Chain ID:</strong> 7000 (TPIX Mainnet)</li>
                                <li>• <strong>Consensus:</strong> IBFT 2.0</li>
                                <li>• <strong>Block Time:</strong> 2 seconds</li>
                                <li>• <strong>Block Gas Limit:</strong> 8,000,000</li>
                            </ul>
                        </div>
                        <div class="p-4 rounded-xl bg-tr-sunken">
                            <h4 class="font-semibold text-tr-ink mb-2"><i class="fas fa-coins text-tr-gold-ink mr-2" aria-hidden="true"></i>Premine Allocation</h4>
                            <ul class="text-sm text-tr-muted space-y-1">
                                <li>• <strong>Total Supply:</strong> 7 Billion TPIX</li>
                                <li>• <strong>Decimals:</strong> 18</li>
                                <li>• <strong>Premine To:</strong> Admin Wallet</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Step 4: Start Nodes --}}
            <div class="timeline-step">
                <div class="timeline-dot bg-tr-navy">4</div>
                <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                    <h3 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-3">
                        <i class="fas fa-rocket text-tr-gold-ink mr-2" aria-hidden="true"></i>Step 4: เริ่ม Validator Nodes
                    </h3>
                    <p class="text-tr-muted mb-6">
                        เริ่มการทำงานของ 4 Validator Nodes (แต่ละ node ใน terminal แยกกัน)
                    </p>

                    <div class="code-block mb-6">
                        <div class="code-header">
                            <div class="code-dot bg-tr-danger-fill"></div>
                            <div class="code-dot bg-tr-warning-fill"></div>
                            <div class="code-dot bg-tr-success-fill"></div>
                            <span class="text-xs ml-3" style="color:#a1a1aa">Terminal (4 terminals)</span>
                        </div>
                        <div class="code-content">
<pre><span class="comment"># Terminal 1 - Node 1 (RPC port: 8545)</span>
polygon-edge server --data-dir ./node-1 --chain genesis.json \
  --grpc-address :<span class="number">10000</span> --libp2p :<span class="number">10001</span> --jsonrpc :<span class="number">8545</span> \
  --seal --log-level DEBUG

<span class="comment"># Terminal 2 - Node 2</span>
polygon-edge server --data-dir ./node-2 --chain genesis.json \
  --grpc-address :<span class="number">20000</span> --libp2p :<span class="number">20001</span> --jsonrpc :<span class="number">8546</span> \
  --seal --log-level DEBUG

<span class="comment"># Terminal 3 - Node 3</span>
polygon-edge server --data-dir ./node-3 --chain genesis.json \
  --grpc-address :<span class="number">30000</span> --libp2p :<span class="number">30001</span> --jsonrpc :<span class="number">8547</span> \
  --seal --log-level DEBUG

<span class="comment"># Terminal 4 - Node 4</span>
polygon-edge server --data-dir ./node-4 --chain genesis.json \
  --grpc-address :<span class="number">40000</span> --libp2p :<span class="number">40001</span> --jsonrpc :<span class="number">8548</span> \
  --seal --log-level DEBUG</pre>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Step 5: Deploy Smart Contracts --}}
            <div class="timeline-step">
                <div class="timeline-dot bg-tr-navy">5</div>
                <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                    <h3 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-3">
                        <i class="fas fa-file-lines text-tr-gold-ink mr-2" aria-hidden="true"></i>Step 5: Deploy Smart Contracts
                    </h3>
                    <p class="text-tr-muted mb-6">
                        ใช้ Hardhat deploy script เพื่อ deploy contracts ทั้งหมดลง blockchain
                    </p>

                    <div class="code-block mb-6">
                        <div class="code-header">
                            <div class="code-dot bg-tr-danger-fill"></div>
                            <div class="code-dot bg-tr-warning-fill"></div>
                            <div class="code-dot bg-tr-success-fill"></div>
                            <span class="text-xs ml-3" style="color:#a1a1aa">Terminal</span>
                        </div>
                        <div class="code-content">
<pre><span class="comment"># เข้าไปยัง tpix-blockchain directory</span>
cd /home/user/Thaiprompt-Affiliate/tpix-blockchain

<span class="comment"># ติดตั้ง dependencies</span>
npm install

<span class="comment"># สร้าง .env file</span>
cp .env.example .env

<span class="comment"># แก้ไข .env</span>
<span class="variable">TPIX_RPC_URL</span>=http://localhost:8545
<span class="variable">TPIX_CHAIN_ID</span>=7000
<span class="variable">PRIVATE_KEY</span>=your_deployer_private_key_here

<span class="comment"># Compile contracts</span>
npm run compile

<span class="comment"># Deploy to mainnet</span>
npm run deploy:mainnet</pre>
                        </div>
                    </div>

                    {{-- Deploy Script Explanation --}}
                    <div class="mt-6">
                        <h4 class="font-semibold text-tr-ink mb-4"><i class="fas fa-scroll text-tr-gold-ink mr-2" aria-hidden="true"></i>deploy-all.js - Deployment Script</h4>
                        <div class="code-block">
                            <div class="code-header">
                                <div class="code-dot bg-tr-danger-fill"></div>
                                <div class="code-dot bg-tr-warning-fill"></div>
                                <div class="code-dot bg-tr-success-fill"></div>
                                <span class="text-xs ml-3" style="color:#a1a1aa">scripts/deploy-all.js</span>
                            </div>
                            <div class="code-content">
<pre><span class="keyword">const</span> hre = <span class="function">require</span>(<span class="string">"hardhat"</span>);

<span class="keyword">async function</span> <span class="function">main</span>() {
  <span class="function">console.log</span>(<span class="string">"Starting TPIX Blockchain Deployment..."</span>);

  <span class="keyword">const</span> [deployer] = <span class="keyword">await</span> hre.ethers.<span class="function">getSigners</span>();
  <span class="function">console.log</span>(<span class="string">`Deployer: ${deployer.address}`</span>);

  <span class="comment">// ========================================</span>
  <span class="comment">// STEP 1: Deploy TPIX Token (ERC20)</span>
  <span class="comment">// ========================================</span>
  <span class="keyword">const</span> TPIXERC20 = <span class="keyword">await</span> hre.ethers.<span class="function">getContractFactory</span>(<span class="string">"TPIXERC20"</span>);
  <span class="keyword">const</span> totalSupply = hre.ethers.utils.<span class="function">parseEther</span>(<span class="string">"7000000000"</span>); <span class="comment">// 7 billion</span>
  <span class="keyword">const</span> tpixToken = <span class="keyword">await</span> TPIXERC20.<span class="function">deploy</span>(<span class="string">"TPIX"</span>, <span class="string">"TPIX"</span>, totalSupply);
  <span class="keyword">await</span> tpixToken.<span class="function">deployed</span>();
  <span class="function">console.log</span>(<span class="string">`TPIX Token: ${tpixToken.address}`</span>);

  <span class="comment">// ========================================</span>
  <span class="comment">// STEP 2: Deploy DEX Factory</span>
  <span class="comment">// ========================================</span>
  <span class="keyword">const</span> TPIXDEXFactory = <span class="keyword">await</span> hre.ethers.<span class="function">getContractFactory</span>(<span class="string">"TPIXDEXFactory"</span>);
  <span class="keyword">const</span> dexFactory = <span class="keyword">await</span> TPIXDEXFactory.<span class="function">deploy</span>(deployer.address);
  <span class="keyword">await</span> dexFactory.<span class="function">deployed</span>();
  <span class="function">console.log</span>(<span class="string">`DEX Factory: ${dexFactory.address}`</span>);

  <span class="comment">// ========================================</span>
  <span class="comment">// STEP 3: Deploy DEX Router</span>
  <span class="comment">// ========================================</span>
  <span class="keyword">const</span> TPIXDEXRouter02 = <span class="keyword">await</span> hre.ethers.<span class="function">getContractFactory</span>(<span class="string">"TPIXDEXRouter02"</span>);
  <span class="keyword">const</span> dexRouter = <span class="keyword">await</span> TPIXDEXRouter02.<span class="function">deploy</span>(
    dexFactory.address,
    tpixToken.address <span class="comment">// WETH equivalent</span>
  );
  <span class="keyword">await</span> dexRouter.<span class="function">deployed</span>();
  <span class="function">console.log</span>(<span class="string">`DEX Router: ${dexRouter.address}`</span>);

  <span class="comment">// ========================================</span>
  <span class="comment">// STEP 4: Create Initial Liquidity Pool</span>
  <span class="comment">// ========================================</span>
  <span class="keyword">const</span> createPairTx = <span class="keyword">await</span> dexFactory.<span class="function">createPair</span>(
    tpixToken.address,
    tpixToken.address
  );
  <span class="keyword">await</span> createPairTx.<span class="function">wait</span>();
  <span class="function">console.log</span>(<span class="string">"Liquidity Pool created!"</span>);

  <span class="function">console.log</span>(<span class="string">"Deployment Complete!"</span>);
}

<span class="function">main</span>().<span class="function">catch</span>((error) => {
  <span class="function">console.error</span>(error);
  process.<span class="function">exit</span>(<span class="number">1</span>);
});</pre>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Step 6: Verify & Test --}}
            <div class="timeline-step">
                <div class="timeline-dot bg-tr-navy">6</div>
                <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                    <h3 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-3">
                        <i class="fas fa-circle-check text-tr-gold-ink mr-2" aria-hidden="true"></i>Step 6: Verify & Test Deployment
                    </h3>
                    <p class="text-tr-muted mb-6">
                        ทดสอบการ deploy และ verify contracts บน Block Explorer
                    </p>

                    <div class="code-block mb-6">
                        <div class="code-header">
                            <div class="code-dot bg-tr-danger-fill"></div>
                            <div class="code-dot bg-tr-warning-fill"></div>
                            <div class="code-dot bg-tr-success-fill"></div>
                            <span class="text-xs ml-3" style="color:#a1a1aa">Terminal</span>
                        </div>
                        <div class="code-content">
<pre><span class="comment"># ทดสอบ RPC connection</span>
curl -X POST http://localhost:8545 \
  -H <span class="string">"Content-Type: application/json"</span> \
  -d <span class="string">'{"jsonrpc":"2.0","method":"eth_blockNumber","params":[],"id":1}'</span>

<span class="comment"># Output: {"jsonrpc":"2.0","id":1,"result":"0x1a2b"}</span>

<span class="comment"># Verify contracts</span>
npm run verify

<span class="comment"># Run tests</span>
npm run test-deployment</pre>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Section: Laravel Integration --}}
        <div x-show="activeSection === 'integration'" x-transition class="space-y-8">
            {{-- Update .env --}}
            <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                <h3 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl flex items-center justify-center text-tr-gold-ink bg-tr-raised border border-tr-gold-line"><i class="fas fa-gear text-tr-gold-ink" aria-hidden="true"></i></span>
                    Step 1: Update Laravel .env
                </h3>
                <p class="text-tr-muted mb-6">
                    เพิ่มการตั้งค่า TPIX Blockchain ใน .env file
                </p>

                <div class="code-block">
                    <div class="code-header">
                        <div class="code-dot bg-tr-danger-fill"></div>
                        <div class="code-dot bg-tr-warning-fill"></div>
                        <div class="code-dot bg-tr-success-fill"></div>
                        <span class="text-xs ml-3" style="color:#a1a1aa">.env</span>
                    </div>
                    <div class="code-content">
<pre><span class="comment"># TPIX Blockchain Configuration</span>
<span class="variable">TPIX_RPC_URL</span>=http://localhost:8545
<span class="variable">TPIX_CHAIN_ID</span>=7000
<span class="variable">TPIX_EXPLORER_URL</span>=http://explorer.tpix.com

<span class="comment"># Smart Contract Addresses (from deployment)</span>
<span class="variable">TPIX_TOKEN_ADDRESS</span>=0x1234567890abcdef...
<span class="variable">TPIX_DEX_FACTORY_ADDRESS</span>=0xabcdef1234567890...
<span class="variable">TPIX_DEX_ROUTER_ADDRESS</span>=0xfedcba0987654321...

<span class="comment"># Admin Wallet</span>
<span class="variable">TPIX_ADMIN_WALLET_ADDRESS</span>=0xYourAdminAddress...
<span class="variable">TPIX_ADMIN_WALLET_PRIVATE_KEY</span>=your_private_key_here</pre>
                    </div>
                </div>
            </div>

            {{-- Run Migrations --}}
            <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                <h3 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl flex items-center justify-center text-tr-gold-ink bg-tr-raised border border-tr-gold-line"><i class="fas fa-database" aria-hidden="true"></i></span>
                    Step 2: Run Database Migrations
                </h3>

                <div class="code-block">
                    <div class="code-header">
                        <div class="code-dot bg-tr-danger-fill"></div>
                        <div class="code-dot bg-tr-warning-fill"></div>
                        <div class="code-dot bg-tr-success-fill"></div>
                        <span class="text-xs ml-3" style="color:#a1a1aa">Terminal</span>
                    </div>
                    <div class="code-content">
<pre><span class="comment"># Run all migrations</span>
php artisan migrate

<span class="comment"># หรือ migrate เฉพาะ TPIX tables</span>
php artisan migrate --path=database/migrations/2025_01_*_tpix_*.php

<span class="comment"># Seed initial data</span>
php artisan db:seed --class=TpixSeeder</pre>
                    </div>
                </div>
            </div>

            {{-- Web3Service --}}
            <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                <h3 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl flex items-center justify-center text-tr-gold-ink bg-tr-raised border border-tr-gold-line"><i class="fas fa-link text-tr-gold-ink" aria-hidden="true"></i></span>
                    Step 3: Web3Service - เชื่อมต่อกับ Blockchain
                </h3>
                <p class="text-tr-muted mb-6">
                    Service สำหรับเชื่อมต่อและเรียกใช้ Smart Contracts จาก Laravel
                </p>

                <div class="code-block">
                    <div class="code-header">
                        <div class="code-dot bg-tr-danger-fill"></div>
                        <div class="code-dot bg-tr-warning-fill"></div>
                        <div class="code-dot bg-tr-success-fill"></div>
                        <span class="text-xs ml-3" style="color:#a1a1aa">app/Services/TPIX/Web3Service.php</span>
                    </div>
                    <div class="code-content">
<pre><span class="keyword">&lt;?php</span>

<span class="keyword">namespace</span> App\Services\TPIX;

<span class="keyword">use</span> Illuminate\Support\Facades\Http;

<span class="comment">/**
 * Web3Service - เชื่อมต่อกับ TPIX Blockchain ผ่าน JSON-RPC
 */</span>
<span class="keyword">class</span> <span class="type">Web3Service</span>
{
    <span class="keyword">protected</span> <span class="type">string</span> <span class="variable">$rpcUrl</span>;
    <span class="keyword">protected</span> <span class="type">int</span> <span class="variable">$chainId</span>;

    <span class="keyword">public function</span> <span class="function">__construct</span>()
    {
        <span class="variable">$this</span>-><span class="variable">rpcUrl</span> = <span class="function">config</span>(<span class="string">'tpix.blockchain.rpc_url'</span>);
        <span class="variable">$this</span>-><span class="variable">chainId</span> = <span class="function">config</span>(<span class="string">'tpix.blockchain.chain_id'</span>);
    }

    <span class="comment">/**
     * ส่ง RPC request ไปยัง blockchain
     */</span>
    <span class="keyword">public function</span> <span class="function">rpcCall</span>(<span class="type">string</span> <span class="variable">$method</span>, <span class="type">array</span> <span class="variable">$params</span> = []): <span class="type">mixed</span>
    {
        <span class="variable">$response</span> = Http::<span class="function">post</span>(<span class="variable">$this</span>-><span class="variable">rpcUrl</span>, [
            <span class="string">'jsonrpc'</span> => <span class="string">'2.0'</span>,
            <span class="string">'method'</span> => <span class="variable">$method</span>,
            <span class="string">'params'</span> => <span class="variable">$params</span>,
            <span class="string">'id'</span> => <span class="number">1</span>,
        ]);

        <span class="keyword">return</span> <span class="variable">$response</span>-><span class="function">json</span>(<span class="string">'result'</span>);
    }

    <span class="comment">/**
     * ดึงยอดคงเหลือของ address
     */</span>
    <span class="keyword">public function</span> <span class="function">getBalance</span>(<span class="type">string</span> <span class="variable">$address</span>): <span class="type">string</span>
    {
        <span class="variable">$balance</span> = <span class="variable">$this</span>-><span class="function">rpcCall</span>(<span class="string">'eth_getBalance'</span>, [<span class="variable">$address</span>, <span class="string">'latest'</span>]);

        <span class="comment">// แปลงจาก hex Wei เป็น TPIX</span>
        <span class="variable">$wei</span> = <span class="function">hexdec</span>(<span class="variable">$balance</span>);
        <span class="keyword">return</span> <span class="function">bcdiv</span>(<span class="variable">$wei</span>, <span class="string">'1000000000000000000'</span>, <span class="number">18</span>);
    }

    <span class="comment">/**
     * ดึงหมายเลข block ปัจจุบัน
     */</span>
    <span class="keyword">public function</span> <span class="function">getBlockNumber</span>(): <span class="type">int</span>
    {
        <span class="variable">$hex</span> = <span class="variable">$this</span>-><span class="function">rpcCall</span>(<span class="string">'eth_blockNumber'</span>);
        <span class="keyword">return</span> <span class="function">hexdec</span>(<span class="variable">$hex</span>);
    }

    <span class="comment">/**
     * ตรวจสอบว่า RPC เชื่อมต่อได้หรือไม่
     */</span>
    <span class="keyword">public function</span> <span class="function">isConnected</span>(): <span class="type">bool</span>
    {
        <span class="keyword">try</span> {
            <span class="variable">$this</span>-><span class="function">getBlockNumber</span>();
            <span class="keyword">return</span> <span class="keyword">true</span>;
        } <span class="keyword">catch</span> (\Exception <span class="variable">$e</span>) {
            <span class="keyword">return</span> <span class="keyword">false</span>;
        }
    }
}</pre>
                    </div>
                </div>
            </div>

            {{-- Test Connection --}}
            <div class="rounded-xl p-8 border border-tr-border bg-tr-surface">
                <h3 class="text-2xl font-bold text-tr-ink mb-4 flex items-center gap-3">
                    <span class="w-10 h-10 rounded-xl flex items-center justify-center text-tr-gold-ink bg-tr-raised border border-tr-gold-line"><i class="fas fa-plug" aria-hidden="true"></i></span>
                    Step 4: ทดสอบการเชื่อมต่อ
                </h3>

                <div class="code-block">
                    <div class="code-header">
                        <div class="code-dot bg-tr-danger-fill"></div>
                        <div class="code-dot bg-tr-warning-fill"></div>
                        <div class="code-dot bg-tr-success-fill"></div>
                        <span class="text-xs ml-3" style="color:#a1a1aa">php artisan tinker</span>
                    </div>
                    <div class="code-content">
<pre><span class="comment">// Test Web3 connection</span>
<span class="variable">$web3</span> = <span class="function">app</span>(App\Services\TPIX\Web3Service::<span class="keyword">class</span>);

<span class="comment">// ตรวจสอบการเชื่อมต่อ</span>
<span class="variable">$web3</span>-><span class="function">isConnected</span>();
<span class="comment">// => true</span>

<span class="comment">// ดึง block number ปัจจุบัน</span>
<span class="variable">$web3</span>-><span class="function">getBlockNumber</span>();
<span class="comment">// => 12345</span>

<span class="comment">// ดึงยอดคงเหลือ</span>
<span class="variable">$web3</span>-><span class="function">getBalance</span>(<span class="string">'0xYourAddress'</span>);
<span class="comment">// => "1000000.000000000000000000"</span></pre>
                    </div>
                </div>
            </div>

            {{-- Summary --}}
            <div class="rounded-xl p-8 text-tr-ink bg-tr-navy">
                <h3 class="text-2xl font-bold mb-4 flex items-center gap-3">
                    <i class="fas fa-champagne-glasses text-tr-gold-ink mr-2" aria-hidden="true"></i>Deployment Complete!
                </h3>
                <p class="text-tr-muted mb-6">
                    ยินดีด้วย! ระบบ TPIX Blockchain พร้อมใช้งานแล้ว
                </p>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div class="rounded-xl p-4 text-center bg-tr-sunken">
                        <div class="text-3xl mb-2"><i class="fas fa-cubes text-tr-gold-ink" aria-hidden="true"></i></div>
                        <div class="font-semibold">Blockchain</div>
                        <div class="text-sm text-tr-muted">4 Validators Running</div>
                    </div>
                    <div class="rounded-xl p-4 text-center bg-tr-sunken">
                        <div class="text-3xl mb-2"><i class="fas fa-file-lines text-tr-gold-ink" aria-hidden="true"></i></div>
                        <div class="font-semibold">Smart Contracts</div>
                        <div class="text-sm text-tr-muted">4 Contracts Deployed</div>
                    </div>
                    <div class="rounded-xl p-4 text-center bg-tr-sunken">
                        <div class="text-3xl mb-2"><i class="fas fa-link text-tr-gold-ink" aria-hidden="true"></i></div>
                        <div class="font-semibold">Laravel</div>
                        <div class="text-sm text-tr-muted">Fully Integrated</div>
                    </div>
                </div>

                <div class="mt-6 flex flex-wrap gap-4">
                    <a href="{{ route('admin.tpix.deployment.index') }}"
                       class="px-6 py-3 text-tr-success font-semibold rounded-xl hover:bg-tr-sunken transition bg-tr-surface">
                        <i class="fas fa-screwdriver-wrench text-tr-gold-ink mr-2" aria-hidden="true"></i>ไปหน้า Deployment Wizard
                    </a>
                    <a href="{{ route('admin.tpix.dashboard') }}"
                       class="px-6 py-3 text-tr-ink font-semibold rounded-xl hover:bg-tr-sunken transition border border-tr-border bg-tr-sunken">
                        <i class="fas fa-chart-simple text-tr-gold-ink mr-2" aria-hidden="true"></i>TPIX Dashboard
                    </a>
                </div>
            </div>
        </div>

    </div>
</div>
@endsection
