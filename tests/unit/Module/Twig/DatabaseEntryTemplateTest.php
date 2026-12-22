<?php

declare(strict_types=1);

namespace Stu\Module\Twig;

use Dom\HTMLDocument;
use Stu\StuTestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

final class DatabaseEntryTemplateTest extends StuTestCase
{
    public function testOnlyDiscoveredEntriesHaveDirectLinksInEveryCategory(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../../../../src'));
        $categories = [
            1 => 'isCategoryRumpTypes',
            2 => 'displayDefaultList',
            3 => 'isCategoryTradePosts',
            4 => 'isCategoryRegion',
            5 => 'isCategoryColonyClasses',
            6 => 'isCategoryStarSystemTypes',
            7 => 'isCategoryStarSystems',
            9 => 'isCategoryRumpTypes'
        ];
        foreach ($categories as $id => $flag) {
            $html = $twig->render('html/database/databasecategory.twig', ['CATEGORY' => [
                'getId' => $id,
                $flag => true,
                'getEntries' => [
                    ['wasDiscovered' => true, 'getId' => 42, 'getDescription' => 'A & B', 'getDiscoveryDate' => 1],
                    ['wasDiscovered' => false, 'getId' => 43, 'getDescription' => 'Unbekannt']
                ]
            ]]);
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
            self::assertCount(1, $document->querySelectorAll('a'));
            $link = $document->querySelector('a');
            self::assertSame('A & B', trim($link->textContent));
            self::assertSame("database.php?SHOW_ENTRY=1&cat=$id&ent=42", $link->getAttribute('href'));
            self::assertStringContainsString('switchInnerContent', $link->getAttribute('onclick'));
            self::assertStringNotContainsString('Unbekannt', $html);
        }
    }

    public function testNpcShipMediaIsVisibleToAdminsAndNpcsWithoutADetailsColumn(): void
    {
        $twig = new Environment(new ChainLoader([
            new FilesystemLoader(__DIR__ . '/../../../../src'),
            new ArrayLoader(['media.twig' => '{% if enabled %}<figure>{{ RUMP.getId }}</figure>{% endif %}'])
        ]));
        $twig->addFilter(new TwigFilter('numberWithThousandSeperator', 'strval'));
        $twig->addFilter(new TwigFilter('formatSeconds', 'strval'));
        $twig->addGlobal('EXTENSIONS', new class {
            public function templates(string $slot): array
            {
                return $slot === 'database.rump.media' ? ['media.twig'] : [];
            }
        });
        $entry = $twig->load('html/database/databaseEntry.twig');
        $vars = [
            'ENTRY' => ['getTypeObject' => ['getMacro' => 'shiprump']],
            'RUMP' => ['getId' => 42, 'getIsNpc' => true, 'isStation' => false]
        ];
        $admin = ['IS_ADMIN' => true, 'IS_NPC' => false];
        $npc = ['IS_ADMIN' => false, 'IS_NPC' => true];
        $player = ['IS_ADMIN' => false, 'IS_NPC' => false];
        self::assertSame('', trim($entry->render($vars + $player + ['enabled' => true])));
        foreach ([$admin, $npc] as $role) {
            self::assertSame('', trim($entry->render($vars + $role + ['enabled' => false])));
            $html = $entry->render($vars + $role + ['enabled' => true]);
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
            self::assertCount(1, $document->querySelectorAll('.database-rump-layout > *'));
            self::assertSame('42', $document->querySelector('.database-rump-layout > figure')->textContent);
            self::assertCount(0, $document->querySelectorAll('table'));
        }

        $vars['RUMP']['getIsNpc'] = false;
        self::assertStringContainsString('Rumpfdetails', $entry->render($vars + $player));
        $vars['RUMP']['getIsNpc'] = true;
        $vars['RUMP']['isStation'] = true;
        self::assertSame('', trim($entry->render($vars + $npc + ['enabled' => true])));
        self::assertStringContainsString('<figure>42</figure>', $entry->render($vars + $admin + ['enabled' => true]));
    }
}
