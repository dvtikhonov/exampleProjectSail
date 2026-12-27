<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * GET /api/requests/current/lines: позиции, pending без цены, итог и пресеты.
 */
final class OfferLinesRouteTest extends TestCase
{
    public function test_default_lines_keep_pending_item_out_of_total(): void
    {
        $response = $this->getJson('/api/requests/current/lines');

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'partial-unpaid');
        $response->assertJsonPath('data.requestNumber', '853933');
        $response->assertJsonCount(10, 'data.lines');
        $response->assertJsonPath('data.lines.0.id', 1);
        $response->assertJsonPath('data.lines.0.status', 'matched');
        $response->assertJsonPath('data.lines.0.unitPriceFormatted', '2 038,00 ₽');
        $response->assertJsonPath('data.lines.0.lineTotalFormatted', '16 304,00 ₽');
        $response->assertJsonPath('data.lines.9.id', 10);
        $response->assertJsonPath('data.lines.9.status', 'pending');
        $response->assertJsonPath('data.lines.9.statusLabel', 'Ожидает подбора');
        $response->assertJsonPath('data.lines.9.supplierName', null);
        $response->assertJsonPath('data.lines.9.unitPriceKopecks', null);
        $response->assertJsonPath('data.lines.9.lineTotalKopecks', null);
        $response->assertJsonPath('data.totals.matchedTotalKopecks', 13178600);
        $response->assertJsonPath('data.totals.processedCount', 9);
        $response->assertJsonPath('data.totals.totalCount', 10);
        $response->assertJsonPath('data.totals.isPreliminary', true);
    }

    public function test_response_contains_line_and_total_structure(): void
    {
        $response = $this->getJson('/api/requests/current/lines');

        $response->assertOk();
        $response->assertJsonStructure([
            'data' => [
                'demo',
                'requestNumber',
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
            ],
        ]);
    }

    public function test_matching_preset_is_zero_processed_boundary(): void
    {
        $response = $this->getJson('/api/requests/current/lines?demo=matching');

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'matching');
        $response->assertJsonCount(10, 'data.lines');
        $response->assertJsonPath('data.totals.processedCount', 0);
        $response->assertJsonPath('data.totals.matchedTotalKopecks', 0);
        $response->assertJsonPath('data.totals.matchedTotalFormatted', '—');
        $response->assertJsonPath('data.totals.isPreliminary', true);

        for ($index = 0; $index < 10; $index++) {
            $response->assertJsonPath('data.lines.'.$index.'.status', 'pending');
            $response->assertJsonPath('data.lines.'.$index.'.unitPriceKopecks', null);
            $response->assertJsonPath('data.lines.'.$index.'.supplierName', null);
        }
    }

    public function test_offer_ready_unpaid_completes_last_line_and_final_total(): void
    {
        $response = $this->getJson('/api/requests/current/lines?demo=offer-ready-unpaid');

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'offer-ready-unpaid');
        $response->assertJsonPath('data.totals.processedCount', 10);
        $response->assertJsonPath('data.totals.totalCount', 10);
        $response->assertJsonPath('data.totals.matchedTotalKopecks', 13928600);
        $response->assertJsonPath('data.totals.matchedTotalFormatted', '139 286,00 ₽');
        $response->assertJsonPath('data.totals.isPreliminary', false);
        $response->assertJsonPath('data.lines.9.id', 10);
        $response->assertJsonPath('data.lines.9.status', 'matched');
        $response->assertJsonPath('data.lines.9.supplierSku', 'DEMO-010');
        $response->assertJsonPath('data.lines.9.quantity', 4);
        $response->assertJsonPath('data.lines.9.unitPriceKopecks', 187500);
        $response->assertJsonPath('data.lines.9.unitPriceFormatted', '1 875,00 ₽');
        $response->assertJsonPath('data.lines.9.lineTotalKopecks', 750000);
        $response->assertJsonPath('data.lines.9.lineTotalFormatted', '7 500,00 ₽');
    }

    public function test_paid_fulfilling_keeps_full_offer_lines(): void
    {
        $response = $this->getJson('/api/requests/current/lines?demo=paid-fulfilling');

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'paid-fulfilling');
        $response->assertJsonPath('data.totals.processedCount', 10);
        $response->assertJsonPath('data.totals.matchedTotalKopecks', 13928600);
        $response->assertJsonPath('data.lines.9.status', 'matched');
        $response->assertJsonPath('data.lines.9.supplierSku', 'DEMO-010');
        $response->assertJsonPath('data.totals.isPreliminary', false);
    }

    public function test_partial_unpaid_explicit_preset_matches_default(): void
    {
        $default = $this->getJson('/api/requests/current/lines');
        $explicit = $this->getJson('/api/requests/current/lines?demo=partial-unpaid');

        $default->assertOk();
        $explicit->assertOk();
        $this->assertSame($default->json('data'), $explicit->json('data'));
    }

    public function test_head_is_allowed(): void
    {
        $this->head('/api/requests/current/lines')->assertOk();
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
        $this->json($method, '/api/requests/current/lines')->assertStatus(405);
    }
}
