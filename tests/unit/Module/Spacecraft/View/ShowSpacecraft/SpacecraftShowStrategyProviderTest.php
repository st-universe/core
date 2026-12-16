<?php

declare(strict_types=1);

namespace Stu\Module\Spacecraft\View\ShowSpacecraft;

use Doctrine\Common\Collections\ArrayCollection;
use InvalidArgumentException;
use Noodlehaus\Config;
use Stu\Component\Spacecraft\SpacecraftTypeEnum;
use Stu\Config\StuContainer;
use Stu\Extension\ExtensionRegistry;
use Stu\StuTestCase;

final class SpacecraftShowStrategyProviderTest extends StuTestCase
{
    public function testUsesOnlyTheConfiguredMapWithoutExtensions(): void
    {
        $container = $this->mock(StuContainer::class);
        $strategy = $this->mock(SpacecraftTypeShowStragegyInterface::class);
        $container->shouldReceive('get')->once()->with(SpacecraftTypeShowStragegyInterface::class)
            ->andReturn([SpacecraftTypeEnum::SHIP->value => $strategy]);
        $container->shouldNotReceive('getDefinedImplementationsOf');

        $provider = new SpacecraftShowStrategyProvider($container, new ExtensionRegistry(new Config([]), '/missing'));

        self::assertSame($strategy, $provider->get(SpacecraftTypeEnum::SHIP));
    }

    public function testContinuesDiscoveringStrategiesWhenAnExtensionIsLoaded(): void
    {
        $directory = sys_get_temp_dir() . '/stu-view-strategy-test-' . bin2hex(random_bytes(8));
        mkdir($directory, 0700);
        $manifest = $directory . '/module.php';
        file_put_contents($manifest, '<?php return ' . var_export([
            'id' => 'demo',
            'apiVersion' => ExtensionRegistry::API_VERSION,
        ], true) . ';');

        try {
            $config = new Config([]);
            $config->set('extensions', ['demo' => ['enabled' => true, 'path' => $directory]]);
            $registry = new ExtensionRegistry($config, $directory);
            $container = $this->mock(StuContainer::class);
            $strategy = $this->mock(SpacecraftTypeShowStragegyInterface::class);
            $container->shouldReceive('getDefinedImplementationsOf')->once()->with(SpacecraftTypeShowStragegyInterface::class)
                ->andReturn(new ArrayCollection([SpacecraftTypeEnum::STATION->value => $strategy]));
            $container->shouldNotReceive('get');

            self::assertSame($strategy, new SpacecraftShowStrategyProvider($container, $registry)->get(SpacecraftTypeEnum::STATION));
        } finally {
            unlink($manifest);
            rmdir($directory);
        }
    }

    public function testReportsMissingStrategyLikeTheViewDid(): void
    {
        $container = $this->mock(StuContainer::class);
        $container->shouldReceive('get')->once()->with(SpacecraftTypeShowStragegyInterface::class)->andReturn([]);
        $provider = new SpacecraftShowStrategyProvider($container, new ExtensionRegistry(new Config([]), '/missing'));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('this should not happen');

        $provider->get(SpacecraftTypeEnum::THOLIAN_WEB);
    }
}
