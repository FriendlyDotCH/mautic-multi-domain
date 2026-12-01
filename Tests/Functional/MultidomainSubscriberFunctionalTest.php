<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMultiDomainBundle\Tests\Functional;

use Mautic\CoreBundle\Entity\AuditLog;
use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\MauticMultiDomainBundle\Entity\Multidomain;
use MauticPlugin\MauticMultiDomainBundle\Model\MultidomainModel;
use Symfony\Component\HttpFoundation\Request;

/**
 * Audit log entries and the form embed script, through the real event dispatcher.
 */
final class MultidomainSubscriberFunctionalTest extends MauticMysqlTestCase
{
    public function testWritesAuditLogOnCreateUpdateAndDelete(): void
    {
        $model = self::getContainer()->get(MultidomainModel::class);
        $this->assertInstanceOf(MultidomainModel::class, $model);

        $entity = (new Multidomain())->setEmail('news@example.com')->setDomain('https://trk.example.net');
        $model->saveEntity($entity);
        $id = $entity->getId();

        $entity->setDomain('https://links.example.org');
        $model->saveEntity($entity);

        $model->deleteEntity($entity);

        $this->assertSame(['create', 'update', 'delete'], $this->auditActions($id));

        $delete = $this->em->getRepository(AuditLog::class)->findOneBy(['bundle' => 'multidomain', 'objectId' => $id, 'action' => 'delete']);
        $this->assertSame(['name' => 'news@example.com'], $delete?->getDetails());
    }

    public function testFormEmbedScriptWorksForIdsStartingWithMf(): void
    {
        $this->client->request(Request::METHOD_GET, '/form/generate.js?id=mf-1');
        $status = $this->client->getResponse()->getStatusCode();

        $this->assertLessThan(500, $status, 'an embed with an id starting with "mf-" must not crash');
        $this->assertFalse($this->client->getResponse()->isRedirection(), 'there is no Multi Domain page to redirect embeds to');
    }

    public function testFormEmbedScriptStillWorksForOtherIds(): void
    {
        $this->client->request(Request::METHOD_GET, '/form/generate.js?id=1');

        $this->assertLessThan(500, $this->client->getResponse()->getStatusCode());
        $this->assertFalse($this->client->getResponse()->isRedirection());
    }

    /**
     * @return string[]
     */
    private function auditActions(int $id): array
    {
        $logs = $this->em->getRepository(AuditLog::class)->findBy(['bundle' => 'multidomain', 'object' => 'multidomain', 'objectId' => $id], ['id' => 'ASC']);

        return array_map(static fn (AuditLog $log): string => (string) $log->getAction(), $logs);
    }
}
