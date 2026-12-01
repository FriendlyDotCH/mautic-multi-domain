<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMultiDomainBundle\Security\Permissions;

use Mautic\CoreBundle\Security\Permissions\AbstractPermissions;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Found by Mautic because it lives in Security/Permissions and its name ends in "Permissions".
 * The name must match the first part of the permission strings ("multidomain:items:view").
 */
class MultidomainPermissions extends AbstractPermissions
{
    public function getName(): string
    {
        return 'multidomain';
    }

    public function definePermissions(): void
    {
        $this->addExtendedPermissions('items');
        // Mautic's standard view page checks "multidomain:export:enable" for users who are not admins.
        $this->addCustomPermission('export', ['enable' => 1024]);
    }

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $data
     */
    public function buildForm(FormBuilderInterface &$builder, array $options, array $data): void
    {
        $this->addExtendedFormFields('multidomain', 'items', $builder, $data);
        $this->addCustomFormFields(
            $this->getName(),
            'export',
            $builder,
            'mautic.core.permissions.export',
            ['mautic.core.permissions.enable' => 'enable'],
            $data
        );
    }
}
