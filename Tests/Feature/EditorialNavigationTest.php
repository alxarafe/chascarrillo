<?php

namespace Tests\Feature;

use Modules\Chascarrillo\Service\SyncService;
use PHPUnit\Framework\TestCase;

class EditorialNavigationTest extends TestCase
{
    public function testTwoLevelsPreserveParentLinkAndOrder(): void
    {
        $items = SyncService::validateNavigation([
            ['label' => 'Inicio', 'url' => '/'],
            ['label' => 'Desarrollos', 'url' => '/desarrollos', 'children' => [
                ['label' => 'ARP', 'url' => '/arp'],
                ['label' => 'AUR', 'url' => '/aur'],
            ]],
        ]);
        self::assertSame('/desarrollos', $items[1]['url']);
        self::assertSame(['/arp', '/aur'], array_column($items[1]['children'], 'url'));
    }

    /** @dataProvider invalidUrls */
    public function testRejectsUnsafeUrls(string $url): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SyncService::validateNavigation([['label' => 'Invalid', 'url' => $url]]);
    }

    public static function invalidUrls(): array
    {
        return [['javascript:alert(1)'], ['//example.org'], ['/\\example.org'], ['']];
    }

    public function testRejectsThirdLevel(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        SyncService::validateNavigation([['label' => 'A', 'url' => '/a', 'children' => [
            ['label' => 'B', 'url' => '/b', 'children' => []],
        ]]]);
    }
}
