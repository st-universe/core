<?php

declare(strict_types=1);

namespace Stu\Module\Ship\Action\EmitGravitonPulse;

use Override;
use request;
use Stu\Component\Spacecraft\System\Control\ActivatorDeactivatorHelperInterface;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Component\Spacecraft\System\Type\GravitonPulseEmitterShipSystem;
use Stu\Lib\Information\InformationWrapper;
use Stu\Lib\Interaction\InteractionCheckerBuilderFactoryInterface;
use Stu\Module\Control\ActionControllerInterface;
use Stu\Module\Control\Component\Action\ActionControllerContext;
use Stu\Module\Control\StuRandom;
use Stu\Module\Message\Lib\PrivateMessageSenderInterface;
use Stu\Module\Ship\Lib\ShipLoaderInterface;
use Stu\Module\Spacecraft\Lib\Damage\SystemDamageInterface;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;
use Stu\Module\Spacecraft\View\ShowSpacecraft\ShowSpacecraft;
use Stu\Orm\Entity\Ship;

final class EmitGravitonPulse implements ActionControllerInterface
{
    public const string ACTION_IDENTIFIER = 'B_EMIT_GRAVITON_PULSE';
    private const int BASE_SUCCESS_PERCENT = 75;
    private const int NO_EFFECT_PERCENT = 10;

    public function __construct(
        private ShipLoaderInterface $shipLoader,
        private ActivatorDeactivatorHelperInterface $helper,
        private InteractionCheckerBuilderFactoryInterface $interactionChecker,
        private StuRandom $random,
        private SystemDamageInterface $systemDamage,
        private PrivateMessageSenderInterface $privateMessageSender
    ) {}

    #[Override]
    public function handle(ActionControllerContext $context): void
    {
        $context->setView(ShowSpacecraft::VIEW_IDENTIFIER);
        $wrappers = $this->shipLoader->getWrappersBySourceAndUserAndTarget(
            request::postIntFatal('id'),
            $context->getUser()->getId(),
            request::postIntFatal('target')
        );
        $source = $wrappers->getSource();
        $target = $wrappers->getTarget();
        $held = $target?->get()->getTractoredShip();
        $info = $context->getInfo();

        if ($target === null || $held === null || $held->getId() !== request::postIntFatal('held')
            || !GravitonPulseEmitterShipSystem::canDisrupt($source->get(), $target->get())) {
            $info->addInformation('Dieser Traktorstrahl ist nicht mehr verfügbar');
            return;
        }

        $holder = $target->get();
        if (!$this->interactionChecker->createInteractionChecker()
            ->setSource($source->get())
            ->setTarget($holder)
            ->setCheckTypes([])
            ->check($info)) {
            return;
        }

        if (!$this->helper->activate($source, SpacecraftSystemTypeEnum::GRAVITON_PULSE_EMITTER, $info)) {
            return;
        }

        $this->disrupt($source, $target, $held, $info);
    }

    private function disrupt(
        SpacecraftWrapperInterface $source,
        SpacecraftWrapperInterface $target,
        Ship $held,
        InformationWrapper $info
    ): void {
        $holder = $target->get();
        $emitter = $source->get()->getSpacecraftSystem(SpacecraftSystemTypeEnum::GRAVITON_PULSE_EMITTER);
        $successThreshold = self::BASE_SUCCESS_PERCENT * $emitter->getStatus();
        $roll = $this->random->rand(1, 10000);
        if ($roll > $successThreshold) {
            $info->addInformation('Der Störversuch ist gescheitert');
            if ($roll > $successThreshold + self::NO_EFFECT_PERCENT * 100) {
                $info->addInformation('Eine Rückkopplung hat eigene Systeme beschädigt');
                $this->damageSystems($source, SpacecraftSystemTypeEnum::GRAVITON_PULSE_EMITTER, $info);
            }
            return;
        }

        $target->getSpacecraftSystemManager()->deactivate($target, SpacecraftSystemTypeEnum::TRACTOR_BEAM, true);
        $result = new InformationWrapper();
        $result->addInformationf(
            'Der Gravitonpuls der %s hat in Sektor %s den Traktorstrahl der %s auf die %s unterbrochen',
            $source->get()->getName(),
            $holder->getSectorString(),
            $holder->getName(),
            $held->getName()
        );

        if ($this->random->rand(1, 100) <= 30) {
            $this->damageSystems($target, SpacecraftSystemTypeEnum::TRACTOR_BEAM, $result);
        }

        $info->addInformationWrapper($result);
        $this->privateMessageSender->send(
            $source->get()->getUser()->getId(),
            $holder->getUser()->getId(),
            $result->getInformationsAsString(),
            $holder->getType()->getMessageFolderType(),
            $holder
        );
    }

    private function damageSystems(
        SpacecraftWrapperInterface $wrapper,
        SpacecraftSystemTypeEnum $primary,
        InformationWrapper $info
    ): void {
        $ship = $wrapper->get();
        foreach ([$primary, SpacecraftSystemTypeEnum::EPS, SpacecraftSystemTypeEnum::DEFLECTOR] as $type) {
            if ($ship->isSystemHealthy($type)) {
                $this->systemDamage->damageShipSystem($wrapper, $ship->getSpacecraftSystem($type), $this->random->rand(5, 30), $info);
            }
        }
    }

    #[Override]
    public function performSessionCheck(): bool
    {
        return true;
    }
}
