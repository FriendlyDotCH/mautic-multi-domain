<?php

declare(strict_types=1);

namespace MauticPlugin\MauticMultiDomainBundle\Tests\Unit\EventListener;

use Doctrine\ORM\EntityManager;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Event\EmailSendEvent;
use Mautic\EmailBundle\Model\EmailModel;
use Mautic\PageBundle\Model\RedirectModel;
use Mautic\PageBundle\Model\TrackableModel;
use MauticPlugin\MauticMultiDomainBundle\Entity\Multidomain;
use MauticPlugin\MauticMultiDomainBundle\Entity\MultidomainRepository;
use MauticPlugin\MauticMultiDomainBundle\EventListener\BuilderSubscriber;
use MauticPlugin\MauticMultiDomainBundle\Model\MultidomainModel;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class BuilderSubscriberTest extends TestCase
{
    private RequestContext $context;

    /**
     * @var array<string, Multidomain> sender email => entry
     */
    private array $entries = [];

    /**
     * @var array<string, mixed>
     */
    private array $parameters = [
        'mailer_from_email'      => 'default@example.com',
        'mailer_from_name'       => 'Mautic',
        'mailer_is_owner'        => false,
        'unsubscribe_text'       => '<a href="|URL|">Unsubscribe</a>',
        'webview_text'           => '<a href="|URL|">View online</a>',
        'default_signature_text' => 'Regards, |FROM_NAME|',
    ];

    private BuilderSubscriber $subscriber;

    protected function setUp(): void
    {
        $this->context = new RequestContext('', 'GET', 'mautic.example.com', 'https');

        $routes = new RouteCollection();
        $routes->add('mautic_email_unsubscribe', new Route('/email/unsubscribe/{idHash}'));
        $routes->add('mautic_email_webview', new Route('/email/view/{idHash}'));
        $routes->add('mautic_email_preview', new Route('/email/preview/{objectId}'));
        $generator = new UrlGenerator($routes, $this->context);

        $router = $this->createStub(RouterInterface::class);
        $router->method('getContext')->willReturn($this->context);
        $router->method('generate')->willReturnCallback(
            static fn (string $name, array $parameters, int $type): string => $generator->generate($name, $parameters, $type)
        );

        $coreParameters = $this->createStub(CoreParametersHelper::class);
        $coreParameters->method('get')->willReturnCallback(fn (string $name): mixed => $this->parameters[$name] ?? null);

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $repository = $this->createStub(MultidomainRepository::class);
        $repository->method('findOneBy')->willReturnCallback(fn (array $criteria): ?Multidomain => $this->entries[$criteria['email']] ?? null);

        $model = $this->getMockBuilder(MultidomainModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();

        $this->subscriber = new BuilderSubscriber(
            $coreParameters,
            $this->createStub(EmailModel::class),
            $this->createStub(TrackableModel::class),
            $this->createStub(RedirectModel::class),
            $translator,
            $this->createStub(EntityManager::class),
            $model,
            $router,
            $repository,
        );
    }

    public function testUsesTrackingDomainOfTheFromAddress(): void
    {
        $this->addEntry('news@example.com', 'https://trk.example.net');
        $event = $this->sendEvent($this->email('news@example.com'));

        $this->subscriber->onEmailGenerate($event);

        $tokens = $event->getTokens(false);
        $this->assertSame('https://trk.example.net/email/unsubscribe/abc123', $tokens['{unsubscribe_url}']);
        $this->assertSame('https://trk.example.net/email/view/abc123', $tokens['{webview_url}']);
        $this->assertStringContainsString('https://trk.example.net/email/unsubscribe/abc123', (string) $tokens['{unsubscribe_text}']);
        $this->assertStringContainsString('https://trk.example.net/email/view/abc123', (string) $tokens['{webview_text}']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}@trk\.example\.net$/', $event->getTextHeaders()['Message-ID']);
    }

    public function testDomainDoesNotCarryOverToTheNextEmail(): void
    {
        $this->addEntry('news@example.com', 'http://trk.example.net:8080');
        $this->subscriber->onEmailGenerate($this->sendEvent($this->email('news@example.com')));

        $event = $this->sendEvent($this->email('other@example.com'));
        $this->subscriber->onEmailGenerate($event);

        $this->assertSame('https://mautic.example.com/email/unsubscribe/abc123', $event->getTokens(false)['{unsubscribe_url}']);
        $this->assertSame('mautic.example.com', $this->context->getHost());
        $this->assertSame('https', $this->context->getScheme());
        $this->assertSame(80, $this->context->getHttpPort());
    }

    public function testSwitchesBetweenTwoTrackingDomains(): void
    {
        $this->addEntry('news@example.com', 'https://trk.example.net');
        $this->addEntry('sales@example.com', 'https://links.example.org');

        $first = $this->sendEvent($this->email('news@example.com'));
        $this->subscriber->onEmailGenerate($first);
        $second = $this->sendEvent($this->email('sales@example.com'));
        $this->subscriber->onEmailGenerate($second);

        $this->assertSame('https://trk.example.net/email/unsubscribe/abc123', $first->getTokens(false)['{unsubscribe_url}']);
        $this->assertSame('https://links.example.org/email/unsubscribe/abc123', $second->getTokens(false)['{unsubscribe_url}']);
    }

    public function testRouterKeepsTheTrackingDomainForTheRestOfTheEmail(): void
    {
        $this->addEntry('news@example.com', 'https://trk.example.net');

        $this->subscriber->onEmailGenerate($this->sendEvent($this->email('news@example.com')));

        $this->assertSame('trk.example.net', $this->context->getHost(), 'the tracking pixel and the List-Unsubscribe header are built after this listener');
    }

    public function testUsesPortOfTheTrackingDomain(): void
    {
        $this->addEntry('news@example.com', 'https://trk.example.net:8443');
        $event = $this->sendEvent($this->email('news@example.com'));

        $this->subscriber->onEmailGenerate($event);

        $this->assertSame('https://trk.example.net:8443/email/unsubscribe/abc123', $event->getTokens(false)['{unsubscribe_url}']);
    }

    public function testEventWithoutEmailEntityResetsTheDomain(): void
    {
        $this->addEntry('news@example.com', 'https://trk.example.net');
        $this->subscriber->onEmailGenerate($this->sendEvent($this->email('news@example.com')));

        $this->subscriber->onEmailGenerate(new EmailSendEvent(null, ['idHash' => 'abc123', 'lead' => ['id' => 1]]));

        $this->assertSame('mautic.example.com', $this->context->getHost());
    }

    public function testUsesSchemeOfTheTrackingDomain(): void
    {
        $this->addEntry('news@example.com', 'http://trk.example.net');
        $event = $this->sendEvent($this->email('news@example.com'));

        $this->subscriber->onEmailGenerate($event);

        $this->assertSame('http://trk.example.net/email/unsubscribe/abc123', $event->getTokens(false)['{unsubscribe_url}']);
    }

    public function testKeepsMauticDomainForSenderWithoutEntry(): void
    {
        $this->addEntry('news@example.com', 'https://trk.example.net');
        $event = $this->sendEvent($this->email('other@example.com'));

        $this->subscriber->onEmailGenerate($event);

        $this->assertSame('https://mautic.example.com/email/unsubscribe/abc123', $event->getTokens(false)['{unsubscribe_url}']);
        $this->assertArrayNotHasKey('Message-ID', $event->getTextHeaders());
    }

    public function testFallsBackToGlobalSenderWhenEmailHasNoFromAddress(): void
    {
        $this->addEntry('default@example.com', 'https://global.example.net');
        $event = $this->sendEvent($this->email(null));

        $this->subscriber->onEmailGenerate($event);

        $this->assertSame('https://global.example.net/email/unsubscribe/abc123', $event->getTokens(false)['{unsubscribe_url}']);
    }

    public function testUsesOwnerAsSenderWhenEmailIsSentAsOwner(): void
    {
        $this->addEntry('owner@example.com', 'https://owner.example.net');
        $email = $this->email(null);
        $email->setUseOwnerAsMailer(true);
        $event = $this->sendEvent($email, ['{ownerfield=email}' => 'owner@example.com']);

        $this->subscriber->onEmailGenerate($event);

        $this->assertSame('https://owner.example.net/email/unsubscribe/abc123', $event->getTokens(false)['{unsubscribe_url}']);
    }

    public function testUsesPublicPreviewForUnknownContact(): void
    {
        $this->addEntry('news@example.com', 'https://trk.example.net');
        $event = $this->sendEvent($this->email('news@example.com'), [], ['id' => null]);

        $this->subscriber->onEmailGenerate($event);

        $this->assertSame('https://trk.example.net/email/preview/7', $event->getTokens(false)['{webview_url}']);
    }

    public function testIgnoresEventsWithoutEmail(): void
    {
        $event = new EmailSendEvent(null, ['idHash' => 'abc123', 'lead' => ['id' => 1]]);

        $this->subscriber->onEmailGenerate($event);

        $this->assertSame([], $event->getTokens(false));
    }

    public function testFillsSignatureAndSubjectTokens(): void
    {
        $event = $this->sendEvent($this->email(null));

        $this->subscriber->onEmailGenerate($event);

        $tokens = $event->getTokens(false);
        $this->assertSame('Regards, Mautic', $tokens['{signature}']);
        $this->assertSame('Hello', $tokens['{subject}']);
    }

    private function addEntry(string $email, string $domain): void
    {
        $this->entries[$email] = (new Multidomain())->setEmail($email)->setDomain($domain);
    }

    private function email(?string $fromAddress): Email
    {
        $email = new class() extends Email {
            public function getId(): int
            {
                return 7;
            }
        };
        $email->setSubject('Hello');
        $email->setFromAddress($fromAddress);

        return $email;
    }

    /**
     * @param array<string, string>   $tokens
     * @param array<string, int|null> $lead
     */
    private function sendEvent(Email $email, array $tokens = [], array $lead = ['id' => 1]): EmailSendEvent
    {
        return new EmailSendEvent(null, [
            'email'  => $email,
            'idHash' => 'abc123',
            'lead'   => $lead,
            'tokens' => $tokens,
        ]);
    }
}
