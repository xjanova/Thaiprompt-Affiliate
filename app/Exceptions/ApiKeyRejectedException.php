<?php

namespace App\Exceptions;

/** ค่ายตอบชัดเจนว่าไม่รับ API key นี้ (ต่างจากติดต่อไม่ได้/ค่ายล่ม ซึ่งยังบอกไม่ได้ว่าคีย์เสีย) */
class ApiKeyRejectedException extends \RuntimeException {}
