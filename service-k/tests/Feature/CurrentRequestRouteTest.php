<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /api/requests/current: снимок заявки, пресеты, методы и состав JSON.
 */
final class CurrentRequestRouteTest extends TestCase
{
    public function test_default_snapshot_matches_training_order(): void
    {
        $response = $this->getJson('/api/requests/current');

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'partial-unpaid');
        $response->assertJsonPath('data.number', '853933');
        $response->assertJsonPath('data.processingStatus', 'offer_partial');
        $response->assertJsonPath('data.processingStatusLabel', 'Предложение частично готово (90%)');
        $response->assertJsonPath('data.processingStatusDescription', 'Часть позиций уже подобрана, итог предварительный.');
        $response->assertJsonPath('data.paymentStatus', 'unpaid');
        $response->assertJsonPath('data.paymentStatusLabel', 'Не оплачено');
        $response->assertJsonPath('data.processedCount', 9);
        $response->assertJsonPath('data.totalCount', 10);
        $response->assertJsonPath('data.currency', 'RUB');
        $response->assertJsonPath('data.payer.name', 'ООО Учебный покупатель');
        $response->assertJsonPath('data.payer.inn', '0000000000');
        $response->assertJsonPath('data.payer.kpp', '000000000');
        $response->assertJsonPath('data.payer.email', 'buyer@example.com');
        $response->assertJsonPath('data.payer.isFictional', true);
        $response->assertJsonPath('data.nextStep.buyerActionRequired', true);
        $response->assertJsonPath('data.nextStep.buyerActions', [
            ['code' => 'wait_matching', 'label' => 'Дождаться подбора оставшейся позиции'],
        ]);
        $response->assertJsonPath('data.totals.matchedTotalKopecks', 13178600);
        $response->assertJsonPath('data.totals.matchedTotalFormatted', '131 786,00 ₽');
        $response->assertJsonPath('data.totals.isPreliminary', true);
        $response->assertJsonPath('data.invoice.available', false);
        $response->assertJsonPath('data.invoice.downloadUrl', null);
        $response->assertJsonCount(10, 'data.lines');
        $response->assertJsonCount(6, 'data.timeline');
        $response->assertJsonCount(4, 'data.availablePresets');
    }

    public function test_response_contains_expected_top_level_keys(): void
    {
        $response = $this->getJson('/api/requests/current');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'demo',
                'number',
                'processingStatus',
                'processingStatusLabel',
                'processingStatusDescription',
                'paymentStatus',
                'paymentStatusLabel',
                'processedCount',
                'totalCount',
                'currency',
                'payer' => ['name', 'inn', 'kpp', 'address', 'email', 'isFictional', 'note'],
                'nextStep' => [
                    'summary',
                    'buyerActionRequired',
                    'buyerActions' => [
                        ['code', 'label'],
                    ],
                ],
                'timeline' => [
                    ['status', 'label', 'description', 'state'],
                ],
                'availablePresets' => [
                    ['value', 'label'],
                ],
                'lines' => [
                    [
                        'id',
                        'clientName',
                        'supplierName',
                        'supplierSku',
                        'quantity',
                        'unit',
                        'unitPriceKopecks',
                        'unitPriceFormatted',
                        'lineTotalKopecks',
                        'lineTotalFormatted',
                        'shippingEta',
                        'status',
                        'statusLabel',
                    ],
                ],
                'totals' => [
                    'matchedTotalKopecks',
                    'matchedTotalFormatted',
                    'processedCount',
                    'totalCount',
                    'isPreliminary',
                    'note',
                ],
                'invoice' => [
                    'demo',
                    'requestNumber',
                    'available',
                    'unavailableReason',
                    'number',
                    'filename',
                    'isTraining',
                    'note',
                    'downloadUrl',
                    'paymentStatus',
                ],
            ],
        ]);
    }

    /**
     * @return array<string, array{string, string, string, int, bool}>
     */
    public static function validPresetProvider(): array
    {
        return [
            'partial unpaid' => ['partial-unpaid', 'offer_partial', 'unpaid', 9, false],
            'matching' => ['matching', 'matching', 'unpaid', 0, false],
            'offer ready unpaid' => ['offer-ready-unpaid', 'offer_ready', 'unpaid', 10, true],
            'paid fulfilling' => ['paid-fulfilling', 'fulfilling', 'paid', 10, false],
        ];
    }

    #[DataProvider('validPresetProvider')]
    public function test_each_valid_preset_returns_independent_statuses(
        string $demo,
        string $processingStatus,
        string $paymentStatus,
        int $processedCount,
        bool $invoiceAvailable,
    ): void {
        $response = $this->getJson('/api/requests/current?demo='.$demo);

        $response->assertOk();
        $response->assertJsonPath('data.demo', $demo);
        $response->assertJsonPath('data.processingStatus', $processingStatus);
        $response->assertJsonPath('data.paymentStatus', $paymentStatus);
        $response->assertJsonPath('data.processedCount', $processedCount);
        $response->assertJsonPath('data.totalCount', 10);
        $response->assertJsonPath('data.invoice.available', $invoiceAvailable);
        $response->assertJsonPath('data.number', '853933');
    }

    public function test_matching_preset_zero_processed_is_lower_boundary(): void
    {
        $response = $this->getJson('/api/requests/current?demo=matching');

        $response->assertOk();
        $response->assertJsonPath('data.processedCount', 0);
        $response->assertJsonPath('data.processingStatusLabel', 'Подбираем товары');
        $response->assertJsonPath('data.totals.matchedTotalFormatted', '—');
        $response->assertJsonPath('data.lines.0.status', 'pending');
        $response->assertJsonPath('data.lines.0.unitPriceKopecks', null);
        $response->assertJsonPath('data.timeline.0.state', 'done');
        $response->assertJsonPath('data.timeline.1.state', 'current');
        $response->assertJsonPath('data.nextStep.buyerActionRequired', false);
    }

    public function test_offer_ready_unpaid_is_full_match_boundary(): void
    {
        $response = $this->getJson('/api/requests/current?demo=offer-ready-unpaid');

        $response->assertOk();
        $response->assertJsonPath('data.processedCount', 10);
        $response->assertJsonPath('data.totalCount', 10);
        $response->assertJsonPath('data.processingStatusLabel', 'Предложение готово');
        $response->assertJsonPath('data.totals.matchedTotalKopecks', 13928600);
        $response->assertJsonPath('data.totals.matchedTotalFormatted', '139 286,00 ₽');
        $response->assertJsonPath('data.totals.isPreliminary', false);
        $response->assertJsonPath('data.lines.9.supplierSku', 'DEMO-010');
        $response->assertJsonPath('data.invoice.available', true);
        $response->assertJsonPath(
            'data.invoice.downloadUrl',
            '/api/requests/current/invoice/download?demo=offer-ready-unpaid',
        );
        $response->assertJsonPath('data.nextStep.buyerActions', [
            ['code' => 'download_invoice', 'label' => 'Скачать счёт'],
            ['code' => 'pay_invoice', 'label' => 'Оплатить по счёту'],
        ]);
        $response->assertJsonPath('data.timeline.3.state', 'current');
    }

    public function test_paid_fulfilling_separates_payment_from_processing(): void
    {
        $response = $this->getJson('/api/requests/current?demo=paid-fulfilling');

        $response->assertOk();
        $response->assertJsonPath('data.paymentStatus', 'paid');
        $response->assertJsonPath('data.paymentStatusLabel', 'Оплачено');
        $response->assertJsonPath('data.processingStatus', 'fulfilling');
        $response->assertJsonPath('data.invoice.available', false);
        $response->assertJsonPath('data.nextStep.buyerActionRequired', false);
        $response->assertJsonPath('data.timeline.4.state', 'current');
        $response->assertJsonPath('data.timeline.5.state', 'upcoming');
    }

    public function test_unknown_query_params_do_not_change_default_preset(): void
    {
        $response = $this->getJson('/api/requests/current?foo=bar');

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'partial-unpaid');
    }

    public function test_route_is_public_without_authorization_header(): void
    {
        $this->getJson('/api/requests/current')->assertOk();
    }

    public function test_head_is_allowed(): void
    {
        $this->head('/api/requests/current')->assertOk();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function mutatingMethodProvider(): array
    {
        return [
            'post' => ['post'],
            'put' => ['put'],
            'patch' => ['patch'],
            'delete' => ['delete'],
        ];
    }

    #[DataProvider('mutatingMethodProvider')]
    public function test_mutating_methods_are_not_allowed(string $method): void
    {
        $this->json($method, '/api/requests/current')->assertStatus(405);
    }
}
