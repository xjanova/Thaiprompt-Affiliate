/**
 * วัดระดับเสียงของไมค์และเสียงคลิปที่กำลังส่ง ให้เจ้าของเสียงเห็นว่ามีเสียงเข้าจริง
 * ใช้วัดอย่างเดียว ไม่ได้ต่อออกลำโพง จึงไม่มีเสียงสะท้อน
 */
export class SoundMeter {
    #ctx = null;

    #inputs = new Map();

    /** ระดับ 0 ถึง 1 ของแทร็กนี้ในช่วงเสี้ยววินาทีล่าสุด (ไม่มีแทร็ก = 0) */
    level(key, track) {
        let input = this.#inputs.get(key);
        if (input?.track !== track) {
            input?.node.disconnect();
            this.#inputs.delete(key);
            input = null;
        }
        if (!track || track.readyState !== 'live') return 0;
        if (!input) {
            this.#ctx ??= new AudioContext();
            const node = this.#ctx.createMediaStreamSource(new MediaStream([track]));
            const scope = this.#ctx.createAnalyser();
            scope.fftSize = 2048;
            node.connect(scope);
            input = { track, node, scope, wave: new Float32Array(scope.fftSize) };
            this.#inputs.set(key, input);
        }
        if (this.#ctx.state === 'suspended') this.#ctx.resume().catch(() => {});
        input.scope.getFloatTimeDomainData(input.wave);
        let peak = 0;
        for (const v of input.wave) peak = Math.max(peak, Math.abs(v));
        return Math.min(1, peak);
    }

    /** เสียงเตือนสั้น ๆ เบา ๆ: hand = ยกมือ (ขึ้นสูง) · door = มีคนรอหน้าห้อง (ลงต่ำ) · time = หมดเวลาพูด · win = วงล้อหยุด */
    chime(kind) {
        this.#ctx ??= new AudioContext();
        const ctx = this.#ctx;
        if (ctx.state === 'suspended') ctx.resume().catch(() => {});
        ({ door: [784, 587], time: [880, 880, 880], win: [523, 659, 784, 1047] }[kind] || [659, 880]).forEach((hz, i) => {
            const at = ctx.currentTime + i * .16;
            const tone = ctx.createOscillator();
            const gain = ctx.createGain();
            tone.frequency.value = hz;
            gain.gain.setValueAtTime(0, at);
            gain.gain.linearRampToValueAtTime(.09, at + .015);
            gain.gain.exponentialRampToValueAtTime(.0001, at + .45);
            tone.connect(gain).connect(ctx.destination);
            tone.start(at);
            tone.stop(at + .5);
        });
    }

    close() {
        this.#inputs.forEach((input) => input.node.disconnect());
        this.#inputs.clear();
        this.#ctx?.close().catch(() => {});
        this.#ctx = null;
    }
}
