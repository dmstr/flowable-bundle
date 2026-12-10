<?php
// file generated with AI assistance: Claude Code - 2026-12-08 11:38:09 UTC

declare(strict_types=1);

namespace Dmstr\Flowable\Tests\Deployment;

use Dmstr\Flowable\Deployment\BarArchive;
use PHPUnit\Framework\TestCase;

final class BarArchiveTest extends TestCase
{
    public function testPacksFlatEntriesWithTheirContent(): void
    {
        $bytes = BarArchive::pack(['order.bpmn20.xml' => '<definitions/>', 'order.schema.json' => '{}']);

        $path = tempnam(sys_get_temp_dir(), 'bar-test-');
        self::assertNotFalse($path);
        try {
            file_put_contents($path, $bytes);
            $zip = new \ZipArchive();
            self::assertTrue($zip->open($path));
            self::assertSame(2, $zip->numFiles);
            self::assertSame('<definitions/>', $zip->getFromName('order.bpmn20.xml'));
            self::assertSame('{}', $zip->getFromName('order.schema.json'));
            $zip->close();
        } finally {
            @unlink($path);
        }
    }

    public function testFileNameIsAPlainFileNameEndingInBar(): void
    {
        self::assertSame('orders.bar', BarArchive::fileName('orders'));
        self::assertSame('order-process-v2.bar', BarArchive::fileName('order process/v2'));
        self::assertSame('bundle.bar', BarArchive::fileName('../'));
    }
}
