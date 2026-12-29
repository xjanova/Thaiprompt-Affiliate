/**
 * แท็บทำงานเพียงแท็บเดียวของส่วนขยาย
 * ส่วนขยายสร้างเอง จำ id ไว้ใน chrome.storage.session และไม่แตะแท็บอื่นเลย
 */
import { JobError, sleep } from './util.js';

const BLANK = 'about:blank';

async function createWorkerTab() {
  let tab;
  try {
    tab = await chrome.tabs.create({ url: BLANK, active: false });
  } catch {
    // ไม่มีหน้าต่าง Chrome เปิดอยู่ จึงเปิดหน้าต่างใหม่โดยไม่แย่งโฟกัส
    const win = await chrome.windows.create({ url: BLANK, focused: false });
    tab = win.tabs[0];
  }
  await chrome.storage.session.set({ workerTabId: tab.id });
  // ปิดเสียง และกันไม่ให้ Memory Saver พักแท็บนี้
  await chrome.tabs.update(tab.id, { muted: true, autoDiscardable: false });
  return tab.id;
}

/**
 * คืน id ของแท็บทำงาน สร้างใหม่ถ้าถูกปิดไปแล้ว
 * ถ้ามีคนพาแท็บนี้ไปเปิดเว็บอื่น ถือว่าเป็นแท็บของคนนั้นแล้ว และเปิดแท็บใหม่แทน
 */
async function getWorkerTab(isPlatformUrl) {
  const { workerTabId } = await chrome.storage.session.get('workerTabId');
  if (workerTabId !== undefined) {
    try {
      const tab = await chrome.tabs.get(workerTabId);
      const url = tab.url || BLANK;
      if (url === BLANK || isPlatformUrl(url)) return workerTabId;
    } catch {
      // แท็บถูกปิดไปแล้ว
    }
  }
  return createWorkerTab();
}

/**
 * เปิด url ในแท็บทำงาน โดยล้างเป็นหน้าว่างก่อนเสมอ
 * เพื่อไม่ให้อ่านข้อมูลหรือ URL ของหน้าก่อนหน้าโดยเข้าใจผิด
 */
export async function openInWorkerTab(url, isPlatformUrl) {
  const tabId = await getWorkerTab(isPlatformUrl);
  await chrome.tabs.update(tabId, { url: BLANK });
  for (let i = 0; ; i++) {
    const tab = await chrome.tabs.get(tabId);
    if (tab.url === BLANK && tab.status === 'complete') break;
    if (i >= 25) {
      await replaceWorkerTab();
      throw new JobError('timeout', 'แท็บทำงานค้าง เปิดแท็บใหม่แทนแล้ว');
    }
    await sleep(200);
  }
  await chrome.tabs.update(tabId, { url });
  return tabId;
}

/** กลับไปหน้าว่างหลังจบงาน เพื่อคืนหน่วยความจำ */
export async function clearWorkerTab() {
  const { workerTabId } = await chrome.storage.session.get('workerTabId');
  if (workerTabId === undefined) return;
  await chrome.tabs.update(workerTabId, { url: BLANK }).catch(() => {});
}

/** ยกแท็บที่เปิดอยู่ให้คนทำต่อ งานถัดไปจะเปิดแท็บใหม่ */
export async function releaseWorkerTab() {
  await chrome.storage.session.remove('workerTabId');
}

/**
 * เปลี่ยนแท็บทำงานที่ค้าง
 * เปิดแท็บใหม่ก่อนปิดแท็บเก่าเสมอ เพราะถ้าปิดแท็บสุดท้าย Chrome จะปิดตัวไปด้วย
 */
export async function replaceWorkerTab() {
  const { workerTabId } = await chrome.storage.session.get('workerTabId');
  await createWorkerTab();
  if (workerTabId !== undefined) await chrome.tabs.remove(workerTabId).catch(() => {});
}
