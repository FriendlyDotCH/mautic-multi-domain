<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMultiDomainBundle\Tests\Unit\EventListener;

use MauticPlugin\MauticMultiDomainBundle\EventListener\MultidomianSubscriber;
use MauticPlugin\MauticMultiDomainBundle\MultiDomainEvents;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelEvents;

final class MultidomianSubscriberTest extends TestCase
{
    public function testListensToTheEventsTheModelDispatches(): void
    {
        $events = MultidomianSubscriber::getSubscribedEvents();

        $this->assertArrayHasKey(MultiDomainEvents::POST_SAVE, $events);
        $this->assertArrayHasKey(MultiDomainEvents::POST_DELETE, $events);
    }

    public function testLeavesFormEmbedsWithMfIdsToTheFocusPlugin(): void
    {
        $this->assertArrayNotHasKey(KernelEvents::REQUEST, MultidomianSubscriber::getSubscribedEvents());
    }
}
