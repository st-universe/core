<?php

declare(strict_types=1);

namespace Stu\Component\Spacecraft;

use PHPUnit\Framework\TestCase;

final class TrumfieldImageTest extends TestCase
{
    public function testSelectsTheLastDigitAsSoonAsTheVariantExists(): void
    {
        $root = sys_get_temp_dir() . '/stu-wreck-' . bin2hex(random_bytes(8));
        $directory = $root . '/ships/wrack';
        mkdir($directory, 0o775, true);

        try {
            $images = new TrumfieldImage($root);
            touch($directory . '/6501.png');
            self::assertSame('/assets/ships/wrack/6501.png', $images->path(6501, 187));

            touch($directory . '/6501_7.png');
            touch($directory . '/6501_0.png');
            self::assertSame('/assets/ships/wrack/6501_7.png', $images->path(6501, 187));
            self::assertSame('/assets/ships/wrack/6501_7.png', $images->path(6501, 7));
            self::assertSame('/assets/ships/wrack/6501_0.png', $images->path(6501, 120));
            self::assertSame('/assets/ships/wrack/6501.png', $images->path(6501, 121));
        } finally {
            foreach (glob($directory . '/*.png') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
            rmdir($root . '/ships');
            rmdir($root);
        }
    }
}
