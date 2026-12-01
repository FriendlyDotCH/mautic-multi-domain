<?php

namespace MauticPlugin\MauticMultiDomainBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Mautic\ApiBundle\Serializer\Driver\ApiMetadataDriver;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;
use Mautic\CoreBundle\Entity\FormEntity;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Mapping\ClassMetadata;

/**
 * This class processes payment requests from Webpayment
 * Class Multidomain.
 */
class Multidomain extends FormEntity
{
    /**
     * Read by Mautic's standard view page, for the export permission of users who are not admins.
     */
    public const ENTITY_NAME = 'multidomain';

    /**
     * @var int
     */
    private $id;

    /**
     * @var string
     */
    private $email;

    /**
     * @var string
     */
    private $domain;

    public static function loadValidatorMetadata(ClassMetadata $metadata): void
    {
        $metadata->addConstraint(new UniqueEntity(fields: 'email'));
        $metadata->addPropertyConstraint(
            'email',
            new Assert\NotBlank(
                message: 'mautic.multidomain.email.required'
            )
        );

        $metadata->addPropertyConstraint(
            'email',
            new Assert\Email(
                message: 'mautic.multidomain.email.invalid'
            )
        );

        $metadata->addPropertyConstraint(
            'domain',
            new Assert\NotBlank(
                message: 'mautic.multidomain.domain.required'
            )
        );

        $metadata->addPropertyConstraint(
            'domain',
            new Assert\Url(
                message: 'mautic.multidomain.domain.invalid'
            )
        );
    }

    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);

        $builder->setTable('multi_domain')
            ->setCustomRepositoryClass(MultidomainRepository::class);

        // Helper functions
        $builder->addId();

        $builder->createField('email', 'string')
            ->columnName('email')
            ->build();

        $builder->createField('domain', 'text')
            ->columnName('domain')
            ->build();
    }

    /**
     * Prepares the metadata for API usage.
     */
    public static function loadApiMetadata(ApiMetadataDriver $metadata): void
    {
        $metadata->setGroupPrefix('multidomain')
            ->addListProperties(
                [
                    'id',
                    'email',
                    'domain',
                ]
            )
            ->build();
    }

    /**
     * @return mixed
     */
    public function getId()
    {
        return $this->id;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->isChanged('email', $email);
        $this->email = $email;

        return $this;
    }

    public function getDomain(): ?string
    {
        return $this->domain;
    }

    public function setDomain(string $text): self
    {
        $this->isChanged('domain', $text);
        $this->domain = $text;

        return $this;
    }

    /**
     * Get Fake name to be compatable with getName of commonEntity.
     */
    public function getName(): ?string
    {
        return $this->email;
    }

    /**
     * Set Fake name to be compatable with getName of commonEntity.
     */
    public function setName(string $email): self
    {
        $this->setEmail($email);

        return $this;
    }
}
