<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMultiDomainBundle\Tests\Functional;

use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\UserBundle\Entity\Role;
use Mautic\UserBundle\Entity\User;
use Mautic\UserBundle\Model\RoleModel;
use MauticPlugin\MauticMultiDomainBundle\Entity\Multidomain;
use MauticPlugin\MauticMultiDomainBundle\Security\Permissions\MultidomainPermissions;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin pages, menu item and role permissions of the Multi Domain plugin.
 */
final class MultidomainControllerFunctionalTest extends MauticMysqlTestCase
{
    public function testAdminSeesMenuItemAndList(): void
    {
        $this->createMultidomain('sender@example.com', 'https://trk.example.net');

        $crawler = $this->client->request(Request::METHOD_GET, '/s/multidomain');
        self::assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('a[href="/s/multidomain"]'), 'the main menu links to the Multi Domain list');
        $this->assertStringContainsString('sender@example.com', $crawler->filter('#multidomainTable')->text());
    }

    public function testAdminCreatesEditsAndDeletesAnEntry(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/s/multidomain/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name=multidomain_type]')->form();
        $form['multidomain_type[email]']->setValue('news@example.com');
        $form['multidomain_type[domain]']->setValue('https://trk.example.net');
        $this->client->submit($form);
        self::assertResponseIsSuccessful();

        $entity = $this->em->getRepository(Multidomain::class)->findOneBy(['email' => 'news@example.com']);
        $this->assertInstanceOf(Multidomain::class, $entity);
        $this->assertSame('https://trk.example.net', $entity->getDomain());

        $crawler = $this->client->request(Request::METHOD_GET, '/s/multidomain/view/'.$entity->getId());
        self::assertResponseIsSuccessful();
        $this->assertStringContainsString('https://trk.example.net', $crawler->text());

        $crawler = $this->client->request(Request::METHOD_GET, '/s/multidomain/edit/'.$entity->getId());
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name=multidomain_type]')->form();
        $form['multidomain_type[domain]']->setValue('https://links.example.org');
        $this->client->submit($form);
        self::assertResponseIsSuccessful();

        $this->em->clear();
        $entity = $this->em->getRepository(Multidomain::class)->find($entity->getId());
        $this->assertSame('https://links.example.org', $entity?->getDomain());

        $id = $entity->getId();
        $this->client->request(Request::METHOD_POST, '/s/multidomain/delete/'.$id);
        self::assertResponseIsSuccessful();
        $this->em->clear();
        $this->assertNotInstanceOf(Multidomain::class, $this->em->getRepository(Multidomain::class)->find($id));
    }

    public function testFormRejectsInvalidValues(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/s/multidomain/new');
        $form    = $crawler->filter('form[name=multidomain_type]')->form();
        $form['multidomain_type[email]']->setValue('not-an-email');
        $form['multidomain_type[domain]']->setValue('not a url');
        $this->client->submit($form);

        self::assertResponseIsSuccessful();
        $this->assertCount(0, $this->em->getRepository(Multidomain::class)->findAll());
    }

    public function testRoleFormOffersMultiDomainPermissions(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/s/roles/new');
        self::assertResponseIsSuccessful();
        $this->assertGreaterThan(
            0,
            $crawler->filter('input[name^="role[permissions][multidomain:items]"]')->count(),
            'the role editor lists the Multi Domain permissions'
        );
    }

    /**
     * Mautic keeps the built menu in a static variable for the whole PHP process, so the menu
     * cannot be compared between users over HTTP in one test run. Check its access rule instead.
     */
    public function testMenuItemFollowsTheViewPermission(): void
    {
        $config = require __DIR__.'/../../Config/config.php';
        $access = $config['menu']['main']['mautic.multidomain.menu']['access'] ?? null;
        $this->assertSame('multidomain:items:view', $access);

        [$bundle, $name, $level] = explode(':', $access);
        $security                = self::getContainer()->get(CorePermissions::class);
        $this->assertInstanceOf(CorePermissions::class, $security);
        $permissionObject = $security->getPermissionObjects()[$bundle] ?? null;
        $this->assertInstanceOf(MultidomainPermissions::class, $permissionObject, 'Mautic finds the plugin permissions by the name used in the menu');

        $viewer = $this->createUserWithPermissions(['multidomain:items' => ['viewown', 'viewother']]);
        $other  = $this->createUserWithPermissions(['multidomain:export' => ['enable']]);

        $this->assertTrue($permissionObject->isGranted($this->bitsOf($viewer, $bundle), $name, $level), 'a user with view permission sees the menu item');
        $this->assertFalse($permissionObject->isGranted($this->bitsOf($other, $bundle), $name, $level), 'a user without view permission does not see the menu item');
    }

    public function testUserWithViewPermissionSeesList(): void
    {
        $this->createMultidomain('sender@example.com', 'https://trk.example.net');
        $this->loginUser($this->createUserWithPermissions(['multidomain:items' => ['viewown', 'viewother']]));

        $crawler = $this->ajax(Request::METHOD_GET, '/s/multidomain');
        $this->assertStringContainsString('sender@example.com', $crawler->filter('#multidomainTable')->text());

        $this->client->xmlHttpRequest(Request::METHOD_GET, '/s/multidomain/new');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN, 'view permission alone does not allow creating entries');
    }

    public function testUserWithCreatePermissionCreatesAnEntry(): void
    {
        $this->loginUser($this->createUserWithPermissions(['multidomain:items' => ['viewown', 'viewother', 'create']]));

        $form = $this->ajax(Request::METHOD_GET, '/s/multidomain/new')->filter('form[name=multidomain_type]')->form();
        $form['multidomain_type[email]']->setValue('team@example.com');
        $form['multidomain_type[domain]']->setValue('https://trk.example.net');
        $this->client->request(Request::METHOD_POST, '/s/multidomain/new', $form->getPhpValues(), [], $this->createAjaxHeaders());
        self::assertResponseIsSuccessful();

        $this->assertInstanceOf(Multidomain::class, $this->em->getRepository(Multidomain::class)->findOneBy(['email' => 'team@example.com']));
    }

    public function testUserWithoutPermissionIsDenied(): void
    {
        $this->loginUser($this->createUserWithPermissions([]));

        $this->client->xmlHttpRequest(Request::METHOD_GET, '/s/multidomain');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    /**
     * Requests the page as Mautic's own JavaScript does: the answer holds only the page content,
     * not the left menu. Users who are not admins get the menu of every plugin, and any broken
     * menu item of another plugin would otherwise fail these tests.
     *
     * @param array<string, mixed> $parameters
     */
    private function ajax(string $method, string $uri, array $parameters = []): Crawler
    {
        $this->client->xmlHttpRequest($method, $uri, $parameters);
        self::assertResponseIsSuccessful();
        $response = json_decode((string) $this->client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($response);
        $this->assertArrayHasKey('newContent', $response);

        return new Crawler((string) $response['newContent'], 'https://localhost'.$uri);
    }

    /**
     * @return array<string, int> permission name => bits, as Mautic stores them for the user's role
     */
    private function bitsOf(User $user, string $bundle): array
    {
        $bits = [];
        foreach ($user->getRole()->getPermissions() as $permission) {
            if ($permission->getBundle() === $bundle) {
                $bits[$permission->getName()] = $permission->getBitwise();
            }
        }

        return $bits;
    }

    private function createMultidomain(string $email, string $domain): Multidomain
    {
        $entity = new Multidomain();
        $entity->setEmail($email);
        $entity->setDomain($domain);
        $this->em->persist($entity);
        $this->em->flush();

        return $entity;
    }

    /**
     * @param array<string, string[]> $permissions
     */
    private function createUserWithPermissions(array $permissions): User
    {
        $role = new Role();
        $role->setName('Multi Domain test role '.bin2hex(random_bytes(3)));
        $role->setIsAdmin(false);
        $this->em->persist($role);

        $roleModel = self::getContainer()->get(RoleModel::class);
        $this->assertInstanceOf(RoleModel::class, $roleModel);
        $roleModel->setRolePermissions($role, $permissions);

        $user = new User();
        $user->setUsername('md-'.bin2hex(random_bytes(3)));
        $user->setEmail($user->getUsername().'@example.com');
        $user->setFirstName('Multi');
        $user->setLastName('Domain');
        $user->setPassword('password');
        $user->setRole($role);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
