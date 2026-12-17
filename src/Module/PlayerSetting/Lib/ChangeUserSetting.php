<?php

namespace Stu\Module\PlayerSetting\Lib;

use Stu\Orm\Entity\User;
use Stu\Orm\Repository\UserSettingRepositoryInterface;

final class ChangeUserSetting implements ChangeUserSettingInterface
{
    public function __construct(private UserSettingRepositoryInterface $userSettingRepository) {}

    #[\Override]
    public function change(User $user, UserSettingEnum|string $setting, string $value): void
    {
        $key = $setting instanceof UserSettingEnum ? $setting->value : $setting;
        $userSetting = $user->getSettings()->get($key);
        if ($userSetting === null) {
            $userSetting = $this->userSettingRepository->prototype();
            $userSetting
                ->setUser($user)
                ->setSetting($setting);

            $user->getSettings()->set($key, $userSetting);
        }

        $userSetting->setValue($value);

        $this->userSettingRepository->save($userSetting);
    }

    #[\Override]
    public function reset(User $user, UserSettingEnum|string $setting): void
    {
        $key = $setting instanceof UserSettingEnum ? $setting->value : $setting;
        $userSetting = $user->getSettings()->get($key);
        if ($userSetting !== null) {
            $user->getSettings()->removeElement($userSetting);
            $this->userSettingRepository->delete($userSetting);
        }
    }
}
