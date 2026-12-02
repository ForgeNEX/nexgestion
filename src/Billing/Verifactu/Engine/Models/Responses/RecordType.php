<?php
namespace App\Billing\Verifactu\Engine\Models\Responses;

/**
 * Tipo de registro
 */
enum RecordType: string {
    /** Registro */
    case Registration = 'Alta';

    /** Anulación */
    case Cancellation = 'Anulacion';
}



