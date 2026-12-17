<?php

declare(strict_types=1);

namespace Stu\Extension;

use Stu\Module\Admin\Lib\RumpCreatorData;
use Stu\Module\Control\Component\Action\ActionControllerContext;
use Stu\Orm\Entity\SpacecraftRump;

interface RumpEditorInterface
{
    public function read(ActionControllerContext $context, int $rumpId): RumpCreatorData|false|null;

    public function save(SpacecraftRump $rump, ?RumpCreatorData $data): void;
}
