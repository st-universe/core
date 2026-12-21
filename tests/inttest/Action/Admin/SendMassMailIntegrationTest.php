<?php

declare(strict_types=1);

namespace Stu\Action\Admin;

use Doctrine\ORM\EntityManagerInterface;
use Mockery\MockInterface;
use Override;
use request;
use RuntimeException;
use Stu\ActionTestCase;
use Stu\Lib\Information\InformationWrapper;
use Stu\Lib\Mail\MailFactory;
use Stu\Module\Admin\Action\SendMassMail;
use Stu\Module\Admin\View\MassMail\MassMail;
use Stu\Module\Config\StuConfigInterface;
use Stu\Module\Control\Component\Action\ActionControllerContext;
use Stu\Module\Message\Lib\PrivateMessageSenderInterface;
use Stu\Orm\Entity\PrivateMessage;
use Stu\Orm\Repository\PrivateMessageRepositoryInterface;
use Stu\Orm\Repository\UserRepositoryInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class SendMassMailIntegrationTest extends ActionTestCase
{
    private MockInterface&MailerInterface $mailer;

    #[Override]
    public function setUp(): void
    {
        parent::setUp();
        $this->mailer = $this->mock(MailerInterface::class);
    }

    public function testSelectedPlayersReceiveSeparatePrivateMessages(): void
    {
        $result = $this->send(2, '102, 101, 102, 999999, 10, 103abc');

        self::assertSame('Die PM wurde an die IDs 101, 102 verschickt', $result);
        self::assertSame([101, 102], $this->getPmRecipients());
    }

    public function testMissingSystemFolderDoesNotPreventDeliveryToOtherPlayers(): void
    {
        self::assertSame('Die PM wurde an die ID 102 verschickt', $this->send(2, '102, 103, 104'));
        self::assertSame([102], $this->getPmRecipients());
    }

    public function testSelectedPlayersReceiveSeparateEmails(): void
    {
        $addresses = [];
        $this->mailer->shouldReceive('send')->twice()->andReturnUsing(static function (Email $email) use (&$addresses): void {
            self::assertCount(1, $email->getTo());
            self::assertSame('Wartung', $email->getSubject());
            self::assertSame('Testnachricht', $email->getTextBody());
            $addresses[] = $email->getTo()[0]->getAddress();
        });

        $result = $this->send(1, '102, 103, 999999, 102, 10');

        self::assertSame('Die E-Mail wurde an die IDs 102, 103 verschickt', $result);
        self::assertSame(['npc@stuniverse.de', 'user103@stuniverse.de'], $addresses);
    }

    public function testFailedEmailIsExcludedFromConfirmation(): void
    {
        $this->mailer->shouldReceive('send')->once()->andThrow(new RuntimeException());
        $this->mailer->shouldReceive('send')->once();

        self::assertSame('Die E-Mail wurde an die ID 103 verschickt', $this->send(1, '102, 103'));
    }

    public function testInvalidSelectionNeverSendsToAll(): void
    {
        $this->mailer->shouldNotReceive('send');

        self::assertSame('Die E-Mail wurde an keinen Spieler verschickt', $this->send(1, '0, 10, 102abc, , -101'));
        self::assertSame('Die E-Mail wurde an keinen Spieler verschickt', $this->send(1, '999999'));
    }

    public function testBlankSelectionEmailsAllPlayers(): void
    {
        $this->mailer->shouldReceive('send')->times(3);

        self::assertSame('Die E-Mail wurde an 3 Spieler verschickt', $this->send(1, '  '));
    }

    public function testEmptySelectionKeepsAllPrivateMessageRecipients(): void
    {
        $result = $this->send(2, '');

        self::assertSame([2, 3, 10, 11, 12, 13, 14, 15, 17, 19, 101, 102], $this->getPmRecipients());
        self::assertSame('Die PM wurde an 12 Spieler verschickt', $result);
    }

    private function getPmRecipients(): array
    {
        $em = $this->getContainer()->get(EntityManagerInterface::class);
        $em->flush();
        $em->clear();
        $messages = $this->getContainer()->get(PrivateMessageRepositoryInterface::class)
            ->findBy(['text' => "[b]Betreff: Wartung[/b]\n\nTestnachricht"], ['recip_user' => 'ASC']);
        return array_map(static fn (PrivateMessage $pm): int => $pm->getRecipientId(), $messages);
    }

    private function send(int $medium, string $selection): string
    {
        request::setMockVars([
            'medium' => $medium,
            'user_ids' => $selection,
            'subject' => 'Wartung',
            'text' => 'Testnachricht'
        ]);
        $container = $this->getContainer();
        $info = new InformationWrapper();
        $context = $this->mock(ActionControllerContext::class);
        $context->shouldReceive('setView')->once()->with(MassMail::VIEW_IDENTIFIER);
        $context->shouldReceive('getInfo')->andReturn($info);
        new SendMassMail(
            new MailFactory($this->mailer, $container->get(StuConfigInterface::class)),
            $container->get(PrivateMessageSenderInterface::class),
            $container->get(UserRepositoryInterface::class),
            $this->initLoggerUtil()
        )->handle($context);

        return $info->getInformationsAsString();
    }
}
