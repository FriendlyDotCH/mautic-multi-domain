<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMultiDomainBundle;

/**
 * Names of the events that MultidomainModel dispatches. The model and its listeners both use
 * these constants, so the names cannot drift apart again.
 */
final class MultiDomainEvents
{
    public const PRE_SAVE = 'mautic.multidomain_pre_save';

    public const POST_SAVE = 'mautic.multidomain_post_save';

    public const PRE_DELETE = 'mautic.multidomain_pre_delete';

    public const POST_DELETE = 'mautic.multidomain_post_delete';
}
