<?php

namespace App\Domain\Sales\Contracts;

use App\Domain\Sales\Models\CashRegister;

/**
 * Interfață pentru adaptoare hardware viitoare (case de marcat conectate).
 * Nu există nicio implementare activă: aplicația NU emite și NU simulează documente fiscale.
 * O implementare reală depinde de modelul casei, protocol, driver și teste la locație.
 */
interface FiscalDeviceAdapter
{
    /** Identificatorul adaptorului, ex. „datecs-dp25”. */
    public function code(): string;

    /** Verifică legătura cu aparatul; aruncă excepție dacă nu răspunde. */
    public function ping(CashRegister $register): void;

    /** Citește un raport Z deja emis de aparat: ['fiscal_date','z_number','total','cash','card','other']. */
    public function readZReport(CashRegister $register, int $zNumber): array;

    /** Citește vânzările detaliate ale unei zile fiscale: linii cu cheile din SalesService::FIELDS. */
    public function readSales(CashRegister $register, string $fiscalDate): iterable;
}
