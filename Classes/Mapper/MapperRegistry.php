<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Mapper;

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * This class represents a registry for mappers. The mappers must be located in
 * the directory Mapper/ in each extension. Extension can use mappers from
 * other extensions as well.
 */
class MapperRegistry
{
    /**
     * @var array<class-string<AbstractDataMapper<*>>, AbstractDataMapper<*>> already created mappers (by class name)
     */
    private array $mappers = [];

    /**
     * Retrieves a dataMapper by class name.
     *
     * @template M of AbstractDataMapper<*>
     *
     * @param class-string<M> $className the name of an existing mapper class
     *
     * @return M the mapper instance of the provided class
     *
     * @throws \InvalidArgumentException if there is no such mapper
     */
    public function getByClassName(string $className): AbstractDataMapper
    {
        // @phpstan-ignore-next-line We are explicitly testing for a contract violation here.
        if ($className === '') {
            throw new \InvalidArgumentException('$className must not be empty.', 1_331_488_868);
        }

        if (isset($this->mappers[$className])) {
            /** @var M $mapper */
            $mapper = $this->mappers[$className];
        } else {
            if (!\class_exists($className)) {
                throw new \InvalidArgumentException(
                    'No mapper class "' . $className . '" could be found.',
                    1_632_844_178,
                );
            }

            $mapper = GeneralUtility::makeInstance($className);
            $this->mappers[$className] = $mapper;
        }

        return $mapper;
    }

    /**
     * Sets a mapper that can be returned via get.
     *
     * This function is to be used for testing purposes only.
     *
     * @template M of AbstractDataMapper<*>
     *
     * @param class-string<M> $className the class name of the mapper to set
     * @param M $mapper the mapper to set, must be an instance of `$className`
     *
     * @throws \InvalidArgumentException
     * @throws \BadMethodCallException
     */
    public function setByClassName(string $className, AbstractDataMapper $mapper): void
    {
        if (!$mapper instanceof $className) {
            throw new \InvalidArgumentException(
                'The provided mapper is not an instance of ' . $className . '.',
                1_331_488_915,
            );
        }

        if (isset($this->mappers[$className])) {
            throw new \BadMethodCallException(
                'There already is a ' . $className . ' mapper registered. '
                . 'Overwriting existing mappers is not allowed.',
                1_331_488_928,
            );
        }

        $this->mappers[$className] = $mapper;
    }
}
