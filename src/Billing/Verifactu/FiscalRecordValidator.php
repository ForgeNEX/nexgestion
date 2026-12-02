<?php

declare(strict_types=1);

namespace App\Billing\Verifactu;

use App\Billing\Verifactu\Engine\Models\ComputerSystem;
use App\Billing\Verifactu\Engine\Models\Records\BreakdownDetails;
use App\Billing\Verifactu\Engine\Models\Records\CancellationRecord;
use App\Billing\Verifactu\Engine\Models\Records\FiscalIdentifier;
use App\Billing\Verifactu\Engine\Models\Records\InvoiceType;
use App\Billing\Verifactu\Engine\Models\Records\OperationType;
use App\Billing\Verifactu\Engine\Models\Records\RegimeType;
use App\Billing\Verifactu\Engine\Models\Records\RegistrationRecord;
use App\Billing\Verifactu\Engine\Models\Records\TaxType;
use RuntimeException;

require_once __DIR__ . '/FiscalIdentityValidator.php';

/**
 * Dependency-free validation boundary for the restricted fiscal flow offered
 * by the CRM. The imported engine ships Symfony attributes, but the CRM must
 * not silently skip validation when that optional package is unavailable.
 */
final class FiscalRecordValidator
{
    public function validateCancellation(CancellationRecord $record, ?ComputerSystem $system = null): void
    {
        if (!$this->isTaxIdentifier($record->invoiceId->issuerId) || trim($record->invoiceId->invoiceNumber) === '') {
            throw new RuntimeException('La anulación debe identificar una factura emitida válida.');
        }
        if ($record->previousInvoiceId === null || $record->previousHash === null || preg_match('/^[0-9A-F]{64}$/', $record->previousHash) !== 1) {
            throw new RuntimeException('La anulación debe encadenarse al último registro fiscal global.');
        }
        if (preg_match('/^[0-9A-F]{64}$/', $record->hash) !== 1 || $record->hash !== $record->calculateHash()) {
            throw new RuntimeException('La huella del registro de anulación no coincide con su contenido.');
        }
        if ($system !== null) {
            $this->validateComputerSystem($system);
        }
    }

    public function validateRegistration(RegistrationRecord $record, ?ComputerSystem $system = null): void
    {
        $isRectification = in_array($record->invoiceType, [InvoiceType::R1, InvoiceType::R2, InvoiceType::R3, InvoiceType::R4], true);
        if ($record->invoiceType !== InvoiceType::Factura && !$isRectification) {
            throw new RuntimeException('El registro fiscal solo admite facturas ordinarias y rectificativas completas por diferencias.');
        }
        if (!$this->isTaxIdentifier($record->invoiceId->issuerId) || $this->length($record->invoiceId->invoiceNumber) > 60) {
            throw new RuntimeException('El identificador fiscal de la factura no es válido.');
        }
        if (trim($record->issuerName) === '' || $this->length($record->issuerName) > 120) {
            throw new RuntimeException('La razón social del emisor no es válida.');
        }
        if (trim($record->description) === '' || $this->length($record->description) > 500) {
            throw new RuntimeException('La descripción de la operación fiscal no es válida.');
        }
        if (count($record->recipients) !== 1 || !$record->recipients[0] instanceof FiscalIdentifier) {
            throw new RuntimeException('La factura ordinaria requiere un único destinatario nacional identificado.');
        }

        $recipient = $record->recipients[0];
        if (trim($recipient->name) === '' || $this->length($recipient->name) > 120 || !$this->isTaxIdentifier($recipient->nif)) {
            throw new RuntimeException('El destinatario fiscal no tiene una razón social y NIF válidos.');
        }
        if ($record->previousInvoiceId === null xor $record->previousHash === null) {
            throw new RuntimeException('El encadenamiento fiscal requiere identificador y huella de la factura anterior.');
        }
        if ($record->previousHash !== null && preg_match('/^[0-9A-F]{64}$/', $record->previousHash) !== 1) {
            throw new RuntimeException('La huella de la factura anterior no es válida.');
        }
        if (preg_match('/^[0-9A-F]{64}$/', $record->hash) !== 1 || $record->hash !== $record->calculateHash()) {
            throw new RuntimeException('La huella del registro fiscal no coincide con su contenido.');
        }

        $base = 0.0;
        $tax = 0.0;
        if (count($record->breakdown) < 1 || count($record->breakdown) > 12) {
            throw new RuntimeException('El registro fiscal debe incluir entre uno y doce desgloses de IVA.');
        }
        foreach ($record->breakdown as $detail) {
            if (!$detail instanceof BreakdownDetails) {
                throw new RuntimeException('El registro fiscal contiene un desglose inválido.');
            }
            $this->validateBreakdown($detail, $isRectification);
            $base += (float) $detail->baseAmount;
            $tax += (float) ($detail->taxAmount ?? '0.00') + (float) ($detail->surchargeAmount ?? '0.00');
        }

        if (!$this->isMoney($record->totalTaxAmount) || !$this->isMoney($record->totalAmount)) {
            throw new RuntimeException('Los importes totales fiscales deben tener dos decimales.');
        }
        if (abs($tax - (float) $record->totalTaxAmount) > 0.02 || abs(($base + $tax) - (float) $record->totalAmount) > 0.02) {
            throw new RuntimeException('Los totales del registro fiscal no coinciden con su desglose.');
        }

        if ($system !== null) {
            $this->validateComputerSystem($system);
        }
    }

