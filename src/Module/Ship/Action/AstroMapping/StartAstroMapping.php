<?php

declare(strict_types=1);

namespace Stu\Module\Ship\Action\AstroMapping;

use request;
use RuntimeException;
use Stu\Component\Ship\AstronomicalMappingStateEnum;
use Stu\Component\Spacecraft\SpacecraftStateEnum;
use Stu\Component\Spacecraft\System\Type\AstroLaboratoryShipSystem;
use Stu\Module\Control\ActionControllerInterface;
use Stu\Module\Control\Component\Action\ActionControllerContext;
use Stu\Module\Ship\Lib\AstroEntryLibInterface;
use Stu\Module\Ship\Lib\ShipLoaderInterface;
use Stu\Module\Spacecraft\View\ShowSpacecraft\ShowSpacecraft;
use Stu\Orm\Repository\AstroEntryRepositoryInterface;

final class StartAstroMapping implements ActionControllerInterface
{
    public const string ACTION_IDENTIFIER = 'B_START_ASTRO';

    public function __construct(
        private ShipLoaderInterface $shipLoader,
        private AstroEntryRepositoryInterface $astroEntryRepository,
        private AstroEntryLibInterface $astroEntryLib
    ) {}

    #[\Override]
    public function handle(ActionControllerContext $context): void
    {
        $context->setView(ShowSpacecraft::VIEW_IDENTIFIER);

        $userId = $context->getUser()->getId();

        $wrapper = $this->shipLoader->getWrapperByIdAndUser(
            request::indInt('id'),
            $userId
        );
        $ship = $wrapper->get();
        $entry = $this->astroEntryLib->getAstroEntryByShipLocation($ship, false);
        if ($entry === null || $entry->getState() !== AstronomicalMappingStateEnum::MEASURED) {
            return;
        }

        $message = $ship->getSystem() === null ? 'der Region' : 'des Systems';

        if (!$ship->hasEnoughCrew($context)) {
            return;
        }

        if ($ship->getState() === SpacecraftStateEnum::PLANETARY_SCAN) {
            $context->getInfo()->addInformation('Das Schiff führt bereits einen Oberflächenscan durch');
            return;
        }

        if ($ship->getCondition()->isUnderRepair()) {
            $context->getInfo()->addInformation(_('Kartographieren nicht möglich. Das Schiff wird derzeit repariert.'));
            return;
        }

        // system needs to be active
        if (!$ship->getAstroState()) {
            $context->getInfo()->addInformation(_('[b][color=#ff2626]Aktion nicht möglich, das Astrometrische Labor muss aktiviert sein![/color][/b]'));
            return;
        }

        $epsSystem = $wrapper->getEpsSystemData();

        // check for energy
        if ($epsSystem === null || $epsSystem->getEps() < AstroLaboratoryShipSystem::FINALIZING_ENERGY_COST) {
            $context->getInfo()->addInformation(sprintf(_('[b][color=#ff2626]Aktion nicht möglich, ungenügend Energie vorhanden. Bedarf: %dE[/color][/b]'), AstroLaboratoryShipSystem::FINALIZING_ENERGY_COST));
            return;
        }

        $entry->setState(AstronomicalMappingStateEnum::FINISHING);
        $entry->setAstroStartTurn($context->getGame()->getCurrentRound()->getTurn());
        $this->astroEntryRepository->save($entry);

        $epsSystem->lowerEps(AstroLaboratoryShipSystem::FINALIZING_ENERGY_COST)->update();
        $ship->getCondition()->setState(SpacecraftStateEnum::ASTRO_FINALIZING);

        $astroLab = $wrapper->getAstroLaboratorySystemData();
        if ($astroLab === null) {
            throw new RuntimeException('this should not happen');
        }
        $astroLab->setAstroStartTurn($context->getGame()->getCurrentRound()->getTurn())->update();

        $context->setView(ShowSpacecraft::VIEW_IDENTIFIER);
        $context->getInfo()->addInformation(sprintf(_("Die Kartographierung %s wird finalisiert"), $message));
    }


    #[\Override]
    public function performSessionCheck(): bool
    {
        return true;
    }
}
