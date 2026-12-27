<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Query demo на всех бизнес-роутах: неизвестные, пустые границы и неверный тип.
 */
final class DemoQueryValidationTest extends TestCase
{
    private const ALLOWED = 'matching, partial-unpaid, offer-ready-unpaid, paid-fulfilling';

    /**
     * @return array<string, array{string}>
     */
    public static function businessRouteProvider(): array
    {
        return [
            'current request' => ['/api/requests/current'],
            'offer lines' => ['/api/requests/current/lines'],
            'invoice meta' => ['/api/requests/current/invoice'],
            'invoice download' => ['/api/requests/current/invoice/download'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidDemoProvider(): array
    {
        return [
            'unknown preset' => ['unknown-preset'],
            'uppercase matching' => ['MATCHING'],
            'numeric' => ['1'],
            'partial without unpaid' => ['partial'],
            'underscore instead of hyphen' => ['partial_unpaid'],
            'offer ready without unpaid' => ['offer-ready'],
            'paid without fulfilling' => ['paid'],
        ];
    }

    #[DataProvider('businessRouteProvider')]
    public function test_missing_demo_uses_default_partial_unpaid(string $path): void
    {
        $response = $this->getJson($path);

        if ($path === '/api/requests/current/invoice/download') {
            $response->assertStatus(409);

            return;
        }

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'partial-unpaid');
    }

    #[DataProvider('businessRouteProvider')]
    public function test_empty_demo_uses_default_partial_unpaid(string $path): void
    {
        $response = $this->getJson($path.'?demo=');

        if ($path === '/api/requests/current/invoice/download') {
            $response->assertStatus(409);
            $response->assertJsonPath(
                'message',
                'Счёт появится после подбора оставшейся позиции. Сейчас предложение готово частично.',
            );

            return;
        }

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'partial-unpaid');
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function routeAndInvalidDemoProvider(): array
    {
        $cases = [];

        foreach (self::businessRouteProvider() as $routeName => [$path]) {
            foreach (self::invalidDemoProvider() as $demoName => [$demo]) {
                $cases[$routeName.' / '.$demoName] = [$path, $demo];
            }
        }

        return $cases;
    }

    #[DataProvider('routeAndInvalidDemoProvider')]
    public function test_unknown_demo_returns_422_with_allowed_list(string $path, string $demo): void
    {
        $response = $this->getJson($path.'?demo='.rawurlencode($demo));

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['demo']);
        $response->assertJsonPath(
            'errors.demo.0',
            'Неизвестный демо-пресет. Допустимы: '.self::ALLOWED.'.',
        );
    }

    #[DataProvider('businessRouteProvider')]
    public function test_array_demo_is_rejected_as_non_string(string $path): void
    {
        $response = $this->getJson($path.'?demo[]=matching');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['demo']);
        $response->assertJsonPath('errors.demo.0', 'Параметр demo должен быть строкой.');
        $response->assertJsonPath('message', 'Параметр demo должен быть строкой.');
        $response->assertJsonCount(1, 'errors.demo');
    }

    #[DataProvider('businessRouteProvider')]
    public function test_trimmed_matching_preset_is_accepted(string $path): void
    {
        $response = $this->getJson($path.'?demo='.rawurlencode(' matching '));

        if ($path === '/api/requests/current/invoice/download') {
            $response->assertStatus(409);
            $response->assertJsonPath(
                'message',
                'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.',
            );

            return;
        }

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'matching');
    }

    #[DataProvider('businessRouteProvider')]
    public function test_last_duplicate_demo_query_value_wins(string $path): void
    {
        $response = $this->getJson($path.'?demo=matching&demo=paid-fulfilling');

        if ($path === '/api/requests/current/invoice/download') {
            $response->assertStatus(409);

            return;
        }

        $response->assertOk();
        $response->assertJsonPath('data.demo', 'paid-fulfilling');
    }
}
