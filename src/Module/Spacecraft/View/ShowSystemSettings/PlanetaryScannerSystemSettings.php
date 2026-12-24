<?php

declare(strict_types=1);

namespace Stu\Module\Spacecraft\View\ShowSystemSettings;

use Override;
use Stu\Component\Spacecraft\SpacecraftStateEnum;
use Stu\Component\Spacecraft\System\Control\ActivatorDeactivatorHelperInterface;
use Stu\Component\Spacecraft\System\Data\PlanetaryScannerSystemData;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Lib\Information\InformationWrapper;
use Stu\Lib\Map\VisualPanel\PanelBoundaries;
use Stu\Module\Control\Component\View\ViewControllerContext;
use Stu\Module\Ship\Lib\PlanetaryScanTarget;
use Stu\Module\Ship\Lib\ShipWrapperInterface;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;
use Stu\Orm\Repository\StarSystemMapRepositoryInterface;

final class PlanetaryScannerSystemSettings implements SystemSettingsProviderInterface
{
    public function __construct(
        private StarSystemMapRepositoryInterface $mapRepository,
        private PlanetaryScanTarget $target,
        private ActivatorDeactivatorHelperInterface $helper
    ) {}

    #[Override]
    public function setTemplateVariables(
        SpacecraftSystemTypeEnum $systemType,
        SpacecraftWrapperInterface $wrapper,
        ViewControllerContext $game
    ): void {
        $scan = $this->getRunningScan($wrapper);
        $info = new InformationWrapper();
        if ($scan === null && !$this->helper->activate($wrapper, $systemType, $info, isDryRun: true)) {
            $game->getInfo()->addInformationWrapper($info);
            $game->showMacro('html/systeminformation.twig');
            return;
        }

        $colonies = [];
        $position = $wrapper->get()->getStarsystemMap();
        if ($wrapper instanceof ShipWrapperInterface && $position !== null) {
            $boundaries = PanelBoundaries::fromLocation($position, $this->target->getRange($wrapper));
            foreach ($this->mapRepository->getByBoundaries($boundaries) as $field) {
                $colony = $field->getColony();
                if ($colony !== null && $this->target->isAvailable($wrapper, $colony)) {
                    $colonies[$colony->getId()] = $colony;
                }
            }
        }

        if ($scan === null && $colonies === []) {
            $game->getInfo()->addInformation('Keine scanbaren Kolonien in Reichweite');
            $game->showMacro('html/systeminformation.twig');
            return;
        }

        $game->setMacroInAjaxWindow('html/ship/planetaryScanner.twig');
        $game->setTemplateVar('COLONIES', $colonies);
        $game->setTemplateVar('SCAN', $scan);
    }

    private function getRunningScan(SpacecraftWrapperInterface $wrapper): ?PlanetaryScannerSystemData
    {
        return $wrapper instanceof ShipWrapperInterface
            && $wrapper->get()->getState() === SpacecraftStateEnum::PLANETARY_SCAN
            && $wrapper->get()->isSystemHealthy(SpacecraftSystemTypeEnum::PLANETARY_SCANNER)
                ? $wrapper->getPlanetaryScannerSystemData()
                : null;
    }
}
