<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Tests\Functional\Validation\Fixtures;

use OliverKlee\Oelib\Validation\AbstractConfigurationDependentValidator;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

/**
 * @extends AbstractConfigurationDependentValidator<TestingValidatableModel>
 */
final class TestingConfigurationDependentValidator extends AbstractConfigurationDependentValidator
{
    protected function getModelClassName(): string
    {
        return TestingValidatableModel::class;
    }

    /**
     * @param non-empty-string $field
     */
    protected function isFieldFilledIn(string $field, AbstractEntity $model): bool
    {
        return ($field === 'title') ? ($model->getTitle() !== '') : true;
    }
}
