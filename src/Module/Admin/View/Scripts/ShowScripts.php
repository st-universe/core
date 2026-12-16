<?php

declare(strict_types=1);

namespace Stu\Module\Admin\View\Scripts;

use Override;
use Stu\Component\Game\GameStateEnum;
use Stu\Component\Map\MapEnum;
use Stu\Extension\ExtensionHooks;
use Stu\Module\Control\Component\View\ViewControllerContext;
use Stu\Module\Control\GameStateInterface;
use Stu\Module\Control\ViewControllerInterface;
use Stu\Orm\Repository\BorgSphereRepositoryInterface;
use Stu\Orm\Repository\PirateSetupRepositoryInterface;

final class ShowScripts implements ViewControllerInterface
{
    public const string VIEW_IDENTIFIER = 'SHOW_SCRIPTS';

    public function __construct(
        private readonly GameStateInterface $gameState,
        private readonly PirateSetupRepositoryInterface $pirateSetupRepository,
        private readonly BorgSphereRepositoryInterface $borgSphereRepository,
        private readonly ExtensionHooks $extensions
    ) {}

    #[Override]
    public function handle(ViewControllerContext $game): void
    {
        $game->setTemplateFile('html/admin/scripts.twig');
        $game->appendNavigationPart('/admin/?SHOW_SCRIPTS=1', _('Scripts'));
        $game->setPageTitle(_('Scripts'));

        $this->extensions->view('admin.scripts', $game);
        $game->setTemplateVar('DEFAULT_LAYER', MapEnum::DEFAULT_LAYER);
        $game->setTemplateVar('PIRATE_SETUPS', $this->pirateSetupRepository->getAllOrderedByName());
        $game->setTemplateVar('CURRENT_GAME_STATE', $this->gameState->getGameState());
        $game->setTemplateVar('GAME_STATES', GameStateEnum::cases());
        $game->setTemplateVar('BORG_SPHERE_CONFIGURATIONS', $this->borgSphereRepository->getConfigurations());
    }
}
