<?php

declare(strict_types=1);

namespace Stu\Module\Spacecraft\View\ShowSystemSettings;

use Override;
use Stu\Component\Spacecraft\System\Control\ActivatorDeactivatorHelperInterface;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Component\Spacecraft\System\Type\GravitonPulseEmitterShipSystem;
use Stu\Lib\Information\InformationWrapper;
use Stu\Module\Control\Component\View\ViewControllerContext;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;
use Stu\Orm\Entity\Spacecraft;

final class GravitonPulseEmitterSystemSettings implements SystemSettingsProviderInterface
{
    public function __construct(private ActivatorDeactivatorHelperInterface $helper) {}

    #[Override]
    public function setTemplateVariables(
        SpacecraftSystemTypeEnum $systemType,
        SpacecraftWrapperInterface $wrapper,
        ViewControllerContext $game
    ): void {
        $info = new InformationWrapper();
        if (!$this->helper->activate($wrapper, $systemType, $info, isDryRun: true)) {
            $game->getInfo()->addInformationWrapper($info);
            $game->showMacro('html/systeminformation.twig');
            return;
        }

        $ship = $wrapper->get();
        $holders = $ship->getLocation()->getSpacecrafts()->filter(
            fn (Spacecraft $holder): bool => GravitonPulseEmitterShipSystem::canDisrupt($ship, $holder)
        );
        if ($holders->isEmpty()) {
            $game->getInfo()->addInformation('Keine störbaren Traktorstrahlen in diesem Sektor');
            $game->showMacro('html/systeminformation.twig');
            return;
        }

        $game->setMacroInAjaxWindow('html/ship/gravitonPulseEmitter.twig');
        $game->setTemplateVar('HOLDERS', $holders);
    }
}
