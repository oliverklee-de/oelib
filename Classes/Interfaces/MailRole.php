<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Interfaces;

/**
 * This interfaces represents an email role, e.g. a sender or a recipient.
 */
interface MailRole
{
    public function getName(): string;

    public function getEmailAddress(): string;
}
