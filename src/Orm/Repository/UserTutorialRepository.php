<?php

declare(strict_types=1);

namespace Stu\Orm\Repository;

use Doctrine\ORM\EntityRepository;
use Stu\Component\Game\ModuleEnum;
use Stu\Orm\Entity\TutorialStep;
use Stu\Orm\Entity\User;
use Stu\Orm\Entity\UserTutorial;

/**
 * @extends EntityRepository<UserTutorial>
 */
final class UserTutorialRepository extends EntityRepository implements UserTutorialRepositoryInterface
{
    #[\Override]
    public function prototype(): UserTutorial
    {
        return new UserTutorial();
    }

    #[\Override]
    public function save(UserTutorial $userTutorial): void
    {
        $em = $this->getEntityManager();
        $em->persist($userTutorial);
        $em->flush();
    }

    #[\Override]
    public function delete(UserTutorial $userTutorial): void
    {
        $em = $this->getEntityManager();
        $em->remove($userTutorial);
        $em->flush();
    }

    #[\Override]
    public function truncateByUser(User $user): void
    {
        $this->getEntityManager()
            ->createQuery(
                sprintf(
                    'DELETE FROM %s ut WHERE ut.user = :user',
                    UserTutorial::class
                )
            )
            ->setParameters([
                'user' => $user
            ])
            ->execute();
    }

    #[\Override]
    public function findByUserAndView(User $user, ModuleEnum $module, string $view): ?UserTutorial
    {
        return $this->getEntityManager()->createQuery(
            sprintf(
                'SELECT ut FROM %s ut
                JOIN %s ts
                WITH ts.id = ut.tutorialStep
                WHERE ut.user = :user
                AND ts.module = :module
                AND ts.view = :view',
                UserTutorial::class,
                TutorialStep::class
            )
        )->setParameters([
            'user' => $user,
            'module' => $module->value,
            'view' => $view,
        ])->getOneOrNullResult();
    }
}
