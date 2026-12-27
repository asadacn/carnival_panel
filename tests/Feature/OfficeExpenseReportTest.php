<?php

namespace Tests\Feature;

use App\Models\OfficeExpense;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\LocalDatabaseTestCase;

/** /office-expenses/report: the totals cover every filtered expense, not only the page on screen. */
class OfficeExpenseReportTest extends LocalDatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        OfficeExpense::query()->forceDelete();

        $user = User::forceCreate([
            'name' => 'Report admin', 'email' => 'report' . uniqid() . '@example.test',
            'password' => Hash::make('secret-pass'), 'role' => 'admin', 'is_active' => true,
        ]);
        $this->actingAs($user);

        // 25 rows = two pages of 20
        foreach (range(1, 25) as $i) {
            OfficeExpense::create([
                'expense_date' => now()->subDays($i)->toDateString(),
                'category' => $i <= 5 ? 'food' : 'office_rent',
                'title' => 'Expense ' . $i,
                'amount' => 100,
                'payment_method' => $i <= 10 ? 'bkash' : 'cash',
                'created_by' => $user->id,
            ]);
        }
    }

    public function test_totals_cover_all_pages()
    {
        foreach ([1 => 20, 2 => 5] as $page => $rows) {
            $response = $this->get('/office-expenses/report?page=' . $page)->assertOk();

            $this->assertCount($rows, $response->viewData('expenses'));
            $this->assertSame(2500.0, $response->viewData('stats')['total'], "page $page");
            $this->assertSame(25, $response->viewData('stats')['count'], "page $page");
            $this->assertEquals(
                ['office_rent' => 2000, 'food' => 500],
                $response->viewData('categoryBreakdown')->pluck('total', 'category')->all()
            );
            $this->assertEquals(
                ['cash' => 1500, 'bkash' => 1000],
                $response->viewData('paymentBreakdown')->pluck('total', 'payment_method')->all()
            );
        }
    }

    public function test_filters_apply_to_the_list_and_the_totals()
    {
        $response = $this->get('/office-expenses/report?category=food')->assertOk();

        $this->assertCount(5, $response->viewData('expenses'));
        $this->assertSame(500.0, $response->viewData('stats')['total']);
        $this->assertSame(['food'], $response->viewData('categoryBreakdown')->pluck('category')->all());
    }

    public function test_the_newest_expense_comes_first()
    {
        $response = $this->get('/office-expenses/report')->assertOk();

        $this->assertSame('Expense 1', $response->viewData('expenses')->first()->title);
    }

    public function test_the_yearly_chart_shows_the_yearly_total()
    {
        OfficeExpense::query()->forceDelete();
        foreach ([1, 2] as $month) {
            OfficeExpense::create([
                'expense_date' => now()->year . "-0$month-10", 'category' => 'food', 'title' => 'Month ' . $month,
                'amount' => 1500, 'payment_method' => 'cash', 'created_by' => auth()->id(),
            ]);
        }

        $html = preg_replace('/\s+/', ' ', $this->get('/office-expenses/report')->assertOk()->getContent());
        $this->assertMatchesRegularExpression('/Total: \S+ 3,000\.00/u', $html);
    }

    public function test_an_empty_report_opens()
    {
        $response = $this->get('/office-expenses/report?from_date=2001-01-01&to_date=2001-01-31')->assertOk();

        $this->assertSame(0.0, $response->viewData('stats')['total']);
    }
}
