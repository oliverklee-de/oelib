<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Tests\Unit\DataStructures\Fixtures;

use OliverKlee\Oelib\DataStructures\AbstractObjectWithPublicAccessors;

final class TestingObjectWithPublicAccessors extends AbstractObjectWithPublicAccessors
{
    /**
     * @var array<string, mixed> the data for this object
     */
    private array $data = [];

    /**
     * Sets the data of this object.
     *
     * @param array<string, mixed> $data the data to set, may be empty
     */
    public function setData(array $data): void
    {
        $this->data = $data;
    }

    /**
     * @param non-empty-string $key
     */
    protected function get(string $key): mixed
    {
        return $this->data[$key] ?? null;
    }

    /**
     * Sets the value of the data item for the key $key.
     *
     * @param non-empty-string $key
     */
    protected function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    /**
     * Checks that `$key` is not empty.
     *
     * @param string $key a key to check
     *
     * @throws \InvalidArgumentException if $key is empty
     */
    public function checkForNonEmptyKey(string $key): void
    {
        parent::checkForNonEmptyKey($key);
    }
}
