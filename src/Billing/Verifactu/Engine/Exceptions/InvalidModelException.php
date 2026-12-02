<?php
namespace App\Billing\Verifactu\Engine\Exceptions;

use RuntimeException;

/**
 * Exception thrown when a model class does not pass validation
 */
class InvalidModelException extends RuntimeException {
    /** @var array<int,string> */
    public readonly array $violations;

    /**
     * @param array<int,string> $violations
     */
    public function __construct(array $violations) {
        $this->violations = $violations;
        parent::__construct("Invalid instance of model class:\n" . $this->getHumanRepresentation());
    }

    /**
     * Get human representation of constraint violations
     *
     * @return string Human-readable constraint violations
     */
    private function getHumanRepresentation(): string {
        $res = [];
        foreach ($this->violations as $violation) {
            $res[] = '- ' . $violation;
        }
        return implode("\n", $res);
    }
}



