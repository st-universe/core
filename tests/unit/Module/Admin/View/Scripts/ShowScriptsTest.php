<?php

declare(strict_types=1);

namespace Stu\Module\Admin\View\Scripts;

use Mockery\MockInterface;
use Noodlehaus\Config;
use Override;
use Psr\Container\ContainerInterface;
use Stu\Component\Game\GameStateEnum;
use Stu\Component\Map\MapEnum;
use Stu\Extension\ExtensionHooks;
use Stu\Extension\ExtensionRegistry;
use Stu\Module\Control\Component\View\ViewControllerContext;
use Stu\Module\Control\GameStateInterface;
use Stu\Orm\Repository\BorgSphereRepositoryInterface;
use Stu\Orm\Repository\PirateSetupRepositoryInterface;
use Stu\StuTestCase;

class ShowScriptsTest extends StuTestCase
{
    private MockInterface&GameStateInterface $gameState;

    private MockInterface&PirateSetupRepositoryInterface $pirateSetupRepository;

    private MockInterface&BorgSphereRepositoryInterface $borgSphereRepository;

    private ShowScripts $subject;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->gameState = $this->mock(GameStateInterface::class);
        $this->pirateSetupRepository = $this->mock(PirateSetupRepositoryInterface::class);

        $this->borgSphereRepository = $this->mock(BorgSphereRepositoryInterface::class);
        $this->subject = new ShowScripts(
            $this->gameState,
            $this->pirateSetupRepository,
            $this->borgSphereRepository,
            new ExtensionHooks(new ExtensionRegistry(new Config([]), '/missing'), $this->mock(ContainerInterface::class))
        );
    }

    public function testHandleSetsTemplateVars(): void
    {
        $game = $this->mock(ViewControllerContext::class);
        $pirateSetups = [];

        $game->shouldReceive('setTemplateFile')
            ->with('html/admin/scripts.twig')
            ->once();
        $game->shouldReceive('appendNavigationPart')
            ->with('/admin/?SHOW_SCRIPTS=1', 'Scripts')
            ->once();
        $game->shouldReceive('setPageTitle')
            ->with('Scripts')
            ->once();
        $this->pirateSetupRepository->shouldReceive('getAllOrderedByName')
            ->withNoArgs()
            ->once()
            ->andReturn($pirateSetups);
        $this->gameState->shouldReceive('getGameState')
            ->withNoArgs()
            ->once()
            ->andReturn(GameStateEnum::MAINTENANCE);
        $game->shouldReceive('setTemplateVar')
            ->with('DEFAULT_LAYER', MapEnum::DEFAULT_LAYER)
            ->once();
        $game->shouldReceive('setTemplateVar')
            ->with('PIRATE_SETUPS', $pirateSetups)
            ->once();
        $game->shouldReceive('setTemplateVar')
            ->with('CURRENT_GAME_STATE', GameStateEnum::MAINTENANCE)
            ->once();
        $game->shouldReceive('setTemplateVar')
            ->with('GAME_STATES', GameStateEnum::cases())
            ->once();

        $this->borgSphereRepository->shouldReceive('getConfigurations')->withNoArgs()->once()->andReturn([]);
        $game->shouldReceive('setTemplateVar')->with('BORG_SPHERE_CONFIGURATIONS', [])->once();

        $this->subject->handle($game);
    }
}
