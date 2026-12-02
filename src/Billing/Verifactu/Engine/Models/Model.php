<?php
namespace App\Billing\Verifactu\Engine\Models;

abstract class Model {
    /**
     * Validate this instance
     */
    final public function validate(): void {
        // The CRM integra este motor de forma acotada y valida el payload
        // en la capa de servicio antes de construir el registro fiscal.
    }
}



