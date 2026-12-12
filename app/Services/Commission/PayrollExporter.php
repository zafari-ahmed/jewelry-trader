<?php

namespace App\Services\Commission;

use App\Models\Commission;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * CSV export for payroll. The column mapping is configuration
 * (commission.payroll_export_column_mapping), because the target payroll
 * system's format is not known yet — a new column is a settings change, not a
 * deploy.
 */
class PayrollExporter
{
    /** Values a mapping may point at. */
    private const RESOLVERS = [
        'user.id' => 'userId',
        'user.name' => 'userName',
        'user.email' => 'userEmail',
        'order.number' => 'orderNumber',
        'amount' => 'amount',
        'amount_cents' => 'amountCents',
        'commissionable' => 'commissionable',
        'status' => 'status',
        'period_end' => 'periodEnd',
        'paid_at' => 'paidAt',
        // How the person is engaged, as the business has recorded it. A
        // payroll system needs this to know whether to withhold, and a
        // contractor's earnings belong on a different return entirely.
        'worker.classification' => 'workerClassification',
        'worker.tax_form' => 'workerTaxForm',
    ];

    public function headers(): array
    {
        return array_keys($this->mapping());
    }

    public function rows(Collection $commissions, ?string $periodEnd = null): array
    {
        return $commissions->map(fn (Commission $c) => $this->row($c, $periodEnd))->all();
    }

    public function toCsv(Collection $commissions, ?string $periodEnd = null): string
    {
        $handle = fopen('php://temp', 'r+');

        fputcsv($handle, $this->headers());

        foreach ($this->rows($commissions, $periodEnd) as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function row(Commission $commission, ?string $periodEnd): array
    {
        $row = [];

        foreach ($this->mapping() as $column => $source) {
            $row[] = $this->resolve($commission, $source, $periodEnd);
        }

        return $row;
    }

    private function resolve(Commission $commission, string $source, ?string $periodEnd): string|int|null
    {
        return match (self::RESOLVERS[$source] ?? null) {
            'userId' => $commission->user_id,
            'userName' => $commission->user?->name,
            'userEmail' => $commission->user?->email,
            'orderNumber' => $commission->order?->order_number,
            'amount' => number_format($commission->amount_cents / 100, 2, '.', ''),
            'amountCents' => $commission->amount_cents,
            'commissionable' => number_format($commission->commissionable_cents / 100, 2, '.', ''),
            'status' => $commission->status,
            'periodEnd' => $periodEnd,
            'paidAt' => $commission->paid_at?->toDateString(),
            'workerClassification' => $this->assignmentFor($commission)?->worker_classification
                ?? \App\Models\StaffCommissionAssignment::EMPLOYEE,
            'workerTaxForm' => $this->assignmentFor($commission)?->taxForm() ?? 'W-2',
            // An unmapped source is reported rather than silently blank.
            default => "[unmapped: {$source}]",
        };
    }

    /**
     * The agreement in force when this commission was earned.
     *
     * Looked up by date rather than taking the person's current agreement:
     * somebody who changed status in March must not have January's earnings
     * reported under the new arrangement.
     */
    private function assignmentFor(Commission $commission): ?\App\Models\StaffCommissionAssignment
    {
        $on = ($commission->calculated_at ?? $commission->created_at)?->toDateString();

        if (! $commission->user_id || ! $on) {
            return null;
        }

        return \App\Models\StaffCommissionAssignment::query()
            ->where('user_id', $commission->user_id)
            ->whereDate('effective_from', '<=', $on)
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on))
            ->orderByDesc('effective_from')
            ->first();
    }

    private function mapping(): array
    {
        $mapping = Setting::get('commission.payroll_export_column_mapping', []);

        return is_array($mapping) && $mapping !== [] ? $mapping : [
            'employee_id' => 'user.id',
            'employee_name' => 'user.name',
            'period_end' => 'period_end',
            'amount' => 'amount',
        ];
    }
}
