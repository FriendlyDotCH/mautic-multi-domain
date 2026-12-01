<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMultiDomainBundle\Tests\Unit\Security;

use MauticPlugin\MauticMultiDomainBundle\Security\Permissions\MultidomainPermissions;
use PHPUnit\Framework\TestCase;

final class MultidomainPermissionsTest extends TestCase
{
    private MultidomainPermissions $permissions;

    protected function setUp(): void
    {
        $this->permissions = new MultidomainPermissions([]);
        $this->permissions->definePermissions();
    }

    public function testNameMatchesThePermissionStrings(): void
    {
        $config = require __DIR__.'/../../../Config/config.php';

        $this->assertSame('multidomain', $this->permissions->getName());
        $this->assertStringStartsWith($this->permissions->getName().':', $config['menu']['main']['mautic.multidomain.menu']['access']);
    }

    public function testSupportsWhatTheStandardControllerAndTemplatesCheck(): void
    {
        foreach (['view', 'viewown', 'viewother', 'create', 'edit', 'editown', 'editother', 'delete', 'deleteown', 'deleteother', 'publish', 'publishown', 'publishother'] as $level) {
            $this->assertTrue($this->permissions->isSupported('items', $level), 'items:'.$level);
        }

        $this->assertTrue($this->permissions->isSupported('export', 'enable'), 'the standard view page checks export:enable');
    }

    public function testViewOnlyRoleCanViewButNotCreate(): void
    {
        $bits = ['items' => 2 | 4];

        $this->assertTrue($this->permissions->isGranted($bits, 'items', 'view'));
        $this->assertFalse($this->permissions->isGranted($bits, 'items', 'create'));
    }

    public function testFullAccessGrantsEverything(): void
    {
        $bits = ['items' => 1024];

        $this->assertTrue($this->permissions->isGranted($bits, 'items', 'create'));
        $this->assertTrue($this->permissions->isGranted($bits, 'items', 'deleteother'));
    }
}
