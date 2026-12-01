<?php

namespace MauticPlugin\MauticMultiDomainBundle\EventListener;

use Mautic\AssetBundle\Helper\TokenHelper as AssetTokenHelper;
use Mautic\CoreBundle\Event as MauticEvents;
use Mautic\CoreBundle\Helper\IpLookupHelper;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Helper\TokenHelper;
use Mautic\PageBundle\Helper\TokenHelper as PageTokenHelper;
use Mautic\PageBundle\Model\TrackableModel;
use MauticPlugin\MauticMultiDomainBundle\Event\MultidomainEvent;
use MauticPlugin\MauticMultiDomainBundle\Model\MultidomainModel;
use MauticPlugin\MauticMultiDomainBundle\MultiDomainEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class MultidomianSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly IpLookupHelper $ipHelper,
        private readonly AuditLogModel $auditLogModel,
        private readonly TrackableModel $trackableModel,
        private readonly PageTokenHelper $pageTokenHelper,
        private readonly AssetTokenHelper $assetTokenHelper,
        private readonly MultidomainModel $multidomainModel,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            MultiDomainEvents::POST_SAVE     => ['onMultidomainPostSave', 0],
            MultiDomainEvents::POST_DELETE   => ['onMultidomainDelete', 0],
            'mautic.multidomain_replacement' => ['onTokenReplacement', 0],
        ];
    }

    /**
     * Add an entry to the audit log.
     */
    public function onMultidomainPostSave(MultidomainEvent $event): void
    {
        $entity = $event->getMultidomain();
        if ($details = $event->getChanges()) {
            $log = [
                'bundle'    => 'multidomain',
                'object'    => 'multidomain',
                'objectId'  => $entity->getId(),
                'action'    => ($event->isNew()) ? 'create' : 'update',
                'details'   => $details,
                'ipAddress' => $this->ipHelper->getIpAddressFromRequest(),
            ];

            $this->auditLogModel->writeToLog($log);
        }
    }

    /**
     * Add a delete entry to the audit log.
     */
    public function onMultidomainDelete(MultidomainEvent $event): void
    {
        $entity = $event->getMultidomain();
        $log    = [
            'bundle'    => 'multidomain',
            'object'    => 'multidomain',
            'objectId'  => $entity->deletedId,
            'action'    => 'delete',
            'details'   => ['name' => $entity->getName()],
            'ipAddress' => $this->ipHelper->getIpAddressFromRequest(),
        ];
        $this->auditLogModel->writeToLog($log);
    }

    public function onTokenReplacement(MauticEvents\TokenReplacementEvent $event): void
    {
        /** @var Lead $lead */
        $lead         = $event->getLead();
        $content      = $event->getContent();
        $clickthrough = $event->getClickthrough();

        if ($content) {
            $tokens = array_merge(
                $this->pageTokenHelper->findPageTokens($content, $clickthrough),
                $this->assetTokenHelper->findAssetTokens($content, $clickthrough)
            );

            if ($lead && $lead->getId()) {
                $tokens = array_merge($tokens, TokenHelper::findLeadTokens($content, $lead->getProfileFields()));
            }

            [$content, $trackables] = $this->trackableModel->parseContentForTrackables(
                $content,
                $tokens,
                'multidomain',
                $clickthrough['multidomain_id']
            );

            $multidomain = $this->multidomainModel->getEntity($clickthrough['multidomain_id']);

            foreach ($trackables as $token => $trackable) {
                $tokens[$token] = $this->trackableModel->generateTrackableUrl($trackable, $clickthrough, false, []);
            }

            $content = str_replace(array_keys($tokens), array_values($tokens), $content);

            $event->setContent($content);
        }
    }
}
