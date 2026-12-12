<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a person is engaged, recorded alongside what they are paid.
 *
 * The client asked for independent contractors and subcontractors so that
 * employment taxes would not apply. This column records the answer; it does
 * not produce it, and nothing in this codebase can.
 *
 * In California the test is AB5's ABC test, and it starts from the
 * presumption that a worker is an employee. The engager has to establish all
 * three of: the worker is free from control and direction in fact as well as
 * by contract; the work is outside the usual course of the business; and the
 * worker is independently established in that trade. A salesperson selling a
 * jeweller's stock, on the jeweller's floor, to the jeweller's customers,
 * fails the second limb before anybody reaches the other two.
 *
 * Which is why the default here is `employee`. A field that defaulted the
 * other way would be a piece of software quietly recommending a
 * classification, and misclassification carries back taxes, penalties and
 * personal liability for whoever signed it off. The determination belongs to
 * the business's accountant or employment counsel. This column holds what
 * they decided, so payroll exports and the written agreement (Labor Code
 * §2751, which applies to contractors too) stay consistent with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_commission_assignments', function (Blueprint $table) {
            $table->string('worker_classification')->default('employee')->after('user_id');
            // Who made the call, and on what basis. A classification with no
            // decision behind it is the one that gets expensive later.
            $table->string('classification_basis')->nullable()->after('worker_classification');
        });
    }

    public function down(): void
    {
        Schema::table('staff_commission_assignments', function (Blueprint $table) {
            $table->dropColumn(['worker_classification', 'classification_basis']);
        });
    }
};
