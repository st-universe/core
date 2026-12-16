<?php

declare(strict_types=1);

namespace Stu\Module\Station\Action\BuildShipyardShip;

use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use request;
use Stu\Component\Spacecraft\System\Data\EpsSystemData;
use Stu\Lib\Information\InformationWrapper;
use Stu\Lib\Transfer\Storage\StorageManagerInterface;
use Stu\Module\Control\Component\Action\ActionControllerContext;
use Stu\Module\Spacecraft\View\ShowSpacecraft\ShowSpacecraft;
use Stu\Module\Station\Lib\StationLoaderInterface;
use Stu\Module\Station\Lib\StationWrapperInterface;
use Stu\Orm\Entity\BuildplanModule;
use Stu\Orm\Entity\Commodity;
use Stu\Orm\Entity\Module;
use Stu\Orm\Entity\ShipyardShipQueue;
use Stu\Orm\Entity\SpacecraftBuildplan;
use Stu\Orm\Entity\SpacecraftRump;
use Stu\Orm\Entity\Station;
use Stu\Orm\Entity\Storage;
use Stu\Orm\Entity\User;
use Stu\Orm\Repository\ShipyardShipQueueRepositoryInterface;
use Stu\Orm\Repository\SpacecraftBuildplanRepositoryInterface;
use Stu\Orm\Repository\StationRepositoryInterface;
use Stu\StuTestCase;

final class BuildShipyardShipTest extends StuTestCase
{
    public static function buildplanLimits(): iterable
    {
        yield 'exhausted' => [0, true];
        yield 'negative count' => [-1, true];
        yield 'one remaining build' => [1, true];
        yield 'multiple remaining builds' => [2, true];
        yield 'unlimited' => [null, true];
        yield 'missing module' => [1, false];
    }

    #[DataProvider('buildplanLimits')]
    public function testBuildplanLimit(?int $remainingCount, bool $hasModule): void
    {
        request::setMockVars(['id' => 456, 'planid' => 101]);
        $user = $this->mock(User::class);
        $user->shouldReceive('getId')->andReturn(123);
        $station = $this->mock(Station::class);
        $station->shouldReceive('getId')->andReturn(456);
        $station->shouldReceive('hasEnoughCrew')->andReturn(true);
        $wrapper = $this->mock(StationWrapperInterface::class);
        $wrapper->shouldReceive('get')->andReturn($station);
        $loader = $this->mock(StationLoaderInterface::class);
        $loader->shouldReceive('getWrapperByIdAndUser')->with(456, 123)->andReturn($wrapper);
        $rump = $this->mock(SpacecraftRump::class);
        $rump->shouldReceive('getEpsCost')->andReturn(10);
        $rump->shouldReceive('getName')->andReturn('Sovereign');
        $plan = new SpacecraftBuildplan()->setUser($user)->setRump($rump)
            ->setNpcGift(true)->setCrew(20)->setCount($remainingCount)->setBuildtime(24000);
        $commodity = new Commodity();
        $module = $this->mock(Module::class);
        $module->shouldReceive('getCommodityId')->andReturn(202);
        $module->shouldReceive('getCommodity')->andReturn($commodity);
        $module->shouldReceive('getName')->andReturn('Testmodul');
        $plan->getModules()->add(new BuildplanModule()->setBuildplan($plan)->setModule($module));
        $plans = $this->mock(SpacecraftBuildplanRepositoryInterface::class);
        $plans->shouldReceive('find')->with(101)->andReturn($plan);
        $queues = $this->mock(ShipyardShipQueueRepositoryInterface::class);
        $queues->shouldReceive('getAmountByShipyard')->with(456)->andReturn(0);
        $stations = $this->mock(StationRepositoryInterface::class);
        $storageManager = $this->mock(StorageManagerInterface::class);
        $information = new InformationWrapper();
        $context = $this->mock(ActionControllerContext::class);
        $context->shouldReceive('getUser')->andReturn($user);
        $context->shouldReceive('getInfo')->andReturn($information);
        $context->shouldReceive('setView')->with(ShowSpacecraft::VIEW_IDENTIFIER);
        $queue = new ShipyardShipQueue();
        $canBuild = $remainingCount === null || $remainingCount > 0;

        if ($canBuild) {
            $eps = $this->mock(EpsSystemData::class);
            $eps->shouldReceive('getEps')->andReturn(100);
            $wrapper->shouldReceive('getEpsSystemData')->andReturn($eps);
            $station->shouldReceive('getStorage')->andReturn(new ArrayCollection([
                202 => new Storage()->setAmount($hasModule ? 1 : 0)
            ]));
        }

        if ($canBuild && $hasModule) {
            $storageManager->shouldReceive('removeStorage')->with($station, $commodity, 1, 0)->once();
            $queues->shouldReceive('prototype')->once()->andReturn($queue);
            $queues->shouldReceive('save')->with($queue)->once();
            $stations->shouldReceive('save')->with($station)->once();
            $eps->shouldReceive('lowerEps')->with(10)->once()->andReturnSelf();
            $eps->shouldReceive('update')->once();
        } else {
            $storageManager->shouldNotReceive('removeStorage');
            $queues->shouldNotReceive('save');
            $stations->shouldNotReceive('save');
        }

        $subject = new BuildShipyardShip($loader, $stations, $plans, $queues, $storageManager);
        $subject->handle($context);

        if (!$canBuild) {
            self::assertSame(['Dieser Bauplan ist nicht mehr baubar'], $information->getInformations());
        } elseif (!$hasModule) {
            self::assertSame(['Es wird 1 Testmodul benötigt'], $information->getInformations());
        } else {
            self::assertSame($plan, $queue->getSpacecraftBuildplan());
            self::assertSame(20, $queue->getSpacecraftBuildplan()->getCrew());
            self::assertSame(24000, $queue->getBuildtime());
        }
        self::assertSame(
            $canBuild && $hasModule && $remainingCount !== null ? $remainingCount - 1 : $remainingCount,
            $plan->getCount()
        );

        if ($remainingCount === 1 && $hasModule) {
            $subject->handle($context);
            self::assertSame('Dieser Bauplan ist nicht mehr baubar', array_last($information->getInformations()));
            self::assertSame(0, $plan->getCount());
        }
    }
}
