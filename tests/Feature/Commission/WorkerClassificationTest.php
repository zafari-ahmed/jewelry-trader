<?php

namespace Tests\Feature\Commission;

use App\Models\Commission;
use App\Models\CommissionPlan;
use App\Models\Location;
use App\Models\Order;
use App\Models\Setting;
use App\Models\StaffCommissionAssignment;
use App\Models\User;
use App\Services\Commission\PayrollExporter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Recording how a person is engaged — and refusing to decide it.
 *
 * The client asked for independent contractors so that employment taxes
 * would not apply. This stores the answer and carries it into payroll. It
 * cannot produce the answer: in California the ABC test presumes employment,
 * and whether a salesperson clears it is a question for an accountant or
 * employment counsel, not for a dropdown.
 *
 * Hence the default asserted below. A field that defaulted to contractor
 * would be software quietly recommending a classification.
 */
class WorkerClassificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    private function assignment(array $attributes = []): StaffCommissionAssignment
    {
        return StaffCommissionAssignment::create($attributes + [
            'user_id' => User::factory()->create()->id,
            'commission_plan_id' => CommissionPlan::create([
                'name' => 'Flat 5%', 'type' => 'sales_based', 'config' => ['rate' => 5],
            ])->id,
            'effective_from' => now()->subYear()->toDateString(),
            'terms_text' => 'Five per cent of the sale price, paid monthly.',
        ]);
    }

    public function test_the_default_is_employee_because_the_law_presumes_it(): void
    {
        $assignment = $this->assignment();

        $this->assertSame(StaffCommissionAssignment::EMPLOYEE, $assignment->worker_classification);
        $this->assertFalse($assignment->isContractor());
        $this->assertSame('W-2', $assignment->taxForm());
    }

    public function test_a_contractor_is_reported_on_a_different_form(): void
    {
        $assignment = $this->assignment([
            'worker_classification' => StaffCommissionAssignment::CONTRACTOR,
            'classification_basis' => 'Reviewed against the ABC test by Hanley & Co, 2026-11-30.',
        ]);

        $this->assertTrue($assignment->isContractor());
        $this->assertSame('1099-NEC', $assignment->taxForm());
    }

    private function commissionFor(StaffCommissionAssignment $assignment): Commission
    {
        return Commission::create([
            'order_id' => Order::factory()->create(['location_id' => Location::factory()->create()->id])->id,
            'user_id' => $assignment->user_id,
            'commission_plan_id' => $assignment->commission_plan_id,
            'commissionable_cents' => 100000,
            'amount_cents' => 5000,
            'status' => 'approved',
            'calculated_at' => now(),
        ]);
    }

    public function test_the_payroll_export_can_carry_the_classification(): void
    {
        Setting::set('commission.payroll_export_column_mapping', [
            'employee_name' => 'user.name',
            'amount' => 'amount',
            'classification' => 'worker.classification',
            'tax_form' => 'worker.tax_form',
        ]);

        $assignment = $this->assignment(['worker_classification' => StaffCommissionAssignment::CONTRACTOR]);
        $csv = app(PayrollExporter::class)->toCsv(collect([$this->commissionFor($assignment)]));

        $this->assertStringContainsString('classification,tax_form', $csv);
        $this->assertStringContainsString('independent_contractor', $csv);
        $this->assertStringContainsString('1099-NEC', $csv);
    }

    /**
     * Somebody whose status changed in March must not have January's
     * earnings reported under the new arrangement, so the agreement is
     * matched by date rather than by taking whichever is current.
     */
    public function test_earnings_are_reported_under_the_agreement_in_force_at_the_time(): void
    {
        Setting::set('commission.payroll_export_column_mapping', ['tax_form' => 'worker.tax_form']);

        $user = User::factory()->create();
        $plan = CommissionPlan::create(['name' => 'Flat 5%', 'type' => 'sales_based', 'config' => ['rate' => 5]]);

        // Employed until the end of June, a contractor from July.
        foreach ([
            ['employee', '2026-01-01', '2026-06-30'],
            ['independent_contractor', '2026-07-01', null],
        ] as [$classification, $from, $to]) {
            StaffCommissionAssignment::create([
                'user_id' => $user->id,
                'commission_plan_id' => $plan->id,
                'worker_classification' => $classification,
                'effective_from' => $from,
                'effective_to' => $to,
                'terms_text' => 'Five per cent.',
            ]);
        }

        $exporter = app(PayrollExporter::class);

        $march = Commission::create([
            'order_id' => Order::factory()->create(['location_id' => Location::factory()->create()->id])->id,
            'user_id' => $user->id, 'commission_plan_id' => $plan->id,
            'commissionable_cents' => 100000, 'amount_cents' => 5000,
            'status' => 'approved', 'calculated_at' => '2026-03-15 10:00:00',
        ]);

        $september = Commission::create([
            'order_id' => Order::factory()->create(['location_id' => Location::factory()->create()->id])->id,
            'user_id' => $user->id, 'commission_plan_id' => $plan->id,
            'commissionable_cents' => 100000, 'amount_cents' => 5000,
            'status' => 'approved', 'calculated_at' => '2026-09-15 10:00:00',
        ]);

        $this->assertStringContainsString('W-2', $exporter->toCsv(collect([$march])));
        $this->assertStringContainsString('1099-NEC', $exporter->toCsv(collect([$september])));
    }

    /**
     * §221 still holds: nothing here introduces an automatic deduction from
     * commission. A reduction goes through the override system so it is
     * reasoned, approved and logged.
     */
    public function test_nothing_here_deducts_from_a_commission(): void
    {
        $assignment = $this->assignment(['worker_classification' => StaffCommissionAssignment::CONTRACTOR]);
        $commission = $this->commissionFor($assignment);

        $this->assertSame(5000, $commission->fresh()->amount_cents);
    }
}
