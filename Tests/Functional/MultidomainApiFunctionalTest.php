<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMultiDomainBundle\Tests\Functional;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\MauticMultiDomainBundle\Entity\Multidomain;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The REST API described in README.md, called as the admin user.
 */
final class MultidomainApiFunctionalTest extends MauticMysqlTestCase
{
    public function testCreateReadEditListAndDelete(): void
    {
        $created = $this->call(Request::METHOD_POST, '/api/multidomain/new', ['email' => 'news@example.com', 'domain' => 'https://trk.example.net'], Response::HTTP_CREATED);
        $id      = $created['multidomain']['id'];
        $this->assertSame('news@example.com', $created['multidomain']['email']);

        $one = $this->call(Request::METHOD_GET, '/api/multidomain/'.$id);
        $this->assertSame('https://trk.example.net', $one['multidomain']['domain']);

        $edited = $this->call(Request::METHOD_PATCH, '/api/multidomain/'.$id.'/edit', ['domain' => 'https://links.example.org']);
        $this->assertSame('https://links.example.org', $edited['multidomain']['domain']);

        $all = $this->call(Request::METHOD_GET, '/api/multidomain');
        $this->assertSame(1, (int) $all['total']);

        $this->call(Request::METHOD_DELETE, '/api/multidomain/'.$id.'/delete');
        $this->em->clear();
        $this->assertNotInstanceOf(Multidomain::class, $this->em->getRepository(Multidomain::class)->find($id));
    }

    public function testRejectsInvalidDomain(): void
    {
        $response = $this->call(Request::METHOD_POST, '/api/multidomain/new', ['email' => 'news@example.com', 'domain' => 'not a url'], Response::HTTP_BAD_REQUEST);

        $this->assertArrayHasKey('errors', $response);
        $this->assertCount(0, $this->em->getRepository(Multidomain::class)->findAll());
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $uri, array $payload = [], int $status = Response::HTTP_OK): array
    {
        $this->client->request($method, $uri, $payload);
        $content = (string) $this->client->getResponse()->getContent();
        self::assertResponseStatusCodeSame($status, $content);

        $decoded = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($decoded);

        return $decoded;
    }
}
