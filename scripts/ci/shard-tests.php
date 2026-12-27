<?php

/**
 * แบ่งไฟล์เทสต์ทั้งชุดเป็นหลายก้อน ให้ CI รันพร้อมกันหลายเครื่อง
 *
 * ทำไม: ชุดเต็ม 7,600+ เทสต์รันเรียงบนเครื่องเดียวใช้ ~36 นาที (2026-12-27)
 * วิธีแบ่ง: ชั่งน้ำหนักไฟล์จากจำนวนเมธอดเทสต์ แล้วหยิบไฟล์หนักสุดใส่ก้อนที่เบาที่สุดก่อน
 * ผลลัพธ์เหมือนเดิมทุกครั้งเมื่อไฟล์เหมือนกัน ⇒ ทุกเครื่องคำนวณตรงกัน ไม่มีไฟล์ตกหล่นหรือซ้ำ
 *
 * ใช้: php scripts/ci/shard-tests.php <ก้อนที่ 1..N> <จำนวนก้อน> [ไฟล์ config ปลายทาง]
 *      vendor/bin/phpunit -c phpunit.shard.xml
 */
$root = str_replace('\\', '/', dirname(__DIR__, 2));
$shard = (int) ($argv[1] ?? 0);
$total = (int) ($argv[2] ?? 0);
$target = $argv[3] ?? $root.'/phpunit.shard.xml';

if ($total < 1 || $shard < 1 || $shard > $total) {
    fwrite(STDERR, "Usage: php scripts/ci/shard-tests.php <shard 1..N> <N> [output.xml]\n");
    exit(2);
}

$config = new DOMDocument;
$config->preserveWhiteSpace = false;
$config->formatOutput = true;
if (! $config->load($root.'/phpunit.xml')) {
    fwrite(STDERR, "Cannot read phpunit.xml\n");
    exit(1);
}

// อ่านรายชื่อโฟลเดอร์จาก phpunit.xml เอง — เพิ่ม testsuite ใหม่ที่นั่นแล้วก้อนเทสต์ตามไปด้วยทันที
$suites = $config->getElementsByTagName('testsuites')->item(0);
$weights = [];
foreach ($suites->getElementsByTagName('testsuite') as $suite) {
    foreach ($suite->childNodes as $node) {
        if (! $node instanceof DOMElement) {
            continue;
        }
        // รองรับเฉพาะ <directory> แบบธรรมดา: ถ้ามีรูปแบบอื่นให้ล้มเสียงดัง ดีกว่าข้ามเทสต์เงียบ ๆ
        if ($node->nodeName !== 'directory' || $node->attributes->length > 0) {
            fwrite(STDERR, "Unsupported <{$node->nodeName}> in phpunit.xml: update scripts/ci/shard-tests.php\n");
            exit(1);
        }
        $directory = $root.'/'.trim($node->textContent);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), 'Test.php')) {
                continue;
            }
            $path = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);
            $weights[$path] = max(1, preg_match_all('/function\s+test|#\[Test\]|@test\b/', file_get_contents($file->getPathname())));
        }
    }
}

if ($weights === []) {
    fwrite(STDERR, "No test files found\n");
    exit(1);
}

ksort($weights, SORT_STRING);
$paths = array_keys($weights);
usort($paths, fn (string $a, string $b): int => [$weights[$b], $a] <=> [$weights[$a], $b]);

$loads = array_fill(1, $total, 0);
$mine = [];
foreach ($paths as $path) {
    $lightest = array_search(min($loads), $loads, true);
    $loads[$lightest] += $weights[$path];
    if ($lightest === $shard) {
        $mine[] = $path;
    }
}
sort($mine, SORT_STRING);

if ($mine === []) {
    fwrite(STDERR, "Shard {$shard}/{$total} is empty: use fewer shards\n");
    exit(1);
}

while ($suites->firstChild) {
    $suites->removeChild($suites->firstChild);
}
$suite = $config->createElement('testsuite');
$suite->setAttribute('name', "Shard {$shard} of {$total}");
foreach ($mine as $path) {
    $suite->appendChild($config->createElement('file', $path));
}
$suites->appendChild($suite);

if ($config->save($target) === false) {
    fwrite(STDERR, "Cannot write {$target}\n");
    exit(1);
}

printf("Shard %d/%d: %d of %d test files, weight %d of %d\n", $shard, $total, count($mine), count($weights), $loads[$shard], array_sum($weights));
