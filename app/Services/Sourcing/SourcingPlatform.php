<?php

namespace App\Services\Sourcing;

/**
 * ตัวแปลข้อมูลดิบของแพลตฟอร์มหนึ่งให้เป็นรูปแบบกลาง — เพิ่มแพลตฟอร์มใหม่ = เพิ่มคลาสที่ทำตามนี้ แล้วใส่ใน SourcingPlatforms
 */
interface SourcingPlatform
{
    public function key(): string;

    public function label(): string;

    /** ลิงก์หน้าสินค้าที่ถูกต้อง + เลขสินค้า · null = ไม่ใช่ลิงก์สินค้าของแพลตฟอร์มนี้ */
    public function parseUrl(string $url): ?array;

    /** รูปมาจากคลังรูปของแพลตฟอร์มจริงไหม (กันลิงก์แปลกปลอม และกันเว็บเราไปเรียกที่อยู่ภายใน) */
    public function imageUrl(mixed $url): ?string;

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array{item_id: string, name: string, price: float, sold: int, rating: float, in_stock: bool, app_only: bool, url: string, image: ?string, seller: string}>
     */
    public function listing(array $data): array;

    /**
     * @param  array<string, mixed>  $data
     * @return array{item_id: string, url: string, name: string, description: string, brand: ?string, seller: ?string, rating: float, category_ids: array<int, string>, images: array<int, string>, groups: array<int, string>, skus: array<int, array{sku_id: string, values: array<int, string>, price: float, original: float, stock: int, image: ?string, shipping: float}>}
     *
     * @throws SourcingException ข้อมูลไม่ครบ
     */
    public function product(array $data): array;
}
