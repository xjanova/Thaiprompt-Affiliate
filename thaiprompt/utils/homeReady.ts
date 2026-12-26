/**
 * "หน้าหลักขึ้นแล้วหรือยัง" — กันหน้าที่แจ้งเตือนพาไปหายตอนเปิดแอปใหม่ (2026-12-25)
 *
 * เปิดแอปใหม่: หน้าต้อนรับ (app/index) พาคนที่ล็อกอินอยู่ไปแท็บหลักด้วย replace
 * ถ้าแจ้งเตือน push หน้างานเข้าไปก่อนจังหวะนั้น replace จะทับหน้างานทิ้ง → กด "รับงาน" แล้วค้างหน้าแรก งานไม่ถูกรับ
 * จึงให้รอแท็บหลักขึ้นก่อนแล้วค่อยเปิดหน้างาน · เปิดแอปมานานแล้ว = ไม่รอ
 */

/** รอได้เฉพาะช่วงเพิ่งเปิดแอปเท่านี้ (เปิดด้วยลิงก์จะไม่มีแท็บหลักให้รอ) */
export const LAUNCH_WINDOW_MS = 20_000;
/** รอแต่ละครั้งไม่เกินเท่านี้ แล้วไปต่อเลย */
export const HOME_WAIT_MS = 5_000;

let launchedAt = Date.now();
let ready = false;
const waiters = new Set<() => void>();

/** แท็บหลักแสดงแล้ว (การ replace จากหน้าต้อนรับจบไปแล้ว) */
export const markHomeReady = (): void => {
  ready = true;
  waiters.forEach((go) => go());
  waiters.clear();
};

export const waitForHome = (now: number = Date.now()): Promise<void> => {
  if (ready || now - launchedAt >= LAUNCH_WINDOW_MS) return Promise.resolve();
  return new Promise((resolve) => {
    const go = () => {
      clearTimeout(timer);
      waiters.delete(go);
      resolve();
    };
    const timer = setTimeout(go, HOME_WAIT_MS);
    waiters.add(go);
  });
};

/** เริ่มนับใหม่เหมือนเพิ่งเปิดแอป (ใช้ในเทสต์) */
export const resetHomeReady = (): void => {
  launchedAt = Date.now();
  ready = false;
  waiters.clear();
};
