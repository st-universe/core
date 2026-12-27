<?php

declare(strict_types=1);

namespace Stu\Orm\Repository;

use Doctrine\Persistence\ObjectRepository;
use Stu\Component\Game\ModuleEnum;
use Stu\Orm\Entity\TutorialStep;
use Stu\Orm\Entity\User;

/**
 * @extends ObjectRepository<TutorialStep>
 *
 * @method null|TutorialStep find(integer $id)
 */
interface TutorialStepRepositoryInterface extends ObjectRepository
{
    /** @return array<int, TutorialStep> */
    public function findByUserAndView(User $user, ModuleEnum $module, string $view): array;

    /** @return array<TutorialStep> */
    public function findAllFirstSteps(): array;
}
