<?php

declare(strict_types=1);

// Capability técnica sin UI propia. Los consumidores deben solicitar ajax=1.
if (isset($module_action_result) && is_array($module_action_result)) {
    return;
}
return;
