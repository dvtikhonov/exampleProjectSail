<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\Max\MaxMiniAppAccessLoggerInterface;
use App\DTO\Max\MaxMiniAppAccessContextDto;
use App\Enums\MessengerChoice;
use App\Http\Mappers\MaxMiniAppAccessContextMapper;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Tests\Support\MessMaxLogTestHelper;
use Tests\TestCase;

class MaxMiniAppAccessLoggerTest extends TestCase
{
    /** logPageRequest пишет в канал mess_max. */
    public function test_log_page_request_writes_to_mess_max_channel(): void
    {
        $captured = [];

        Log::channel('max_log')->listen(function (MessageLogged $event) use (&$captured): void {
            $captured[] = $event;
        });

        config([
            'max.webhook.url' => 'https://exampleprojectsail.fxtun.dev/api/webhooks/max',
        ]);

        $request = Request::create('/max-app', 'GET', server: [
            'HTTP_HOST' => 'exampleprojectsail.fxtun.dev',
            'HTTP_USER_AGENT' => 'MAX-Desktop/1.0',
        ]);

        $context = $this->app->make(MaxMiniAppAccessContextMapper::class)->fromPageRequest($request);
        $this->app->make(MaxMiniAppAccessLoggerInterface::class)->logPageRequest($context);

        $log = MessMaxLogTestHelper::assertSingleMessage($captured, 'MAX mini-app page requested');
        $this->assertSame('info', $log->level);
        $this->assertSame('exampleprojectsail.fxtun.dev', $log->context['host']);
        $this->assertTrue($log->context['is_tunnel']);
        $this->assertSame('MAX-Desktop/1.0', $log->context['user_agent']);
        $this->assertArrayNotHasKey('init_data_length', $log->context);
    }

    /** logMessengerChoicePageRequest пишет в канал max_log без initData. */
    public function test_log_messenger_choice_page_request_writes_to_max_log_channel(): void
    {
        $captured = [];

        Log::channel('max_log')->listen(function (MessageLogged $event) use (&$captured): void {
            $captured[] = $event;
        });

        $context = new MaxMiniAppAccessContextDto(
            host: 'exampleprojectsail.fxtun.dev',
            isTunnel: true,
            ip: '203.0.113.8',
            userAgent: 'Mozilla/5.0',
            initDataLength: 99,
        );

        $this->app->make(MaxMiniAppAccessLoggerInterface::class)->logMessengerChoicePageRequest($context);

        $log = MessMaxLogTestHelper::assertSingleMessage($captured, 'Messenger choice page requested');
        $this->assertSame('info', $log->level);
        $this->assertSame('exampleprojectsail.fxtun.dev', $log->context['host']);
        $this->assertTrue($log->context['is_tunnel']);
        $this->assertSame('203.0.113.8', $log->context['ip']);
        $this->assertSame('Mozilla/5.0', $log->context['user_agent']);
        $this->assertArrayNotHasKey('init_data', $log->context);
        $this->assertArrayNotHasKey('init_data_length', $log->context);
    }

    /** logMessengerChoiceClick пишет код мессенджера и не пишет адрес бота. */
    public function test_log_messenger_choice_click_writes_messenger_code(): void
    {
        $captured = [];

        Log::channel('max_log')->listen(function (MessageLogged $event) use (&$captured): void {
            $captured[] = $event;
        });

        $context = new MaxMiniAppAccessContextDto(
            host: '127.0.0.1',
            isTunnel: false,
            ip: '203.0.113.8',
            userAgent: 'Mozilla/5.0',
        );

        $this->app->make(MaxMiniAppAccessLoggerInterface::class)
            ->logMessengerChoiceClick($context, MessengerChoice::Max);

        $log = MessMaxLogTestHelper::assertSingleMessage($captured, 'Messenger choice link clicked');
        $this->assertSame('max', $log->context['messenger']);
        $this->assertSame('127.0.0.1', $log->context['host']);
        $this->assertArrayNotHasKey('url', $log->context);
        $this->assertStringNotContainsString('_bot', (string) json_encode($log->context));
    }

    /** logMessengerChoiceClick пишет метку Яндекс Еды и не пишет URL ресторана. */
    public function test_log_messenger_choice_click_writes_yandex_eda_label(): void
    {
        $captured = [];

        Log::channel('max_log')->listen(function (MessageLogged $event) use (&$captured): void {
            $captured[] = $event;
        });

        $context = new MaxMiniAppAccessContextDto(
            host: '127.0.0.1',
            isTunnel: false,
            ip: '203.0.113.8',
            userAgent: 'Mozilla/5.0',
        );

        $this->app->make(MaxMiniAppAccessLoggerInterface::class)
            ->logMessengerChoiceClick($context, MessengerChoice::YandexEda);

        $log = MessMaxLogTestHelper::assertSingleMessage($captured, 'Messenger choice link clicked');
        $this->assertSame('eda.yandex.ru', $log->context['messenger']);
        $this->assertArrayNotHasKey('url', $log->context);
        $this->assertStringNotContainsString('obedov_db29t', (string) json_encode($log->context));
    }

    /** logAuthRequest пишет статус без initData. */
    public function test_log_auth_request_writes_status_without_init_data(): void
    {
        $captured = [];

        Log::channel('max_log')->listen(function (MessageLogged $event) use (&$captured): void {
            $captured[] = $event;
        });

        $initData = 'auth_date=1&user=%7B%22id%22%3A123%7D&hash=secret';

        $request = Request::create('/api/max/auth', 'POST', [
            'init_data' => $initData,
        ], server: [
            'HTTP_HOST' => '127.0.0.1:8083',
        ]);

        $context = $this->app->make(MaxMiniAppAccessContextMapper::class)->fromAuthRequest($request);
        $this->app->make(MaxMiniAppAccessLoggerInterface::class)->logAuthRequest($context, 200, 123);

        $log = MessMaxLogTestHelper::assertSingleMessage($captured, 'MAX mini-app auth requested');
        $this->assertSame(strlen($initData), $log->context['init_data_length']);
        $this->assertSame(200, $log->context['status']);
        $this->assertSame(123, $log->context['max_user_id']);
        $this->assertArrayNotHasKey('init_data', $log->context);
    }
}
