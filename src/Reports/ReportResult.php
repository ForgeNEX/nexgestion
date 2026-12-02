<?php

declare(strict_types=1);

namespace App\Reports;

final class ReportResult
{
    /**
     * @param array<int, array{key:string,label:string,type?:string}> $columns
     * @param array<int, array<string,mixed>> $rows
     * @param array<string,mixed> $meta
     * @param array<string,mixed> $totals
     * @param array<int, array<string,mixed>> $charts
     */
    public function __construct(
        private readonly array $columns,
        private readonly array $rows,
        private readonly array $meta = [],
        private readonly array $totals = [],
        private readonly array $charts = [],
    ) {
    }

    public function columns(): array
    {
        return $this->columns;
    }

    public function rows(): array
    {
        return $this->rows;
    }

    public function meta(): array
    {
        return $this->meta;
    }

    public function totals(): array
    {
        return $this->totals;
    }

    public function charts(): array
    {
        return $this->charts;
    }
}
