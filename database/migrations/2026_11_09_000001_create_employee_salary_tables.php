<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employees & salary management.
 *
 *  employees        - staff records (optionally linked to a technician)
 *  salary_slips     - one row per employee per month (unique), the "salary sheet"
 *  salary_payments  - money actually paid against a slip (full or part); each one also writes an office_expenses row
 *  salary_advances  - advance / loan given to an employee, recovered later through salary_slips.advance_deduction
 */
class CreateEmployeeSalaryTables extends Migration
{
    public function up()
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('phone', 30)->nullable()->index();
            $table->string('designation', 80)->index();
            $table->date('join_date')->nullable();
            $table->decimal('monthly_salary', 12, 2)->default(0);
            $table->string('payment_method', 20)->default('cash');
            $table->string('payment_account', 120)->nullable();
            $table->string('nid', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('status', 20)->default('active')->index();
            $table->date('left_at')->nullable();
            $table->text('notes')->nullable();
            // plain index (no foreign key): technicians are hard-deleted by their Livewire screen
            $table->unsignedBigInteger('technician_id')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('salary_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->decimal('bonus', 12, 2)->default(0);
            $table->decimal('deduction', 12, 2)->default(0);
            $table->decimal('advance_deduction', 12, 2)->default(0);
            $table->decimal('net_salary', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('status', 20)->default('unpaid')->index();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['employee_id', 'year', 'month']);
            $table->index(['year', 'month']);
        });

        Schema::create('salary_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_slip_id')->constrained('salary_slips')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);
            $table->date('paid_on')->index();
            $table->string('reference', 100)->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('office_expense_id')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('salary_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            // how much to take back from each month's salary; null = everything from the next salary
            $table->decimal('installment', 12, 2)->nullable();
            $table->date('given_on')->index();
            $table->string('method', 20);
            $table->string('reason', 255)->nullable();
            $table->unsignedBigInteger('office_expense_id')->nullable()->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('salary_advances');
        Schema::dropIfExists('salary_payments');
        Schema::dropIfExists('salary_slips');
        Schema::dropIfExists('employees');
    }
}
