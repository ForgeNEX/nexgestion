<?php

declare(strict_types=1);

namespace App\Reports;

use PDO;

interface ReportProviderInterface
{
    public function run(PDO $pdo, array $filters = []): ReportResult;
}
