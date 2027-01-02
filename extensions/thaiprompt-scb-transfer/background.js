/**
 * ตัวกลางส่งไฟล์จากหน้า Thaiprompt ไปหน้า SCB
 *
 * ไฟล์อยู่ใน storage.session (หน่วยความจำ หายเมื่อปิด Chrome) ไม่เกิน 30 นาที และไม่ส่งออกไปที่อื่น
 * storage.local เก็บแค่เลขรอบที่เคยใส่ในหน้า SCB แล้ว เพื่อเตือนก่อนใส่ซ้ำ
 */
const TTL_MS = 30 * 60_000;
const SCB_URL = 'https://www.scbbusinessanywhere.com/';
const THAIPROMPT = 'https://main.thaiprompt.online/admin/withdrawal-batches/';

async function pending() {
  const { job } = await chrome.storage.session.get('job');
  if (!job) return null;
  if (Date.now() - job.at > TTL_MS) {
    await chrome.storage.session.remove('job');
    return null;
  }
  return job;
}

async function sentAt(ref) {
  const { sent = {} } = await chrome.storage.local.get('sent');
  return sent[ref] || null;
}

const handlers = {
  async status(msg, from) {
    return from === 'thaiprompt' ? { sentAt: await sentAt(msg.ref) } : null;
  },
  async queue(msg, from) {
    if (from !== 'thaiprompt') return null;
    await chrome.storage.session.set({ job: { ...msg.job, at: Date.now() } });
    await chrome.tabs.create({ url: SCB_URL });
    return { ok: true };
  },
  async pending(_msg, from) {
    if (from !== 'scb') return null;
    const job = await pending();
    return job && { job, sentAt: await sentAt(job.batch.ref) };
  },
  async placed(msg, from) {
    if (from !== 'scb') return null;
    const { sent = {} } = await chrome.storage.local.get('sent');
    const latest = Object.entries({ ...sent, [msg.ref]: Date.now() }).sort((a, b) => b[1] - a[1]).slice(0, 500);
    await chrome.storage.local.set({ sent: Object.fromEntries(latest) });
    await chrome.storage.session.remove('job');
    return { ok: true };
  },
  async discard(_msg, from) {
    if (from !== 'scb') return null;
    await chrome.storage.session.remove('job');
    return { ok: true };
  },
};

chrome.runtime.onMessage.addListener((msg, sender, reply) => {
  const url = sender.url || '';
  const from = url.startsWith(THAIPROMPT) ? 'thaiprompt' : url.startsWith(SCB_URL) ? 'scb' : null;
  const handler = Object.hasOwn(handlers, msg?.type) ? handlers[msg.type] : null;
  if (!handler || !from) return false;
  handler(msg, from).then(reply, () => reply(null));
  return true;
});
