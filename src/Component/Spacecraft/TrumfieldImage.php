<?php

declare(strict_types=1);

namespace Stu\Component\Spacecraft;

final readonly class TrumfieldImage
{
    public function __construct(private string $assetsPath) {}

    public function path(int $rumpId, int $trumfieldId): string
    {
        $base = 'ships/wrack/' . $rumpId;
        $variant = $base . '_' . ($trumfieldId % 10) . '.png';
        if (!is_file($this->assetsPath . '/' . $variant) && is_file($this->assetsPath . '/' . $base . '.png')) {
            return '/assets/' . $base . '.png';
        }

        return '/assets/' . $variant;
    }
}
