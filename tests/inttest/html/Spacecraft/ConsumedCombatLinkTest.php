<?php

declare(strict_types=1);

namespace Stu\Html\Spacecraft;

use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use request;
use Stu\Component\Game\ModuleEnum;
use Stu\Lib\Map\VisualPanel\Layer\PanelLayerCreation;
use Stu\Lib\Map\VisualPanel\Layer\PanelLayerEnum;
use Stu\Lib\Session\SessionStringFactory;
use Stu\Module\Control\GameControllerInterface;
use Stu\Module\Control\StuTime;
use Stu\Module\Ship\Action\AttackTrackedShip\AttackTrackedShip;
use Stu\Module\Spacecraft\Action\AttackBorgTractor\AttackBorgTractor;
use Stu\Module\Spacecraft\Action\AttackBuilding\AttackBuilding;
use Stu\Module\Spacecraft\Action\AttackSpacecraft\AttackSpacecraft;
use Stu\Module\Spacecraft\View\ShowSpacecraft\ShowSpacecraft;
use Stu\Orm\Entity\GameRequest;
use Stu\Orm\Repository\AnomalyRepositoryInterface;
use Stu\Orm\Repository\SessionStringRepositoryInterface;
use Stu\StubGameComponentsTrait;
use Stu\TwigTestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ConsumedCombatLinkTest extends TwigTestCase
{
    use StubGameComponentsTrait;

    public static function combatLinks(): iterable
    {
        yield 'ship' => [ModuleEnum::SHIP, AttackSpacecraft::ACTION_IDENTIFIER, 42];
        yield 'station' => [ModuleEnum::STATION, AttackSpacecraft::ACTION_IDENTIFIER, 43];
        yield 'tractor' => [ModuleEnum::SHIP, AttackBorgTractor::ACTION_IDENTIFIER, 42];
        yield 'tracked ship' => [ModuleEnum::SHIP, AttackTrackedShip::ACTION_IDENTIFIER, 42];
        yield 'building' => [ModuleEnum::SHIP, AttackBuilding::ACTION_IDENTIFIER, 42];
    }

    #[DataProvider('combatLinks')]
    public function testConsumedCombatLinkOnlyShowsTheCurrentSpacecraft(ModuleEnum $module, string $action, int $id): void
    {
        $this->stubGameComponents();
        $container = $this->getContainer();
        PanelLayerCreation::$skippedLayers[] = PanelLayerEnum::ANOMALIES->value;
        $anomalies = $this->mock(AnomalyRepositoryInterface::class);
        $anomalies->shouldReceive('getClosestAnomalyDistance')->andReturn(null);
        $container->setAdditionalService(AnomalyRepositoryInterface::class, $anomalies);
        $time = $container->get(StuTime::class);
        self::assertInstanceOf(MockInterface::class, $time);
        $time->shouldReceive('hrtime')->andReturn(1);
        $game = $container->get(GameControllerInterface::class);
        $tokens = $container->get(SessionStringRepositoryInterface::class);
        $token = new SessionStringFactory($tokens, $time)->createSessionString($game->getUser());
        self::assertTrue($tokens->isValid($token, $game->getUser()->getId()));
        request::setMockVars([$action => 1, 'id' => $id, 'target' => 77, 'sstr' => $token]);
        $request = new GameRequest();

        ob_start();
        try {
            $game->main($module, $request);
            $html = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        self::assertSame($action, $request->getAction());
        self::assertSame(ShowSpacecraft::VIEW_IDENTIFIER, $request->getView());
        self::assertFalse($game->getGameData()->commitBeforeRendering);
        self::assertStringContainsString(sprintf('setSpacecraftIdAndSstr(%d,', $id), $html);
    }
}
