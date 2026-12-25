<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Validation;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;
use TYPO3\CMS\Extbase\Validation\Error as ValidationError;
use TYPO3\CMS\Extbase\Validation\Validator\AbstractValidator;

/**
 * Checks that the fields that are configured to be required are filled in.
 *
 * The subclasses need to configure the class name of the model to be validated in the generics and in
 * `$this->getModelClassName()`, change `$this->$configurationKey` (if needed) and implement `isFieldFilledIn()`.
 *
 * The code of `isFieldFilledIn()` could look like this:
 *
 * ```php
 * switch ($field) {
 *     case 'name':
 *         $result = $model->getName() !== '';
 *         break;
 *     case 'city':
 *         $result = $model->getCity() !== '';
 *         break;
 *     default:
 *         $result = true; * ```
 * }
 *
 * return $result;
 * ```
 *
 * @template M of AbstractEntity
 */
abstract class AbstractConfigurationDependentValidator extends AbstractValidator
{
    /**
     * the name of the configuration variable with the required model fields
     *
     * @var non-empty-string
     */
    protected $configurationKey = 'requiredFields';

    /**
     * @var bool
     */
    protected $acceptsEmptyValues = false;

    /**
     * @var list<non-empty-string>
     */
    private array $requiredFields = [];

    /**
     * @param array<string, string> $settings
     */
    public function setSettings(array $settings): void
    {
        $requiredFieldsSetting = $settings[$this->configurationKey] ?? '';
        $this->requiredFields = GeneralUtility::trimExplode(',', $requiredFieldsSetting, true);
    }

    protected function isValid(mixed $value): void
    {
        $modelClassName = $this->getModelClassName();
        if (!$value instanceof $modelClassName) {
            return;
        }

        foreach ($this->requiredFields as $field) {
            if (!$this->isFieldFilledIn($field, $value)) {
                $errorMessage = $this->translateErrorMessage('validationError.fillInField', 'oelib') ?? '';
                $error = new ValidationError($errorMessage, 1_651_765_504);
                $this->result->forProperty($field)->addError($error);
            }
        }
    }

    /**
     * @return class-string<M>
     */
    abstract protected function getModelClassName(): string;

    /**
     * @param M $model
     */
    abstract protected function isFieldFilledIn(string $field, AbstractEntity $model): bool;
}