    private function validateBreakdown(BreakdownDetails $detail, bool $allowNegative): void
    {
        if ($detail->taxType !== TaxType::IVA || $detail->regimeType !== RegimeType::C01 || !in_array($detail->operationType, [OperationType::Subject, OperationType::PassiveSubject], true)) {
            throw new RuntimeException('El desglose fiscal no pertenece al alcance de IVA ordinario soportado.');
        }
        if (!$this->isMoney($detail->baseAmount) || !$this->isMoney((string) $detail->taxAmount) || $detail->taxRate === null || preg_match('/^\d{1,3}\.\d{2}$/', $detail->taxRate) !== 1) {
            throw new RuntimeException('El desglose de IVA contiene importes o tipo impositivo inválidos.');
        }
        if ((!$allowNegative && ((float) $detail->baseAmount <= 0 || (float) $detail->taxAmount < 0))
            || ($allowNegative && (float) $detail->baseAmount === 0.0)
            || (float) $detail->taxRate > 100) {
            throw new RuntimeException('El desglose de IVA contiene valores fuera de rango.');
        }
        if (abs(((float) $detail->baseAmount * ((float) $detail->taxRate / 100)) - (float) $detail->taxAmount) > 0.02) {
            throw new RuntimeException('La cuota de IVA no coincide con la base y el tipo impositivo.');
        }
    }

    private function validateComputerSystem(ComputerSystem $system): void
    {
        if (trim($system->vendorName) === '' || $this->length($system->vendorName) > 120 || !$this->isTaxIdentifier($system->vendorNif)) {
            throw new RuntimeException('La identidad del productor de software no es válida para VERI*FACTU.');
        }
        if (trim($system->name) === '' || $this->length($system->name) > 30 || trim($system->id) === '' || $this->length($system->id) > 2 || trim($system->version) === '' || $this->length($system->version) > 50 || trim($system->installationNumber) === '' || $this->length($system->installationNumber) > 100) {
            throw new RuntimeException('La identificación del sistema informático no es válida para VERI*FACTU.');
        }
    }

    private function isTaxIdentifier(string $value): bool
    {
        return FiscalIdentityValidator::isValidSpanishIdentifier($value);
    }

    private function isMoney(string $value): bool
    {
        return preg_match('/^-?\d{1,12}\.\d{2}$/', $value) === 1;
    }

    private function length(string $value): int
    {
        return mb_strlen($value, 'UTF-8');
    }
}
