<?php

declare(strict_types=1);

namespace Stu\Module\Spacecraft\Lib;

use Psr\EventDispatcher\EventDispatcherInterface;
use Stu\Component\Crew\Skill\Event\CrewExperienceEvent;
use Stu\Component\Crew\Skill\SkillEnhancementEnum;
use Stu\Component\Player\Relation\PlayerRelationDeterminatorInterface;
use Stu\Module\Control\StuTime;
use Stu\Module\Message\Lib\PrivateMessageFolderTypeEnum;
use Stu\Module\Message\Lib\PrivateMessageSenderInterface;
use Stu\Module\PlayerSetting\Lib\UserConstants;
use Stu\Orm\Entity\Colony;
use Stu\Orm\Entity\Spacecraft;
use Stu\Orm\Entity\User;
use Stu\Orm\Repository\ColonyScanRepositoryInterface;

final class ColonySurfaceScan
{
    public function __construct(
        private ColonyScanRepositoryInterface $colonyScanRepository,
        private PrivateMessageSenderInterface $privateMessageSender,
        private PlayerRelationDeterminatorInterface $playerRelationDeterminator,
        private EventDispatcherInterface $eventDispatcher,
        private StuTime $stuTime
    ) {}

    public function record(Spacecraft $ship, Colony $colony): void
    {
        if ($colony->getUserId() !== UserConstants::USER_NOONE && !$ship->isRpgModuleInvisible()) {
            $this->privateMessageSender->send(
                UserConstants::USER_NOONE,
                $colony->getUserId(),
                sprintf(_('Der Spieler %s hat die Oberfläche deiner Kolonie %s gescannt'), $ship->getUser()->getName(), $colony->getName()),
                PrivateMessageFolderTypeEnum::SPECIAL_COLONY
            );
        }

        $this->addScanExperience($ship, $colony);
        $this->createColonyScan($ship->getUser(), $colony);
    }

    private function addScanExperience(Spacecraft $ship, Colony $colony): void
    {
        if (!$colony->getUser()->isNpc() && !$this->playerRelationDeterminator->isFriend($ship->getUser(), $colony->getUser())) {
            $this->eventDispatcher->dispatch(new CrewExperienceEvent(
                $ship,
                SkillEnhancementEnum::FOREIGN_COLONY_SCAN
            ));
        }
    }

    private function createColonyScan(User $user, Colony $colony): void
    {
        $colonyscan = $this->colonyScanRepository->prototype();
        $colonyscan->setColony($colony);
        $colonyscan->setUser($user);
        $colonyscan->setColonyUserId($colony->getUserId());
        $colonyscan->setColonyName($colony->getName());
        $colonyscan->setColonyUserName($colony->getUser()->getName());
        $colonyscan->setFieldData(serialize($this->colonyScanRepository->getSurface($colony->getId())));
        $colonyscan->setDate($this->stuTime->time());

        $this->colonyScanRepository->save($colonyscan);
    }
}
