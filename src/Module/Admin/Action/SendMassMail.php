<?php

declare(strict_types=1);

namespace Stu\Module\Admin\Action;

use InvalidArgumentException;
use Override;
use request;
use RuntimeException;
use Stu\Lib\Mail\MailFactoryInterface;
use Stu\Module\Admin\View\MassMail\MassMail;
use Stu\Module\Control\ActionControllerInterface;
use Stu\Module\Control\Component\Action\ActionControllerContext;
use Stu\Module\Logging\LoggerUtilFactoryInterface;
use Stu\Module\Logging\LoggerUtilInterface;
use Stu\Module\Logging\LogLevelEnum;
use Stu\Module\Message\Lib\PrivateMessageSenderInterface;
use Stu\Module\PlayerSetting\Lib\UserConstants;
use Stu\Orm\Entity\User;
use Stu\Orm\Repository\UserRepositoryInterface;

final class SendMassMail implements ActionControllerInterface
{
    public const string ACTION_IDENTIFIER = 'B_MASS_MAIL';

    private const int MEDIUM_EMAIL = 1;
    private const int MEDIUM_PM = 2;
    private const int MAX_USER_ID = 2_147_483_647;

    private LoggerUtilInterface $loggerUtil;

    public function __construct(
        private MailFactoryInterface $mailFactory,
        private PrivateMessageSenderInterface $privateMessageSender,
        private UserRepositoryInterface $userRepository,
        LoggerUtilFactoryInterface $loggerUtilFactory
    ) {
        $this->loggerUtil = $loggerUtilFactory->getLoggerUtil();
    }

    #[Override]
    public function handle(ActionControllerContext $context): void
    {
        $context->setView(MassMail::VIEW_IDENTIFIER);

        $text = trim(request::postStringFatal('text'));
        $subject = trim(request::postStringFatal('subject'));
        $medium = request::postInt('medium');
        $selection = trim((string) request::postString('user_ids'));

        if (!in_array($medium, [self::MEDIUM_EMAIL, self::MEDIUM_PM], true)) {
            $context->getInfo()->addInformation(_('Bitte ein Empfangsmedium auswählen'));
            return;
        }

        if ($selection === '') {
            $recipients = $medium === self::MEDIUM_EMAIL
                ? $this->userRepository->getNonNpcList()
                : $this->userRepository->findAll();
        } else {
            $ids = array_filter(array_map($this->parsePlayerId(...), explode(',', $selection)));
            $recipients = $ids === []
                ? []
                : $this->userRepository->findBy(['id' => array_unique($ids)], ['id' => 'ASC']);
        }

        $sentIds = [];
        foreach ($recipients as $user) {
            $sent = $medium === self::MEDIUM_EMAIL
                ? $this->sendEmail($user, $text, $subject)
                : $this->sendPm($user->getId(), $text, $subject);
            if ($sent) {
                $sentIds[] = $user->getId();
            }
        }

        $context->getInfo()->addInformationf(
            _('Die %s wurde an %s verschickt'),
            $medium === self::MEDIUM_EMAIL ? 'E-Mail' : 'PM',
            $this->formatRecipients($selection === '', ...$sentIds)
        );
    }

    private function parsePlayerId(string $value): ?int
    {
        $value = trim($value);
        if (!ctype_digit($value)) {
            return null;
        }

        $id = (int) $value;
        return User::isUserNpc($id) || $id > self::MAX_USER_ID ? null : $id;
    }

    private function formatRecipients(bool $all, int ...$sentIds): string
    {
        return match (true) {
            $sentIds === [] => _('keinen Spieler'),
            $all => sprintf(_('%d Spieler'), count($sentIds)),
            count($sentIds) === 1 => sprintf(_('die ID %d'), $sentIds[0]),
            default => sprintf(_('die IDs %s'), implode(', ', $sentIds))
        };
    }

    private function sendEmail(User $user, string $text, string $subject): bool
    {
        try {
            $this->mailFactory->createStuMail()
                ->addTo($user->getRegistration()->getEmail())
                ->setSubject($subject)
                ->withDefaultSender()
                ->setBody($text)
                ->send();
            return true;
        } catch (InvalidArgumentException | RuntimeException) {
            $this->loggerUtil->init("mail", LogLevelEnum::ERROR);
            $this->loggerUtil->log(sprintf(
                "Error while sending Mass-Mail to user-ID %d! Subject: %s",
                $user->getId(),
                $subject
            ));
            return false;
        }
    }

    private function sendPm(int $recipientId, string $text, string $subject): bool
    {
        if ($recipientId === UserConstants::USER_NOONE) {
            return false;
        }

        try {
            $this->privateMessageSender->send(
                UserConstants::USER_NOONE,
                $recipientId,
                sprintf("[b]Betreff: %s[/b]\n\n%s", $subject, $text)
            );
            return true;
        } catch (InvalidArgumentException $exception) {
            $this->loggerUtil->init('pm', LogLevelEnum::ERROR);
            $this->loggerUtil->log($exception->getMessage());
            return false;
        }
    }

    #[Override]
    public function performSessionCheck(): bool
    {
        return true;
    }
}
