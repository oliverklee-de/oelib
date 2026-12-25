<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Email;

use OliverKlee\Oelib\Interfaces\MailRole;

/**
 * A general email subject.
 */
class GeneralEmailRole implements MailRole
{
    public function __construct(protected string $emailAddress, protected string $name = '') {}

    public function getEmailAddress(): string
    {
        return $this->emailAddress;
    }

    public function getName(): string
    {
        return $this->name;
    }
}
