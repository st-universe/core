<?php

declare(strict_types=1);

namespace Stu\Module\PlayerSetting\Lib;

use Stu\Orm\Entity\User;

interface ChangeUserSettingInterface
{
    public function change(User $user, UserSettingEnum|string $setting, string $value): void;

    public function reset(User $user, UserSettingEnum|string $setting): void;
}
