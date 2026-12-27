<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Shared\DTO\MatchingCopy;
use PHPUnit\Framework\TestCase;

/**
 * Общие подписи состояния «идёт подбор».
 */
final class MatchingCopyTest extends TestCase
{
    public function test_invoice_unavailable_reason_explains_matching_in_progress(): void
    {
        $this->assertSame(
            'Счёт появится после подбора товаров. Сейчас компания ещё готовит предложение.',
            MatchingCopy::invoiceUnavailableReason(),
        );
    }

    public function test_total_note_explains_matching_in_progress(): void
    {
        $this->assertSame(
            'Итог появится, когда будут подобраны первые позиции. Сейчас идёт подбор предложений поставщиков.',
            MatchingCopy::totalNote(),
        );
    }
}
