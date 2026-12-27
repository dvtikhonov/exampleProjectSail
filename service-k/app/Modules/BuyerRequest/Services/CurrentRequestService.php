<?php

declare(strict_types=1);

namespace App\Modules\BuyerRequest\Services;

use App\Modules\BuyerRequest\Contracts\CurrentRequestServiceInterface;
use App\Modules\BuyerRequest\DTO\BuyerActionDto;
use App\Modules\BuyerRequest\DTO\CurrentRequestDto;
use App\Modules\BuyerRequest\DTO\DemoPresetOptionDto;
use App\Modules\BuyerRequest\DTO\NextStepDto;
use App\Modules\BuyerRequest\DTO\PayerDto;
use App\Modules\BuyerRequest\DTO\TimelineStepDto;
use App\Modules\BuyerRequest\Enums\BuyerAction;
use App\Modules\BuyerRequest\Enums\PaymentStatus;
use App\Modules\BuyerRequest\Enums\ProcessingStatus;
use App\Modules\Invoice\Contracts\InvoiceQueryInterface;
use App\Modules\Offer\Contracts\OfferLinesQueryInterface;
use App\Modules\Shared\Contracts\DemoScenarioResolverInterface;
use App\Modules\Shared\DTO\DemoScenario;
use App\Modules\Shared\DTO\RemainingPositionsCopy;
use App\Modules\Shared\Enums\DemoPreset;
use App\Modules\Shared\Exceptions\DemoDataException;

/**
 * Собирает публичный снимок заявки: статусы, следующий шаг, позиции и счёт.
 */
final class CurrentRequestService implements CurrentRequestServiceInterface
{
    public function __construct(
        private readonly DemoScenarioResolverInterface $scenarios,
        private readonly OfferLinesQueryInterface $offerLines,
        private readonly InvoiceQueryInterface $invoices,
    ) {}

    /**
     * {@inheritdoc}
     */
    public function show(DemoPreset $preset): CurrentRequestDto
    {
        $scenario = $this->scenarios->resolve($preset);
        $processing = ProcessingStatus::tryFrom($scenario->processingStatus);
        $payment = PaymentStatus::tryFrom($scenario->paymentStatus);

        if ($processing === null || $payment === null) {
            throw new DemoDataException('Демо-сценарий содержит неизвестный статус.');
        }

        return new CurrentRequestDto(
            demo: $scenario->preset->value,
            number: $scenario->number,
            processingStatus: $processing->value,
            processingStatusLabel: $processing->labelForBuyer(
                $scenario->processedCount,
                $scenario->totalCount,
            ),
            processingStatusDescription: $processing->description(),
            paymentStatus: $payment->value,
            paymentStatusLabel: $payment->label(),
            processedCount: $scenario->processedCount,
            totalCount: $scenario->totalCount,
            currency: $scenario->currency->value,
            payer: new PayerDto(
                name: $scenario->payer->name,
                inn: $scenario->payer->inn,
                kpp: $scenario->payer->kpp,
                address: $scenario->payer->address,
                email: $scenario->payer->email,
                isFictional: $scenario->payer->isFictional,
                note: $scenario->payer->note,
            ),
            nextStep: $this->nextStep($scenario, $processing, $payment),
            timeline: $this->timeline(
                $processing,
                $scenario->processedCount,
                $scenario->totalCount,
            ),
            availablePresets: $this->availablePresets(),
            offer: $this->offerLines->lines($scenario),
            invoice: $this->invoices->meta($scenario),
        );
    }

    /**
     * @return list<TimelineStepDto>
     */
    private function timeline(ProcessingStatus $current, int $processedCount, int $totalCount): array
    {
        $steps = [];
        $reachedCurrent = false;

        foreach (ProcessingStatus::timeline() as $status) {
            if ($status === $current) {
                $state = 'current';
                $reachedCurrent = true;
            } elseif (! $reachedCurrent) {
                $state = 'done';
            } else {
                $state = 'upcoming';
            }

            $steps[] = new TimelineStepDto(
                status: $status->value,
                label: $status === $current
                    ? $status->labelForBuyer($processedCount, $totalCount)
                    : $status->label(),
                description: $status->description(),
                state: $state,
            );
        }

        return $steps;
    }

    private function nextStep(
        DemoScenario $scenario,
        ProcessingStatus $processing,
        PaymentStatus $payment,
    ): NextStepDto {
        return match ($processing) {
            ProcessingStatus::Received => new NextStepDto(
                summary: 'Заявка принята. Дальше компания начнёт подбор товаров.',
                buyerActionRequired: false,
                buyerActions: [],
            ),
            ProcessingStatus::Matching => new NextStepDto(
                summary: 'Сейчас подбираем товары. От вас пока ничего не требуется.',
                buyerActionRequired: false,
                buyerActions: [],
            ),
            ProcessingStatus::OfferPartial => new NextStepDto(
                summary: 'Подобрано '.$scenario->processedCount.' из '.$scenario->totalCount
                    .' позиций. Итог ещё может измениться, '
                    .RemainingPositionsCopy::untilMatchedClause(
                        RemainingPositionsCopy::count($scenario->processedCount, $scenario->totalCount),
                    ).'.',
                buyerActionRequired: true,
                buyerActions: [
                    $this->buyerAction(
                        BuyerAction::WaitMatching,
                        RemainingPositionsCopy::count($scenario->processedCount, $scenario->totalCount),
                    ),
                ],
            ),
            ProcessingStatus::OfferReady => new NextStepDto(
                summary: $payment === PaymentStatus::Unpaid
                    ? 'Предложение готово. Скачайте счёт и оплатите его.'
                    : 'Предложение готово и оплачено.',
                buyerActionRequired: $payment === PaymentStatus::Unpaid,
                buyerActions: $payment === PaymentStatus::Unpaid
                    ? [
                        $this->buyerAction(BuyerAction::DownloadInvoice),
                        $this->buyerAction(BuyerAction::PayInvoice),
                    ]
                    : [],
            ),
            ProcessingStatus::Fulfilling => new NextStepDto(
                summary: 'Оплата получена. Компания готовит отгрузку, дополнительных действий не требуется.',
                buyerActionRequired: false,
                buyerActions: [],
            ),
            ProcessingStatus::Shipped => new NextStepDto(
                summary: 'Заявка отгружена.',
                buyerActionRequired: false,
                buyerActions: [],
            ),
        };
    }

    /**
     * @return list<DemoPresetOptionDto>
     */
    private function availablePresets(): array
    {
        $options = [];

        foreach (DemoPreset::cases() as $preset) {
            $options[] = new DemoPresetOptionDto(
                value: $preset->value,
                label: $preset->label(),
            );
        }

        return $options;
    }

    /**
     * Собирает действие покупателя с готовой подписью.
     */
    private function buyerAction(BuyerAction $action, int $remainingCount = 0): BuyerActionDto
    {
        return new BuyerActionDto(
            code: $action->value,
            label: $action->label($remainingCount),
        );
    }
}
