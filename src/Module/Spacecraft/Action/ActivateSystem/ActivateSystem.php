<?php

declare(strict_types=1);

namespace Stu\Module\Spacecraft\Action\ActivateSystem;

use request;
use Stu\Component\Game\JavascriptExecutionTypeEnum;
use Stu\Component\Spacecraft\System\Control\ActivatorDeactivatorHelperInterface;
use Stu\Component\Spacecraft\System\SpacecraftSystemTypeEnum;
use Stu\Module\Control\ActionControllerInterface;
use Stu\Module\Control\Component\Action\ActionControllerContext;
use Stu\Module\Spacecraft\View\ShowSpacecraft\ShowSpacecraft;

final class ActivateSystem implements ActionControllerInterface
{
    public const string ACTION_IDENTIFIER = 'B_ACTIVATE_SYSTEM';

    public function __construct(private ActivatorDeactivatorHelperInterface $helper) {}

    #[\Override]
    public function handle(ActionControllerContext $context): void
    {
        $context->setView(ShowSpacecraft::VIEW_IDENTIFIER);
        $type = SpacecraftSystemTypeEnum::getByName(request::getStringFatal('type'));

        if ($type === SpacecraftSystemTypeEnum::GRAVITON_PULSE_EMITTER || $type === SpacecraftSystemTypeEnum::PLANETARY_SCANNER) {
            $context->getInfo()->addInformation('Wähle zuerst ein Ziel in den Systemeinstellungen aus');
            return;
        }

        if (request::getInt('isfleet')) {
            $this->helper->activateFleet(
                request::getIntFatal('id'),
                $type,
                $context
            );
        } else {
            $this->helper->activate(
                request::getIntFatal('id'),
                $type,
                $context->getInfo()
            );
        }

        if ($type->isReloadOnActivation()) {
            $context->addExecuteJS(
                sprintf('showSystemSettingsWindow(null, "%s");setAjaxMandatory(false);', $type->name),
                JavascriptExecutionTypeEnum::AFTER_RENDER
            );
        }
    }

    #[\Override]
    public function performSessionCheck(): bool
    {
        return true;
    }
}
