<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Model;

use OliverKlee\Oelib\Interfaces\Address;
use OliverKlee\Oelib\Interfaces\MailRole;

/**
 * This class represents a front-end user.
 */
class FrontEndUser extends AbstractModel implements MailRole, Address
{
    /**
     * Gets this user's real name.
     *
     * First, the "name" field is checked. If that is empty, the fields
     * "first_name" and "last_name" are checked. If those are empty as well,
     * the username is returned as a fallback value.
     */
    public function getName(): string
    {
        if ($this->hasString('name')) {
            $result = $this->getAsString('name');
        } elseif ($this->hasFirstName() || $this->hasLastName()) {
            $result = trim($this->getFirstName() . ' ' . $this->getLastName());
        } else {
            $result = '';
        }

        return $result;
    }

    public function hasName(): bool
    {
        return $this->hasString('name') || $this->hasFirstName()
            || $this->hasLastName();
    }

    public function setName(string $name): void
    {
        $this->setAsString('name', $name);
    }

    public function getCompany(): string
    {
        return $this->getAsString('company');
    }

    public function hasCompany(): bool
    {
        return $this->hasString('company');
    }

    public function setCompany(string $company): void
    {
        $this->setAsString('company', $company);
    }

    public function getStreet(): string
    {
        return $this->getAsString('address');
    }

    public function hasStreet(): bool
    {
        return $this->hasString('address');
    }

    public function setStreet(string $street): void
    {
        $this->setAsString('address', $street);
    }

    public function getZip(): string
    {
        return $this->getAsString('zip');
    }

    public function hasZip(): bool
    {
        return $this->hasString('zip');
    }

    public function setZip(string $zipCode): void
    {
        $this->setAsString('zip', $zipCode);
    }

    public function getCity(): string
    {
        return $this->getAsString('city');
    }

    public function hasCity(): bool
    {
        return $this->hasString('city');
    }

    public function setCity(string $city): void
    {
        $this->setAsString('city', $city);
    }

    public function getPhoneNumber(): string
    {
        return $this->getAsString('telephone');
    }

    public function hasPhoneNumber(): bool
    {
        return $this->hasString('telephone');
    }

    public function setPhoneNumber(string $phoneNumber): void
    {
        $this->setAsString('telephone', $phoneNumber);
    }

    public function getEmailAddress(): string
    {
        return $this->getAsString('email');
    }

    public function hasEmailAddress(): bool
    {
        return $this->hasString('email');
    }

    public function setEmailAddress(string $emailAddress): void
    {
        $this->setAsString('email', $emailAddress);
    }

    public function hasFirstName(): bool
    {
        return $this->hasString('first_name');
    }

    public function getFirstName(): string
    {
        return $this->getAsString('first_name');
    }

    public function setFirstName(string $firstName): void
    {
        $this->setAsString('first_name', $firstName);
    }

    public function hasLastName(): bool
    {
        return $this->hasString('last_name');
    }

    public function getLastName(): string
    {
        return $this->getAsString('last_name');
    }

    public function setLastName(string $lastName): void
    {
        $this->setAsString('last_name', $lastName);
    }

    /**
     * Gets this user's first name; if the user does not have a first name the
     * full name is returned instead.
     */
    public function getFirstOrFullName(): string
    {
        return $this->hasFirstName() ? $this->getFirstName() : $this->getName();
    }
}
