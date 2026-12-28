<?php

declare(strict_types=1);

namespace Stu\Module\Spacecraft\Lib\Battle\Weapon;

use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Stu\Component\Borg\BorgSphereAttackContext;
use Stu\Component\Building\BuildingManagerInterface;
use Stu\Component\Crew\Skill\Event\CrewExperienceEvent;
use Stu\Component\Crew\Skill\SkillEnhancementEnum;
use Stu\Component\Spacecraft\Event\SpacecraftShotEvent;
use Stu\Component\Spacecraft\SpacecraftModuleTypeEnum;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Lib\Damage\DamageWrapper;
use Stu\Lib\Information\InformationInterface;
use Stu\Lib\Map\FieldTypeEffectEnum;
use Stu\Module\Colony\Lib\Damage\ApplyBuildingDamageInterface;
use Stu\Module\Control\StuRandom;
use Stu\Module\History\Lib\EntryCreatorInterface;
use Stu\Module\Logging\LoggerUtilFactoryInterface;
use Stu\Module\Logging\LoggerUtilInterface;
use Stu\Module\Spacecraft\Lib\Battle\Party\BattlePartyInterface;
use Stu\Module\Spacecraft\Lib\Battle\Provider\AttackerInterface;
use Stu\Module\Spacecraft\Lib\Battle\Provider\SpacecraftAttacker;
use Stu\Module\Spacecraft\Lib\Damage\ApplyDamageInterface;
use Stu\Module\Spacecraft\Lib\Destruction\SpacecraftDestroyerInterface;
use Stu\Module\Spacecraft\Lib\Destruction\SpacecraftDestructionCauseEnum;
use Stu\Module\Spacecraft\Lib\Destruction\SpacecraftDestructionInterface;
use Stu\Module\Spacecraft\Lib\Message\MessageFactoryInterface;
use Stu\Module\Spacecraft\Lib\SpacecraftWrapperInterface;
use Stu\Orm\Entity\Module;
use Stu\Orm\Entity\Spacecraft;
use Stu\Orm\Entity\User;
use Stu\Orm\Repository\UserRepositoryInterface;

abstract class AbstractWeaponPhase
{
    protected LoggerUtilInterface $loggerUtil;

    public function __construct(
        private UserRepositoryInterface $userRepository,
        protected EntryCreatorInterface $entryCreator,
        protected ApplyDamageInterface $applyDamage,
        protected ApplyBuildingDamageInterface $applyBuildingDamage,
        protected BuildingManagerInterface $buildingManager,
        protected StuRandom $stuRandom,
        protected MessageFactoryInterface $messageFactory,
        private SpacecraftDestructionInterface $spacecraftDestruction,
        LoggerUtilFactoryInterface $loggerUtilFactory,
        private EventDispatcherInterface $eventDispatcher,
        protected ?BorgSphereAttackContext $borgSphereAttackContext = null
    ) {
        $this->loggerUtil = $loggerUtilFactory->getLoggerUtil();
    }

    protected function isFiringStopped(BattlePartyInterface $targetPool): bool
    {
        return $this->borgSphereAttackContext?->isBattleStopped() || $targetPool->isDefeated();
    }

    protected function checkForSpacecraftDestruction(
        SpacecraftDestroyerInterface $attacker,
        SpacecraftWrapperInterface $targetWrapper,
        SpacecraftDestructionCauseEnum $destructionCause,
        InformationInterface $message
    ): void {

        if (!$targetWrapper->get()->getCondition()->isDestroyed()) {
            return;
        }

        $this->spacecraftDestruction->destroy(
            $attacker,
            $targetWrapper,
            $destructionCause,
            $message
        );
    }

    protected function getHitChance(AttackerInterface $attacker): int
    {
        $hitChance = $attacker->getHitChance();

        return
            $attacker->getLocation()->getFieldType()->hasEffect(FieldTypeEffectEnum::HIT_CHANCE_INTERFERENCE)
            ? (int)ceil($hitChance / 100 * $this->stuRandom->rand(15, 60, true, 30))
            : $hitChance;
    }

    protected function getEvadeChance(SpacecraftWrapperInterface $wrapper): int
    {
        if (!$wrapper->get()->hasComputer()) {
            return 0;
        }

        $evadeChance = $wrapper->getComputerSystemDataMandatory()->getEvadeChance();

        if ($wrapper->get()->getLocation()->getFieldType()->hasEffect(FieldTypeEffectEnum::EVADE_CHANCE_INTERFERENCE)) {
            $malus = (int)abs($evadeChance / 100 * $this->stuRandom->rand(40, 85, true, 30));

            return $evadeChance - $malus;
        }

        return $evadeChance;
    }

    protected function getModule(Spacecraft $ship, SpacecraftModuleTypeEnum $moduleType): ?Module
    {
        $buildplan = $ship->getBuildplan();
        if ($buildplan === null) {
            return null;
        }

        $modules = $buildplan->getModulesByType($moduleType);
        if ($modules->isEmpty()) {
            return null;
        }

        return $modules->first();
    }

    protected function resolveShot(
        AttackerInterface $attacker,
        SpacecraftWrapperInterface $targetWrapper,
        SpacecraftSystemTypeEnum $weapon,
        InformationInterface $message,
        ?DamageWrapper $damage = null
    ): void {
        $target = $targetWrapper->get();
        $source = $attacker instanceof SpacecraftAttacker ? $attacker->getSpacecraft() : null;
        $condition = $source !== null ? $target->getCondition() : null;
        $shield = $condition?->getShield();
        $hull = $condition?->getHull();

        if ($damage === null) {
            $this->eventDispatcher->dispatch(new CrewExperienceEvent($target, SkillEnhancementEnum::EVADE_ATTACK));
        } else {
            $this->applyDamage->damage($damage, $targetWrapper, $message);
        }

        if ($source !== null && $condition !== null) {
            $this->eventDispatcher->dispatch(new SpacecraftShotEvent(
                $source,
                $target,
                $weapon,
                $damage !== null,
                $condition->getShield() < $shield,
                $condition->getHull() < $hull || $condition->isDestroyed()
            ));
        }
    }

    protected function getUser(int $userId): User
    {
        $user = $this->userRepository->find($userId);
        if ($user === null) {
            throw new RuntimeException('this should not happen');
        }

        return $user;
    }
}
