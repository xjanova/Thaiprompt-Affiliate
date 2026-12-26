<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * ยิงธุรกรรมออกไปแล้วแต่ไม่รู้ผล (timeout / ขาดการตอบกลับ / คำตอบอ่านไม่ได้)
 * เหรียญอาจขึ้นเชนไปแล้ว — ห้ามคืนยอดหรือส่งซ้ำอัตโนมัติ
 */
class BroadcastUncertainException extends RuntimeException {}
