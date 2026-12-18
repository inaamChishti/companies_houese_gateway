<?php

namespace Tests\Unit;

use App\Models\FilingDraft;
use App\Services\AccountsPreviewService;
use Tests\TestCase;

class AccountsPreviewServiceTest extends TestCase
{
    public function test_preview_keeps_full_accounts_and_filing_copy_separate_and_retains_income_statement(): void
    {
        $draft = new FilingDraft([
            'company_name' => 'Example Trading Ltd',
            'company_number' => '12345678',
            'period_start' => '2025-01-01',
            'period_end' => '2025-12-31',
            'imported_figures' => [
                'turnover' => ['current_year' => 100000, 'previous_year' => 90000],
                'average_employees' => ['current_year' => 4, 'previous_year' => 3],
            ],
            'calculated_figures' => [
                'current_year' => ['profit_loss' => 12000],
                'previous_year' => ['profit_loss' => 10000],
            ],
            'disclosures' => [
                'comparative_period_start' => '2024-01-01',
                'comparative_period_end' => '2024-12-31',
                'off_balance_sheet' => 'No material arrangements.',
                'contingencies_details' => 'No contingent liabilities identified.',
                'director_guarantees_paid_amount' => '125',
                'director_guarantees_paid_amount_previous' => '75',
                'company_s477_confirmed' => 'yes',
                'members_s476' => 'yes',
                'directors_responsibilities' => 'yes',
                'micro_entity_provisions_confirmed' => 'yes',
                'currency' => 'GBP',
                'rounding' => 'nearest_pound',
            ],
        ]);

        $preview = app(AccountsPreviewService::class)->build($draft);

        $this->assertTrue($preview['fullAccounts']['includes_income_statement']);
        $this->assertTrue($preview['filingCopy']['includes_income_statement']);
        $this->assertSame('100000', (string) $preview['rows'][0]['current']);
        $this->assertSame('No material arrangements.', $preview['notes'][0]['value']);
        $this->assertTrue(collect($preview['notes'])->contains(fn ($note) => $note['label'] === 'Amounts paid or liabilities incurred fulfilling directors’ guarantees' && $note['value'] === 'Current year: £125; comparative year: £75'));
        $this->assertCount(4, $preview['statutoryStatements']);
        $this->assertSame('Example Trading Ltd', $preview['company']['name']);
    }
}
