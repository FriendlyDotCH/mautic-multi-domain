<?php

namespace MauticPlugin\MauticMultiDomainBundle\EventListener;

use Doctrine\ORM\EntityManager;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\EmojiHelper;
use Mautic\EmailBundle\EmailEvents;
use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Event\EmailSendEvent;
use Mautic\EmailBundle\Model\EmailModel;
use Mautic\PageBundle\Entity\Redirect;
use Mautic\PageBundle\Entity\Trackable;
use Mautic\PageBundle\Model\RedirectModel;
use Mautic\PageBundle\Model\TrackableModel;
use MauticPlugin\MauticMultiDomainBundle\Model\MultidomainModel;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class BuilderSubscriber implements EventSubscriberInterface
{
    /**
     * Mautic's own host, scheme and ports, read from the router before the first email changes them.
     *
     * @var array{host: string, scheme: string, httpPort: int, httpsPort: int}|null
     */
    private ?array $defaultContext = null;

    public function __construct(
        private readonly CoreParametersHelper $coreParametersHelper,
        private readonly EmailModel $emailModel,
        private readonly TrackableModel $pageTrackableModel,
        private readonly RedirectModel $pageRedirectModel,
        private readonly TranslatorInterface $translator,
        private readonly EntityManager $entityManager,
        private readonly MultidomainModel $multidomainModel,
        private readonly RouterInterface $router,
        private readonly \MauticPlugin\MauticMultiDomainBundle\Entity\MultidomainRepository $multidomainRepository,
    ) {
    }

    /**
     * @return array<string, array<int, array<int, string|int>>>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            EmailEvents::EMAIL_ON_SEND  => [
                ['onEmailGenerate', 0],
                // Ensure this is done last in order to catch all tokenized URLs
                ['convertUrlsToTokens', -9999],
            ],
            EmailEvents::EMAIL_ON_DISPLAY => [
                ['onEmailGenerate', -999],
                // Ensure this is done last in order to catch all tokenized URLs
                ['convertUrlsToTokens', -9999],
            ],
        ];
    }

    public function onEmailGenerate(EmailSendEvent $event): void
    {
        $idHash       = $event->getIdHash();
        $lead         = $event->getLead();
        $email        = $event->getEmail();
        $senderEmail  = null;
        $senderDomain = null;

        if (!$email instanceof Email) {
            $this->useDomain(null);

            return;
        }

        if (null == $idHash) {
            // Generate a bogus idHash to prevent errors for routes that may include it
            $idHash = uniqid();
        }

        $unsubscribeText = $this->coreParametersHelper->get('unsubscribe_text');
        $webviewText     = $this->coreParametersHelper->get('webview_text');

        // Check if the Mailer is Owner is set, if not then search the sender email from Email channels From address
        // And finally if nothing is set, use the mailer from email if it is not blank.
        $senderEmail         = $this->coreParametersHelper->get('mailer_from_email');
        $mailerIsOwnerGlobal = $this->coreParametersHelper->get('mailer_is_owner');
        $mailerIsOwner       = $email->getUseOwnerAsMailer();

        if (($mailerIsOwnerGlobal || $mailerIsOwner) && $lead['id']) {
            $ownerEmail      = $event->getTokens()['{ownerfield=email}'] ?? null;
            if (!empty($ownerEmail)) {
                $senderEmail = $ownerEmail;
            }
        }
        if (empty($ownerEmail) && $email->getFromAddress()) {
            $senderEmail = $email->getFromAddress();
        }

        if ($senderEmail) {
            // Get the Domain from the MultiDomain Configuration by email.
            $multiDomain = $this->multidomainRepository->findOneBy(['email' => $senderEmail]);

            if ($multiDomain) {
                $senderDomain = $multiDomain->getDomain();
                $messageId    = $this->multidomainModel->generateMessageId($multiDomain);
                $event->addTextHeader('Message-ID', $messageId);
            }
        }

        // Every email starts from Mautic's own domain, so a domain never carries over to the next email.
        $this->useDomain($senderDomain);

        if (!$unsubscribeText) {
            $unsubscribeText = $this->translator->trans('mautic.email.unsubscribe.text', ['%link%' => '|URL|']);
        }
        $unsubscribeText = str_replace('|URL|', $this->buildUrl('mautic_email_unsubscribe', ['idHash' => $idHash]), $unsubscribeText);
        $event->addToken('{unsubscribe_text}', EmojiHelper::toHtml($unsubscribeText));

        $event->addToken('{unsubscribe_url}', $this->buildUrl('mautic_email_unsubscribe', ['idHash' => $idHash]));

        if (!$webviewText) {
            $webviewText = $this->translator->trans('mautic.email.webview.text', ['%link%' => '|URL|']);
        }
        $webviewText = str_replace('|URL|', $this->buildUrl('mautic_email_webview', ['idHash' => $idHash]), $webviewText);
        $event->addToken('{webview_text}', EmojiHelper::toHtml($webviewText));

        // Show public email preview if the lead is not known to prevent 404
        if (empty($lead['id'])) {
            $event->addToken('{webview_url}', $this->buildUrl('mautic_email_preview', ['objectId' => $email->getId()]));
        } else {
            $event->addToken('{webview_url}', $this->buildUrl('mautic_email_webview', ['idHash' => $idHash]));
        }

        $signatureText = $this->coreParametersHelper->get('default_signature_text');
        $fromName      = $this->coreParametersHelper->get('mailer_from_name');
        $signatureText = str_replace('|FROM_NAME|', $fromName, nl2br($signatureText));
        $event->addToken('{signature}', EmojiHelper::toHtml($signatureText));
        $event->addToken('{subject}', EmojiHelper::toHtml($event->getSubject()));
    }

    public function convertUrlsToTokens(EmailSendEvent $event): void
    {
        if ($event->isInternalSend() || $this->coreParametersHelper->get('disable_trackable_urls')) {
            // Don't convert urls
            return;
        }

        $email   = $event->getEmail();
        $emailId = ($email) ? $email->getId() : null;
        if (!$email instanceof Email) {
            $email = $this->emailModel->getEntity($emailId);
        }

        $utmTags      = $email->getUtmTags();
        $clickthrough = $event->generateClickthrough();
        $trackables   = $this->parseContentForUrls($event, $emailId);

        foreach ($trackables as $token => $trackable) {
            $url = ($trackable instanceof Trackable)
                ?
                $this->pageTrackableModel->generateTrackableUrl($trackable, $clickthrough, false, $utmTags)
                :
                $this->pageRedirectModel->generateRedirectUrl($trackable, $clickthrough, false, $utmTags);

            $event->addToken($token, $url);
        }
    }

    /**
     * Parses content for URLs and tokens.
     *
     * @param int|null $emailId
     *
     * @return mixed
     */
    private function parseContentForUrls(EmailSendEvent $event, $emailId)
    {
        static $convertedContent = [];

        // Prevent parsing the exact same content over and over
        if (!isset($convertedContent[$event->getContentHash()])) {
            $html = $event->getContent();
            $text = $event->getPlainText();

            $contentTokens = $event->getTokens();

            [$content, $trackables] = $this->pageTrackableModel->parseContentForTrackables(
                [$html, $text],
                $contentTokens,
                ($emailId) ? 'email' : null,
                $emailId
            );

            [$html, $text] = $content;
            unset($content);

            if ($html) {
                $event->setContent($html);
            }
            if ($text) {
                $event->setPlainText($text);
            }

            $convertedContent[$event->getContentHash()] = $trackables;

            // Don't need to preserve Trackable or Redirect entities in memory
            $this->entityManager->clear(Redirect::class);
            $this->entityManager->clear(Trackable::class);

            unset($html, $text, $trackables);
        }

        return $convertedContent[$event->getContentHash()];
    }

    /**
     * Points the router at the tracking domain, or back at Mautic's own domain when $domain is empty.
     * The router stays like this for the rest of the email, on purpose: Mautic builds the tracking
     * pixel, the List-Unsubscribe header and the click tracking links after this listener.
     */
    private function useDomain(?string $domain): void
    {
        $context = $this->router->getContext();
        $this->defaultContext ??= [
            'host'      => $context->getHost(),
            'scheme'    => $context->getScheme(),
            'httpPort'  => $context->getHttpPort(),
            'httpsPort' => $context->getHttpsPort(),
        ];

        $target = $this->defaultContext;
        $parts  = $domain ? parse_url($domain) : false;
        if (is_array($parts) && !empty($parts['host'])) {
            $target['host']      = $parts['host'];
            $target['scheme']    = $parts['scheme'] ?? $target['scheme'];
            $target['httpPort']  = 'http' === $target['scheme'] ? ($parts['port'] ?? 80) : $target['httpPort'];
            $target['httpsPort'] = 'https' === $target['scheme'] ? ($parts['port'] ?? 443) : $target['httpsPort'];
        }

        $context->setHost($target['host']);
        $context->setScheme($target['scheme']);
        $context->setHttpPort($target['httpPort']);
        $context->setHttpsPort($target['httpsPort']);
    }

    /**
     * @param array<string, mixed> $routeParams
     */
    private function buildUrl(string $route, array $routeParams = []): string
    {
        return $this->router->generate($route, $routeParams, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
