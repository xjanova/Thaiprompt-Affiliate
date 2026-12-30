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

    close() {
        this.#inputs.forEach((input) => input.node.disconnect());
        this.#inputs.clear();
        this.#ctx?.close().catch(() => {});
        this.#ctx = null;
    }
}
