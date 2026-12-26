<?php

namespace App\Database;

use Closure;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\MySqlConnection;
use PDOException;
use Throwable;

/**
 * 🔒 (2026-12-22) กันเงินผิดเมื่อฐานข้อมูลชนล็อก — ด่านกลางของทั้งระบบ
 *
 * MySQL ย้อน transaction "ทั้งก้อน" เมื่อ deadlock แต่ Laravel ยังนับว่าเปิดอยู่
 * โค้ดที่จับ exception แล้วทำต่อ (เช่น "แจ้งเตือนล้มห้ามกระทบการจ่ายเงิน") จึงเขียนส่วนที่เหลือแบบ autocommit
 * = ตอบว่าจ่ายสำเร็จแต่ออเดอร์ยังไม่จ่าย / ออเดอร์เป็นคืนเงินแล้วแต่ลูกค้าไม่ได้เงิน / ร้านได้เงินซ้ำ
 *
 * ชนล็อกแล้ว connection นี้ปฏิเสธทุกคำสั่งต่อจากนั้น จนกว่า transaction ชั้นนอกสุดจะจบ (แบบเดียวกับ PostgreSQL)
 * → ทั้งก้อนล้มหรือลองใหม่พร้อมกันเสมอ ไม่ว่าจุดไหนจะกลืน exception ไว้
 * การเชื่อมต่อหลุดกลาง transaction ใช้กติกาเดียวกัน แต่ไม่ลองใหม่ให้ (ทั้งก้อนล้ม)
 *
 * ลงทะเบียนที่ AppServiceProvider::register()
 */
class GuardedMySqlConnection extends MySqlConnection
{
    /** สาเหตุที่ transaction ปัจจุบันใช้ต่อไม่ได้แล้ว (null = ปกติ) */
    private ?Throwable $abortedBy = null;

    /** จำนวน closure ของ transaction() ที่กำลังทำงานซ้อนกันอยู่ — ไม่ขึ้นกับตัวนับชั้นที่โค้ดภายนอกรีเซ็ตได้ */
    private int $runningCallbacks = 0;

    public function transaction(Closure $callback, $attempts = 1)
    {
        return parent::transaction(function ($connection) use ($callback) {
            $this->runningCallbacks++;

            try {
                $result = $callback($connection);

                // ข้างในกลืน exception ไว้แล้วจบปกติ → ห้าม commit งานที่หายไปแล้ว
                $this->throwIfAborted();

                return $result;
            } catch (Throwable $e) {
                // error อื่นที่ตามมาหลังงานถูกย้อนไม่ใช่สาเหตุจริง → โยนเป็นการชนล็อก ชั้นนอกสุดจะได้ลองใหม่
                if ($this->isAborted() && ! $this->causedByConcurrencyError($e)) {
                    throw $this->abortedException($e);
                }

                throw $e;
            } finally {
                $this->runningCallbacks--;
            }
        }, $attempts);
    }

    public function beginTransaction()
    {
        $this->throwIfAborted();

        parent::beginTransaction();
    }

    public function commit()
    {
        $this->throwIfAborted();

        parent::commit();
    }

    protected function run($query, $bindings, Closure $callback)
    {
        $this->throwIfAborted();

        try {
            return parent::run($query, $bindings, $callback);
        } catch (Throwable $e) {
            // การเชื่อมต่อหลุดกลางทาง (kill / รีสตาร์ต) ฐานข้อมูลก็ย้อนทั้งก้อนเหมือนกัน — ถ้าปล่อยผ่าน คำสั่งถัดไปจะต่อใหม่แล้วเขียนแบบ autocommit
            // เฉพาะ error จากฐานข้อมูลจริง (PDOException) — โค้ดที่ดักก่อนส่งคำสั่งล้มเอง ฐานข้อมูลยังไม่ได้ย้อนอะไร
            if ($this->transactions > 0 && $e instanceof PDOException
                && ($this->causedByConcurrencyError($e) || $this->causedByLostConnection($e))) {
                $this->abortedBy ??= $e;
            }

            throw $e;
        }
    }

    protected function performRollBack($toLevel)
    {
        // savepoint หายไปพร้อม transaction แล้ว ไม่มีอะไรให้ย้อน (ให้ Laravel ลดตัวนับชั้นตามปกติ)
        if ($toLevel > 0 && $this->isAborted()) {
            return;
        }

        try {
            parent::performRollBack($toLevel);
        } catch (Throwable $e) {
            // 1305 SAVEPOINT ... does not exist / การเชื่อมต่อหลุด = ฐานข้อมูลปิด transaction ไปแล้วโดยที่เราไม่รู้
            if ($toLevel > 0 && (str_contains($e->getMessage(), '1305 SAVEPOINT') || $this->causedByLostConnection($e))) {
                $this->abortedBy = $e;

                return;
            }

            throw $e;
        }
    }

    /**
     * transaction ปัจจุบันถูกฐานข้อมูลย้อนไปแล้วหรือไม่ (จบชั้นนอกสุดแล้ว = กลับมาใช้ได้ตามปกติ)
     */
    private function isAborted(): bool
    {
        if ($this->abortedBy !== null && $this->transactions === 0 && $this->runningCallbacks === 0) {
            $this->abortedBy = null;
        }

        return $this->abortedBy !== null;
    }

    /**
     * @throws PDOException
     */
    private function throwIfAborted(): void
    {
        if ($this->isAborted()) {
            throw $this->abortedException();
        }
    }

    private function abortedException(?Throwable $previous = null): PDOException
    {
        // ใช้ข้อความชั้นในสุดจากฐานข้อมูล — ไม่มีคำสั่ง SQL หรือค่าที่ผูกหลุดไปถึงหน้าจอ
        for ($root = $this->abortedBy; $root->getPrevious() !== null;) {
            $root = $root->getPrevious();
        }

        $message = 'Transaction was already rolled back by the database: '.$root->getMessage();
        $previous ??= $this->abortedBy;

        return $this->causedByConcurrencyError($this->abortedBy)
            ? new DeadlockException($message, 0, $previous)
            : new PDOException($message, 0, $previous);
    }
}
