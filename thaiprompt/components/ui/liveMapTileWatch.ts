/**
 * liveMapTileWatch — ตัวเฝ้าว่าแผนที่ได้ภาพพื้นจริงหรือเปล่า (โค้ดที่วิ่งในหน้าแผนที่ของ LiveMap)
 *
 * เดิมหน้าแผนที่สลับไปใช้แผนที่สำรองเฉพาะตอนไฟล์สไตล์โหลดไม่ได้ ถ้าสไตล์มาแล้วแต่ภาพพื้นไม่มา
 * ผู้ซื้อเห็นแค่หมุดลอยบนพื้นว่าง
 *
 * กติกา (นับเฉพาะตอนยังไม่เคยได้ภาพพื้นเลย — เคยได้แล้วเน็ตหลุดทีหลังไม่สลับ):
 *   - พลาดครบ TILE_FAIL_LIMIT ครั้ง → สลับทันที
 *   - ครบ TILE_WAIT_MS หลังสไตล์โหลดเสร็จ แล้วมีพลาดอย่างน้อย 1 ครั้ง → สลับ (รายการภาพพื้นโหลดไม่ได้ = พลาดครั้งเดียวแล้วเงียบ)
 *
 * เก็บเป็นข้อความเพราะต้องฝังในหน้า HTML — ห้ามใช้ Function.toString() (Hermes ไม่เก็บซอร์สไว้)
 */

export const TILE_FAIL_LIMIT = 4;
export const TILE_WAIT_MS = 12_000;

export const TILE_WATCH_JS = `function tileWatch(onBroken,limit,waitMs){
    var errors=0,ok=0,done=false,timer=null;
    function finish(){if(done)return;done=true;clearTimeout(timer);onBroken();}
    return {
      start:function(){errors=0;ok=0;done=false;clearTimeout(timer);timer=setTimeout(function(){if(errors>0&&ok===0)finish();},waitMs);},
      error:function(){errors++;if(ok===0&&errors>=limit)finish();},
      loaded:function(){ok++;},
      stop:function(){done=true;clearTimeout(timer);}
    };
  }`;
