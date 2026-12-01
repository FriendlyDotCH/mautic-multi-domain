<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMultiDomainBundle\Tests\Unit\Model;

use MauticPlugin\MauticMultiDomainBundle\Entity\Multidomain;
use MauticPlugin\MauticMultiDomainBundle\Model\MultidomainModel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MultidomainModelTest extends TestCase
{
    private \PHPUnit\Framework\MockObject\MockObject $model;

    protected function setUp(): void
    {
        $this->model = $this->getMockBuilder(MultidomainModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
    }

    public function testMessageIdUsesTheHostOfTheTrackingDomain(): void
    {
        $entry = (new Multidomain())->setEmail('news@example.com')->setDomain('https://trk.example.net/some/path');

        $first  = $this->model->generateMessageId($entry);
        $second = $this->model->generateMessageId($entry);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}@trk\.example\.net$/', $first);
        $this->assertNotSame($first, $second, 'every message gets its own ID');
    }

    public function testMessageIdNeedsADomainWithHost(): void
    {
        $entry = (new Multidomain())->setEmail('news@example.com')->setDomain('trk.example.net');

        $this->expectException(\Exception::class);
        $this->model->generateMessageId($entry);
    }

    public function testActionRouteAndPermissionBaseMatchTheConfig(): void
    {
        $this->assertSame('multidomain', $this->model->getActionRouteBase());
        $this->assertSame('multidomain:items', $this->model->getPermissionBase());
    }

    public function testNewEntityWithoutId(): void
    {
        $this->assertInstanceOf(Multidomain::class, $this->model->getEntity());
    }

    #[DataProvider('provideColors')]
    public function testIsLightColor(string $hex, bool $expected): void
    {
        $this->assertSame($expected, MultidomainModel::isLightColor($hex));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function provideColors(): iterable
    {
        yield 'white' => ['#ffffff', true];
        yield 'black' => ['#000000', false];
        yield 'without hash' => ['eeeeee', true];
    }
}
