<?php

declare(strict_types=1);

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Health-check Laravel, JSON health сервиса и публичный SPA catch-all.
 */
final class HealthAndSpaRoutesTest extends TestCase
{
    public function test_up_returns_status_up_without_auth(): void
    {
        $response = $this->getJson('/up');

        $response->assertOk();
        $response->assertExactJson(['status' => 'up']);
    }

    public function test_up_accepts_head(): void
    {
        $this->head('/up')->assertOk();
    }

    public function test_api_health_returns_service_identity(): void
    {
        $response = $this->getJson('/api/health');

        $response->assertOk();
        $response->assertExactJson([
            'status' => 'ok',
            'service' => 'service-k',
        ]);
    }

    public function test_api_health_ignores_unknown_query_params(): void
    {
        $response = $this->getJson('/api/health?foo=bar&demo=matching');

        $response->assertOk();
        $response->assertJsonPath('service', 'service-k');
    }

    public function test_api_health_accepts_head(): void
    {
        $this->head('/api/health')->assertOk();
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
    public function test_api_health_rejects_mutating_methods(string $method): void
    {
        $this->json($method, '/api/health')->assertStatus(405);
    }

    public function test_home_returns_public_spa(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Кабинет покупателя', false);
        $response->assertSee('spa-app', false);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function spaPathProvider(): array
    {
        return [
            'nested cabinet path' => ['/cabinet'],
            'deep client route' => ['/foo/bar'],
            'path that only starts with api letters' => ['/apiary'],
        ];
    }

    #[DataProvider('spaPathProvider')]
    public function test_spa_catch_all_returns_shell_for_client_paths(string $path): void
    {
        $response = $this->get($path);

        $response->assertOk();
        $response->assertSee('spa-app', false);
        $response->assertHeader('content-type', 'text/html; charset=UTF-8');
    }

    public function test_spa_home_accepts_head(): void
    {
        $this->head('/')->assertOk();
    }

    #[DataProvider('mutatingMethodProvider')]
    public function test_spa_home_rejects_mutating_methods(string $method): void
    {
        $this->call($method, '/')->assertStatus(405);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unknownApiPathProvider(): array
    {
        return [
            'api root' => ['/api'],
            'unknown api path' => ['/api/unknown'],
            'unknown request path' => ['/api/requests'],
            'unknown nested api path' => ['/api/requests/current/unknown'],
        ];
    }

    #[DataProvider('unknownApiPathProvider')]
    public function test_unknown_api_path_returns_json_404_for_json_client(string $path): void
    {
        $response = $this->getJson($path);

        $response->assertNotFound();
        $response->assertJsonStructure(['message']);
        $response->assertHeader('content-type', 'application/json');
        $this->assertStringNotContainsString('spa-app', $response->getContent());
    }

    #[DataProvider('unknownApiPathProvider')]
    public function test_unknown_api_path_returns_json_404_without_accept_header(string $path): void
    {
        $response = $this->get($path);

        $response->assertNotFound();
        $response->assertJsonStructure(['message']);
        $response->assertHeader('content-type', 'application/json');
        $this->assertStringNotContainsString('spa-app', $response->getContent());
    }

    public function test_unknown_api_path_accepts_head_as_not_found(): void
    {
        $this->head('/api/unknown')->assertNotFound();
    }

    #[DataProvider('mutatingMethodProvider')]
    public function test_unknown_api_path_returns_json_404_for_mutating_methods(string $method): void
    {
        $response = $this->json($method, '/api/unknown');

        $response->assertNotFound();
        $response->assertJsonStructure(['message']);
    }
}
