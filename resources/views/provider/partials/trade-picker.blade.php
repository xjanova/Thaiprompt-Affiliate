{{--
    เลือกประเภทงานที่รับ + ความถนัดของแต่ละประเภท
    ตัวแปร: $categories, $tradeGroups (จัดกลุ่มแล้ว), $pickedCategories, $skillForms (ProviderSkills::form), $pickedSkills
    - ความถนัดใช้ตัวเลือกชุดเดียวกับที่ลูกค้าตอบ ไม่เลือก = รับทุกแบบ
    - ตัวเลือกของทุกอาชีพส่งมาเป็น JSON แล้ววาดเฉพาะอาชีพที่ติ๊ก (หน้าไม่หนัก)
--}}
@php
    $pvTrades = $categories->map(fn ($c) => [
        'id' => (int) $c->id,
        'name' => $c->name,
        'art' => \App\Support\TradeArt::small($c),
        'find' => mb_strtolower($c->name.' '.app(\App\Services\ServiceTrades\TradeCatalog::class)->keywordsFor($c)),
        'form' => $skillForms[$c->id],
    ])->values();
    $pvPicker = [
        'picked' => $pickedCategories,
        // {} ไม่ใช่ [] ใน JavaScript — ค่าว่างต้องเป็นออบเจกต์
        'skills' => (object) $pickedSkills,
        'max' => 10,
    ];
@endphp
@if($categories->isEmpty())
    <p class="nvm-note"><svg class="nvm-ico"><use href="#nvm-i-info"/></svg>ยังไม่มีประเภทงานให้เลือก กรุณาแจ้งทีมงาน</p>
