<?php

declare(strict_types=1);

namespace OliverKlee\Oelib\Model;

/**
 * This class represents a currency.
 *
 * @deprecated #1573 will be removed in version 8.0
 */
class Currency extends AbstractModel
{
    public function getIsoAlpha3Code(): string
    {
        return $this->getAsString('cu_iso_3');
    }

    public function hasLeftSymbol(): bool
    {
        return $this->hasString('cu_symbol_left');
    }

    public function getLeftSymbol(): string
    {
        return $this->getAsString('cu_symbol_left');
    }

    public function hasRightSymbol(): bool
    {
        return $this->hasString('cu_symbol_right');
    }

    public function getRightSymbol(): string
    {
        return $this->getAsString('cu_symbol_right');
    }

    public function getThousandsSeparator(): string
    {
        return $this->getAsString('cu_thousands_point');
    }

    public function getDecimalSeparator(): string
    {
        return $this->getAsString('cu_decimal_point');
    }

    /**
     * Returns the number of decimal digits.
     *
     * @return int<0, max>
     */
    public function getDecimalDigits(): int
    {
        return $this->getAsNonNegativeInteger('cu_decimal_digits');
    }
}
