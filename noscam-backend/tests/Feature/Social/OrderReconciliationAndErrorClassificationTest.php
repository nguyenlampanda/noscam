<?php

namespace Tests\Feature\Social;

use App\Services\Social\SocialOrderErrorClassifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderReconciliationAndErrorClassificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_classifies_five_required_error_categories_clearly(): void
    {
        $this->assertSame(
            SocialOrderErrorClassifier::INSUFFICIENT_BALANCE,
            SocialOrderErrorClassifier::classifyMessage('API không đủ số dư để tạo đơn')
        );

        $this->assertSame(
            SocialOrderErrorClassifier::TIMEOUT,
            SocialOrderErrorClassifier::classifyMessage('cURL error 28: Operation timed out after 30000 milliseconds')
        );

        $this->assertSame(
            SocialOrderErrorClassifier::INVALID_URL,
            SocialOrderErrorClassifier::classifyMessage('URL video không hợp lệ hoặc sai định dạng')
        );

        $this->assertSame(
            SocialOrderErrorClassifier::CONNECTION_ERROR,
            SocialOrderErrorClassifier::classifyMessage('Could not resolve host: api.example.com')
        );

        $this->assertSame(
            SocialOrderErrorClassifier::UNCONFIRMED_RESULT,
            SocialOrderErrorClassifier::classifyMessage('Provider không trả về mã đơn.', true)
        );
    }

    public function test_pending_order_without_provider_order_id_is_not_confirmed_payable(): void
    {
        $pendingWithoutOrderId = new \App\Models\SocialOrder([
            'status' => 'pending',
            'provider_order_id' => null,
            'cost_amount' => 50000,
            'quantity' => 1000,
            'remains' => 1000,
            'attempts' => 1,
        ]);

        $this->assertSame(0.0, SocialOrderErrorClassifier::confirmedPayableVnd($pendingWithoutOrderId));
        $this->assertSame(50000.0, SocialOrderErrorClassifier::unconfirmedPayableVnd($pendingWithoutOrderId));

        $processingWithOrderId = new \App\Models\SocialOrder([
            'status' => 'processing',
            'provider_order_id' => 'PROV-999',
            'cost_amount' => 30000,
            'quantity' => 1000,
            'remains' => 1000,
            'attempts' => 1,
        ]);

        $this->assertSame(30000.0, SocialOrderErrorClassifier::confirmedPayableVnd($processingWithOrderId));
        $this->assertSame(0.0, SocialOrderErrorClassifier::unconfirmedPayableVnd($processingWithOrderId));
    }
}
