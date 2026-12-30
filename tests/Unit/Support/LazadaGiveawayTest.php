<?php

namespace Tests\Unit\Support;

use App\Support\LazadaGiveaway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * ชื่อทุกชื่อในนี้คัดมาจากแคตตาล็อกจริง (30 ธ.ค. 2569) ชื่อยาวตัดช่วงกลางออก
 */
class LazadaGiveawayTest extends TestCase
{
    #[DataProvider('giveaways')]
    public function test_a_page_nobody_can_buy_is_a_giveaway(string $name): void
    {
        $this->assertTrue(LazadaGiveaway::matches($name), $name);
    }

    #[DataProvider('realGoods')]
    public function test_goods_on_sale_are_not_giveaways(string $name): void
    {
        $this->assertFalse(LazadaGiveaway::matches($name), $name);
    }

    public function test_no_name_is_not_a_giveaway(): void
    {
        $this->assertFalse(LazadaGiveaway::matches(null));
        $this->assertFalse(LazadaGiveaway::matches(''));
    }

    /** @return array<int, array{string}> */
    public static function giveaways(): array
    {
        return array_map(fn (string $name) => [$name], [
            // บอกตรง ๆ ว่าไม่ได้ขาย
            '[Gift Items Not for Sale][Gwp] Coaster Butterbear, the Cutest Butter Bear Coaster (Assorted Colors)',
            '🎁   As a Gift, They Are Not Available for Sale!! (Assorted Formulas 1 Jar/Order) Mount Fuji Hazel Cream',
            '[Free Gift] Photography Kit-Not for Sales**ของแท้100%-ส่งด่วนจากไทย-ลด29%***',
            '[Gift-Not Sale] 2 Small Packets, Crispy Tofu, Appetizer, 2 Small Packets',
            '(Free Product, Do Not Sell) Twinings 2026 Online Exclusive Giftset Twinings Online Exclusive Set',
            'Complimentary Products. Please Do Not Place an Order for Sensitive Skin Moisturizing Cream 8ml.',
            '(Free Gift) Happii Towel (Do Not Press)',
            '(Free Gift, Only Used for Giving Away Promotional Products) Prove+ Allerpro Probiotics (14 Sachets)',
            "Jewelry, Earrings, Necklaces, Bracelets, Rings, Pi Xia Bracelets, Dolls, Keychains, All Products Are Assorted. It's a Free Gift Only.",
            "This Basket Is for Freebies Only. |   Free Gift: Children's Waterproof Glasses, Assorted Colors, Value 490.",
            '🔔ซื้อสินค้าตามกำหนดเพื่อรับของแถม ดินสอ ดินสอกด รุ่น DM-2003 แบบกด ( 1 ด้าม )',
            '🔔 Purchase Products as Specified to Receive Free Items: Pencil Bag, Zipper Bag, Model Pk (1 Piece)',
            '(ของแถม ห้ามกดซื้อ) DCA เสื้อยืดคอกลม สีดำ (วัยรุ่น) L',
            '(ของแถมห้ามซื้อ) กระเป๋า LOCTITE (CS)',
            '(ของแถม ห้ามกดสั่ง) MEGAMAN หลอดไฟ Bulb A60 5W แสง Cool White',
            'ใบเพชรเซาะร่อง 4.5นิ้ว SUMO สำหรับผ่าคอนกรีตเสริมเหล็ก เซาะร่อง กรีดผนัง *สินค้าแถม งดจำหน่าย*',
            '[Centellian24] เทสเตอร์สินค้าช่วงวันเงินออก (ของแถมเท่านั้น)',
            // ป้ายขึ้นต้นชื่อ
            '(ของแถม)DEWALT แบตเตอรี่ รุ่น DCB606P',
            '!!ของแถม!! ปากกาสี Dong-a Hexaplus สุ่มสี (1 ด้าม)',
            'Gwp 75 Year Old Face Check Cloth',
            '[Free Gift] - Logitech M241 Silent Bluetooth Mouse',
            '(Free Bonus) Acupressure Stick. When Purchasing Specified Products.',
            '[[Gift Product] Ecoflow Wagon Cart,[Complimentary Product] Ecoflow Wagon Cart,]',
            '(Free Gift Items Are Only for Use in Conjunction with Promotional Products.) Prove+ Allerpro Probiotics, 2 Boxes',
            // ป้ายปิดท้ายชื่อ
            'แชมพูล้างรถ น้ำยาล้างรถ แชมพูล้างรถผสมแว๊กซ์ SUMO 500ml (สำหรับแถม)',
            'Royal Canin | Hug & Paws - For Cat (สินค้าของแถม)',
        ]);
    }

    /** @return array<int, array{string}> */
    public static function realGoods(): array
    {
        return array_map(fn (string $name) => [$name], [
            // ราคา 210,121 บาทจริง
            "PGM GOLF | Limited Edition Premium Gift Men's Carbon Fiber Golf Clubs",
            'Premium Gift Box Jin Jun Mei Red Tea',
            // ของจริงที่มีของแถม
            '[Free Gift: Game Controller + Case + Charger] Alldocube Iplay 70 Mini Pro 8+256/8+128 Tablet',
            'Infinix Note 60 Pro 5g Free Gift! 30W Charger',
            '***100% Genuine - Lots of Freebies - 30% Off*** Hp Elitebook',
            'LOTUS ที่นอน พร้อมของแถม ส่งฟรี',
            'ELLE Decor ที่นอนยางพารา รุ่น LAMONT หนา 9 นิ้ว ฟรีของสมนาคุณตามขนาดที่นอน ส่งฟรี',
            'ยันต์บ่วงนาคบาศ ทุกสินค้ามีของแถม ขนาด 21x30 ซม.',
            'พระอรหันต์แห่งโชคลาภ 3 องค์( S14) (แถมคาถา ผ้ายันต์ ธูป)',
            // ซื้อหนึ่งแถมหนึ่ง
            'Dunlopillo หมอนหนุน รุ่น Royal Cloud [[ ซื้อ 1 แถม 1 ]] ป้องกันไรฝุ่นและแบคทีเรีย',
            '[1แถม1] KZ AS06 หูฟัง pure balanced (3BA)',
            'ของขวัญ [ 1 แถม 1 นาทีทอง ] น้ำชงควีนเบอรี่',
            // คำใกล้เคียงที่ไม่ใช่คำห้ามซื้อ
            'SIRT6 ACTIVATOR (366 แคปซูล) Do Not Age 400 mg./เม็ด',
            'Samsung | Galaxy Tab S8 Wifi+5G Tablet, Refurbished Grade, S Pen Sold Separately',
            '✨พร้อมส่งทันที✨  RAPALA PANGO     KM4.25054❤ห้ามพลาด❤',
        ]);
    }
}