@else
    <script type="application/json" id="pv-trade-data">{!! json_encode($pvTrades, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) !!}</script>
    <div class="nvm-pv-stack" x-data="pvTradePicker(@js($pvPicker))">
        <p class="nvm-desc">เลือกได้ไม่เกิน 10 ประเภท ระบบส่งเฉพาะงานที่ตรงกับที่เลือก <b class="nvm-num" x-text="'เลือกแล้ว ' + picked.length"></b></p>
        <div class="nvm-field">
            <label class="nvm-sr" for="pv-trade-q">ค้นหาประเภทงาน</label>
            <input id="pv-trade-q" class="nvm-input" type="search" x-model.debounce.150ms="q" x-on:keydown.enter.prevent placeholder="ค้นหา เช่น ล้างแอร์ สอนคณิต ขับรถ" autocomplete="off">
        </div>
        <div class="nvm-pv-pick" role="group" aria-label="ประเภทงานที่รับ">
            @foreach($tradeGroups as $groupName => $groupCategories)
                <div class="nvm-pv-group" x-show="any(@js(collect($groupCategories)->map(fn ($c) => (int) $c->id)->all()))">
                    <h3>{{ $groupName }}</h3>
                    <div class="nvm-opts nvm-pv-trades">
                        @foreach($groupCategories as $category)
                            @php $tradeIcon = \App\Support\TradeArt::small($category); @endphp
                            <label class="nvm-opt" x-show="shown({{ (int) $category->id }})">
                                <input type="checkbox" name="categories[]" value="{{ $category->id }}" x-model.number="picked" :disabled="full && ! picked.includes({{ (int) $category->id }})" @checked(in_array((int) $category->id, $pickedCategories, true))>
                                @if($tradeIcon)<img src="{{ $tradeIcon }}" alt="" width="44" height="44" loading="lazy">@endif
                                <b>{{ $category->name }}</b>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
            <p class="nvm-desc" x-show="q.trim() && ! hits.length" x-cloak>ไม่พบงานที่ตรงกับคำค้น ลองคำอื่น หรือเลือกบริการอื่น ๆ</p>
        </div>

        <template x-if="picked.length">
            <div class="nvm-pv-skills" data-tour="provider.trades.skills">
                <div><b>บอกความถนัด</b><p class="nvm-desc">เลือกเฉพาะที่ทำได้ งานที่ไม่ตรงจะไม่ส่งมา ถ้าไม่เลือกเลย ระบบถือว่ารับทุกแบบ</p></div>
                <template x-for="id in picked" :key="id">
                    <details class="nvm-pv-skill" :open="picked.length === 1">
                        <summary>
                            <img x-show="trade(id).art" :src="trade(id).art" alt="" width="36" height="36">
                            <span><b x-text="trade(id).name"></b><small x-text="summary(id)"></small></span>
                            <svg class="nvm-ico"><use href="#nvm-i-chev"/></svg>
                        </summary>
                        <div class="nvm-pv-skill__in">
                            <fieldset class="nvm-field">
                                <legend class="nvm-label" x-text="trade(id).form.topic.label"></legend>
                                <div class="nvm-pv-chips">
                                    <template x-for="o in trade(id).form.topic.options" :key="o.key">
                                        <label class="nvm-pv-chip"><input type="checkbox" :name="'skills[' + id + '][topics][]'" :value="o.key" x-model="skills[id].topics"><span x-text="o.label"></span></label>
                                    </template>
                                </div>
                            </fieldset>
                            <template x-for="m in trade(id).form.match" :key="m.key">
                                <fieldset class="nvm-field">
                                    <legend class="nvm-label" x-text="m.label"></legend>
                                    <div class="nvm-pv-chips">
                                        <template x-for="o in m.options" :key="o.key">
                                            <label class="nvm-pv-chip"><input type="checkbox" :name="'skills[' + id + '][match][' + m.key + '][]'" :value="o.key" x-model="skills[id].match[m.key]"><span x-text="o.label"></span></label>
                                        </template>
                                    </div>
                                </fieldset>
                            </template>
                            <div class="nvm-field nvm-pv-years">
                                <label class="nvm-label" :for="'pv-years-' + id">ประสบการณ์ <small>ลูกค้าเห็นก่อนเรียก</small></label>
                                <span><input :id="'pv-years-' + id" class="nvm-input nvm-num" type="number" inputmode="numeric" min="0" max="60" :name="'skills[' + id + '][years]'" x-model="skills[id].years" placeholder="0"><b>ปี</b></span>
                            </div>
                            <div class="nvm-field" data-tour="provider.trades.scope">
                                <label class="nvm-label" :for="'pv-does-' + id">ขอบเขตงานที่ทำได้ <small>ลูกค้าเห็นก่อนเรียก</small></label>
                                <textarea :id="'pv-does-' + id" class="nvm-input nvm-textarea" rows="2" maxlength="300" :name="'skills[' + id + '][does]'" x-model="skills[id].does" placeholder="เช่น ล้างแอร์ผนังทุกยี่ห้อ ขึ้นที่สูงได้ไม่เกินสองชั้น"></textarea>
                            </div>
                            <div class="nvm-field">
                                <label class="nvm-label" :for="'pv-not-' + id">งานที่ไม่รับ <small>ไม่บังคับ</small></label>
                                <textarea :id="'pv-not-' + id" class="nvm-input nvm-textarea" rows="2" maxlength="300" :name="'skills[' + id + '][not]'" x-model="skills[id].not" placeholder="เช่น ไม่รับแอร์ฝังฝ้า ไม่รับย้ายเครื่อง"></textarea>
                            </div>
                        </div>
                    </details>
                </template>
            </div>
        </template>
    </div>
    @once
        @push('scripts')
            <script>
            /** เลือกอาชีพ + ความถนัด (ข้อมูลอาชีพอยู่ใน #pv-trade-data) */
            window.pvTradePicker = function (cfg) {
                const trades = JSON.parse(document.getElementById('pv-trade-data').textContent);
                const byId = new Map(trades.map((t) => [t.id, t]));
                return {
                    q: '', max: cfg.max, skills: {},
                    picked: cfg.picked.filter((id) => byId.has(id)),
                    init() {
                        // เตรียมช่องของทุกอาชีพไว้ก่อน (x-model ต้องมีอาร์เรย์ให้ผูก)
                        trades.forEach((t) => {
                            const had = cfg.skills[t.id] || {};
                            const match = {};
                            t.form.match.forEach((m) => { match[m.key] = Object.values((had.match || {})[m.key] || {}).map(String); });
                            this.skills[t.id] = { topics: Object.values(had.topics || {}).map(String), match: match, years: had.years || '', does: had.does || '', not: had.not || '' };
                        });
                    },
                    trade(id) { return byId.get(id); },
                    get full() { return this.picked.length >= this.max; },
                    get hits() {
                        const q = this.q.trim().toLowerCase();
                        return q ? trades.filter((t) => t.find.includes(q)).map((t) => t.id) : trades.map((t) => t.id);
                    },
                    shown(id) { return this.hits.includes(id); },
                    any(ids) { return ids.some((id) => this.hits.includes(id)); },
                    summary(id) {
                        const s = this.skills[id];
                        const n = s.topics.length + Object.values(s.match).reduce((sum, list) => sum + list.length, 0);
                        return (n ? 'เลือกความถนัดไว้ ' + n + ' ข้อ' : 'รับทุกแบบ') + (Number(s.years) > 0 ? ' · ประสบการณ์ ' + Number(s.years) + ' ปี' : '') + (s.does.trim() ? ' · บอกขอบเขตงานแล้ว' : '');
                    },
                };
            };
            </script>
        @endpush
    @endonce
@endif
@error('categories')<span class="nvm-err">{{ $message }}</span>@enderror
@if($errors->has('skills.*'))<span class="nvm-err">{{ $errors->first('skills.*') }}</span>@endif
