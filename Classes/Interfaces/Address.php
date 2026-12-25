<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Interfaces;

/**
 * This interfaces represents a postal address.
 */
interface Address
{
    public function getCity(): string;

    public function getStreet(): string;

    public function getZip(): string;

    public function getPhoneNumber(): string;
}
