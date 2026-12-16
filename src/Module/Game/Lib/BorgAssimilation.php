<?php

declare(strict_types=1);

namespace Stu\Module\Game\Lib;

use Stu\Lib\Session\SessionStorageInterface;
use Stu\Module\Control\StuTime;
use Stu\Orm\Entity\User;

final class BorgAssimilation
{
    public const int DURATION_MILLISECONDS = 150_000;
    public const string DISABLED_KEY = 'anniversary_25_borg_disabled';

    private const string STORAGE_KEY = 'anniversary_25_borg_started_at';

    private int $startedAt = 0;

    public function __construct(
        private readonly SessionStorageInterface $sessionStorage,
        private readonly StuTime $stuTime
    ) {}

    public function getElapsedMilliseconds(?User $user): int
    {
        unset($_SESSION[self::STORAGE_KEY]);
        if (!$this->isEnabled($user)) {
            $this->startedAt = 0;
            return 0;
        }

        $now = $this->stuTime->time();
        $this->startedAt = $this->getAccountStartedAt($now);

        return min(self::DURATION_MILLISECONDS, ($now - $this->startedAt) * 1000);
    }

    public function getStartedAt(): int
    {
        return $this->startedAt;
    }

    public function isEnabled(?User $user): bool
    {
        return $user !== null && $this->sessionStorage->getSessionValue(self::DISABLED_KEY) !== true;
    }

    public function deassimilate(User $user): void
    {
        unset($_SESSION[self::STORAGE_KEY]);
        $this->sessionStorage->deleteSessionData(self::STORAGE_KEY);
        $this->sessionStorage->deleteSessionData(self::DISABLED_KEY);
        $this->sessionStorage->storeSessionData(self::DISABLED_KEY, true, true);
        $this->startedAt = 0;
    }

    public function reassimilate(User $user): void
    {
        $this->sessionStorage->deleteSessionData(self::DISABLED_KEY);
        $this->restart($user);
    }

    public function restart(?User $user): void
    {
        unset($_SESSION[self::STORAGE_KEY]);
        if ($user === null) {
            $this->startedAt = 0;
            return;
        }

        $this->startedAt = $this->stuTime->time();
        $this->sessionStorage->deleteSessionData(self::STORAGE_KEY);
        $this->sessionStorage->storeSessionData(self::STORAGE_KEY, $this->startedAt, true);
    }

    private function getAccountStartedAt(int $now): int
    {
        $storedStart = $this->sessionStorage->getSessionValue(self::STORAGE_KEY);
        if (is_int($storedStart) && $storedStart >= 0 && $storedStart <= $now) {
            return $storedStart;
        }
        if ($storedStart !== false) {
            $this->sessionStorage->deleteSessionData(self::STORAGE_KEY);
        }
        $this->sessionStorage->storeSessionData(self::STORAGE_KEY, $now, true);

        return $now;
    }
}
