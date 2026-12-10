<?php

declare(strict_types=1);

namespace Stu\Html\Spacecraft;

use Mockery;
use Override;
use Stu\Lib\Map\VisualPanel\Layer\PanelLayerCreation;
use Stu\Lib\Map\VisualPanel\Layer\PanelLayerEnum;
use Stu\Module\Spacecraft\View\ShowSpacecraft\ShowSpacecraft;
use Stu\Orm\Repository\AnomalyRepositoryInterface;
use Stu\StubGameComponentsTrait;
use Stu\TwigTestCase;

class SubspaceLayerTest extends TwigTestCase
{
    use StubGameComponentsTrait;

    #[Override]
    public function setUp(): void
    {
        self::$isSchemaInitializationNeeded = true;
        parent::setUp();
        self::$isSchemaInitializationNeeded = true;
    }

    public function testHandle(): void
    {
        $this->stubGameComponents();

        PanelLayerCreation::$skippedLayers[] = PanelLayerEnum::ANOMALIES->value;
        $anomalyRepositoryMock = $this->mock(AnomalyRepositoryInterface::class);
        $anomalyRepositoryMock->shouldReceive('getClosestAnomalyDistance')
            ->with(Mockery::any())
            ->once()
            ->andReturn(null);

        $this->getContainer()->setAdditionalService(AnomalyRepositoryInterface::class, $anomalyRepositoryMock);

        $this->renderSnapshot(
            102,
            $this->getContainer()->make(ShowSpacecraft::class),
            ['id' => 102102]
        );
    }
}
