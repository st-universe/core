<?php

declare(strict_types=1);

use Stu\Config\Init;
use Stu\Extension\ExtensionAssetPublisher;
use Stu\Extension\ExtensionRegistry;

require dirname(__DIR__) . '/vendor/autoload.php';

$publisher = new ExtensionAssetPublisher(dirname(__DIR__));
foreach ($publisher->publish(Init::getContainer()->get(ExtensionRegistry::class)) as $path) {
    echo $path . PHP_EOL;
}
