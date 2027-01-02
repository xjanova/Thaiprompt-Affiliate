/**
 * หน้า SCB Business Anywhere: ใส่ไฟล์ที่ตรวจแล้วในช่องอัปโหลดของหน้า Import Files
 *
 * ทำแค่นั้น — ไม่กดถัดไป ไม่ส่งข้อมูล ไม่อนุมัติ ไม่อ่านหรือกรอกรหัสผ่าน/OTP
 */
(async () => {
  const ask = (msg) => chrome.runtime.sendMessage(msg).catch(() => null);
  const found = await ask({ type: 'pending' });
  if (!found) return;

  const { panel, baht } = globalThis.TpScb;
  const { job } = found;
  const { batch } = job;
  const ui = panel('ไฟล์โอนจาก Thaiprompt');

  /** ช่องไฟล์มักถูกซ่อนไว้หลังปุ่ม และอาจอยู่ใน shadow DOM แบบเปิด */
  function fileInputs(root = document) {
    const list = [...root.querySelectorAll('input[type=file]')];
    for (const el of root.querySelectorAll('*')) if (el.shadowRoot) list.push(...fileInputs(el.shadowRoot));
    return list.filter((input) => !input.disabled);
  }

  const accepts = (input) => !input.accept || /(\.txt|text\/plain|text\/\*|\*\/\*)/i.test(input.accept);

  function home(problem) {
    ui.clear();
    ui.line(`รอบ ${batch.ref} · ${batch.items.length} รายการ · ${baht(batch.total)}`);
    ui.line(job.name);
    if (found.sentAt) ui.line(`เคยใส่รอบนี้แล้วเมื่อ ${new Date(found.sentAt).toLocaleString('th-TH')}`, 'warn');
    ui.line('ไปที่ การชำระและโอนเงิน → Import Files แล้วกดปุ่มนี้');
    if (problem) ui.line(problem, 'bad');
    ui.button('ใส่ไฟล์ในหน้านี้', place, true);
    ui.button('ไม่ส่งแล้ว ทิ้งไฟล์', async () => { await ask({ type: 'discard' }); ui.remove(); });
  }

  async function place() {
    const inputs = fileInputs().filter(accepts);
    if (inputs.length !== 1) {
      home(inputs.length ? 'หน้านี้มีช่องไฟล์มากกว่าหนึ่งช่อง เปิดหน้า Import Files ให้ตรงก่อน' : 'ไม่พบช่องอัปโหลด เปิดหน้า Import Files ก่อน');
      return;
    }
    // ถามใหม่ทุกครั้ง: ไฟล์อาจหมดอายุ หรือถูกใส่ไปแล้วจากอีกแท็บ
    const now = await ask({ type: 'pending' });
    if (!now || now.job.at !== job.at) {
      ui.clear();
      ui.line('ไฟล์นี้หมดอายุหรือถูกใส่จากแท็บอื่นแล้ว กลับไปส่งใหม่จากหน้ารอบโอน', 'bad');
      return;
    }
    // จดก่อนใส่ — ถ้าหลุดกลางทาง ครั้งหน้าต้องมีคำเตือนเสมอ
    if (!await ask({ type: 'placed', ref: batch.ref })) {
      home('ส่วนขยายไม่ตอบ โหลดหน้านี้ใหม่แล้วลองอีกครั้ง');
      return;
    }

    const bytes = Uint8Array.from(atob(job.data), (c) => c.charCodeAt(0));
    const transfer = new DataTransfer();
    transfer.items.add(new File([bytes], job.name, { type: 'text/plain' }));
    inputs[0].files = transfer.files;
    inputs[0].dispatchEvent(new Event('input', { bubbles: true, composed: true }));
    inputs[0].dispatchEvent(new Event('change', { bubbles: true, composed: true }));

    ui.clear();
    ui.line(`ใส่ไฟล์ ${job.name} แล้ว`, 'good');
    ui.line('ก่อนอนุมัติ หน้า SCB ต้องแสดงตรงกันทุกข้อ');
    ui.line(`จำนวน ${batch.items.length} รายการ`);
    ui.line(`ยอดรวม ${baht(batch.total)}`);
    ui.line(`บัญชีตัดเงิน ${batch.payer}`);
    ui.line('ถ้าไม่เห็นชื่อไฟล์ในหน้า SCB ให้เลือกไฟล์เองจากปุ่มของ SCB', 'warn');
    ui.button('ปิดกล่องนี้', () => ui.remove());
  }

  home();
})();
